import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Conecta la pantalla de error 429 con Laravel Reverb (WebSocket) para recibir
 * en tiempo real el evento `rate-limit.unlocked`, manteniendo una cuenta regresiva
 * local sincronizada como respaldo offline-first.
 */
export function initRateLimitWebSocket(panel) {
    if (!panel || panel.dataset.wsInitialized === '1') {
        return null;
    }

    panel.dataset.wsInitialized = '1';

    const channelId = (panel.dataset.channelId || '').trim();
    const redirectUrl = panel.dataset.redirectUrl || '/ingresar';
    const wsEnabled = panel.dataset.wsEnabled === 'true';
    const reverbKey = (panel.dataset.reverbKey || '').trim();
    const reverbHost = (panel.dataset.reverbHost || window.location.hostname).trim();
    const reverbPort = Number.parseInt(panel.dataset.reverbPort || '8080', 10) || 8080;
    const reverbScheme = (panel.dataset.reverbScheme || 'http').toLowerCase();

    const secondsEl = panel.querySelector('[data-rate-limit-seconds]');
    const titleEl = panel.querySelector('[data-rate-limit-title]');
    const messageEl = panel.querySelector('[data-rate-limit-message]');
    const actionLink = panel.querySelector('[data-rate-limit-action]');

    let remaining = Math.max(0, Number.parseInt(panel.dataset.retryAfter || '60', 10) || 60);
    let unlocked = false;
    let echo = null;
    let timerId = null;

    function renderCountdown() {
        if (secondsEl) {
            secondsEl.textContent = String(remaining);
        }

        if (actionLink && !unlocked) {
            actionLink.textContent = remaining > 0
                ? `Esperá ${remaining} s para volver a ingresar`
                : 'Volver a ingresar';
        }
    }

    function unlockUi(targetUrl) {
        if (unlocked) {
            return;
        }

        unlocked = true;
        remaining = 0;

        if (timerId !== null) {
            window.clearInterval(timerId);
            timerId = null;
        }

        if (echo) {
            try {
                echo.leave(`rate-limit.${channelId}`);
                echo.disconnect();
            } catch {
                // Ignorar errores al cerrar el socket tras el desbloqueo.
            }
            echo = null;
        }

        if (titleEl) {
            titleEl.textContent = 'Bloqueo finalizado';
        }

        if (messageEl) {
            messageEl.textContent = 'El tiempo de espera finalizó. Ya podés volver a iniciar sesión.';
        }

        if (actionLink) {
            actionLink.setAttribute('href', targetUrl || redirectUrl);
            actionLink.removeAttribute('aria-disabled');
            actionLink.classList.remove('opacity-60', 'pointer-events-none');
            actionLink.textContent = 'Volver a ingresar';
        }
    }

    renderCountdown();

    if (remaining <= 0) {
        unlockUi(redirectUrl);
        return null;
    }

    timerId = window.setInterval(() => {
        remaining = Math.max(0, remaining - 1);
        renderCountdown();

        if (remaining === 0) {
            // Margen de 1.5 s para recibir el push exacto del servidor;
            // si el nodo opera sin conexión al WS, se desbloquea localmente.
            window.setTimeout(() => {
                if (!unlocked) {
                    unlockUi(redirectUrl);
                }
            }, 1500);
        }
    }, 1000);

    if (wsEnabled && channelId !== '' && reverbKey !== '') {
        try {
            window.Pusher = Pusher;
            const useTls = reverbScheme === 'https';

            echo = new Echo({
                broadcaster: 'reverb',
                key: reverbKey,
                wsHost: reverbHost,
                wsPort: reverbPort,
                wssPort: reverbPort,
                forceTLS: useTls,
                enabledTransports: useTls ? ['wss', 'ws'] : ['ws', 'wss'],
            });

            echo.channel(`rate-limit.${channelId}`)
                .listen('.rate-limit.unlocked', (payload) => {
                    unlockUi(payload?.redirect_url || redirectUrl);
                });
        } catch {
            // Respaldo silencioso con cuenta regresiva local.
        }
    }

    return {
        destroy() {
            if (timerId !== null) {
                window.clearInterval(timerId);
                timerId = null;
            }
            if (echo) {
                echo.disconnect();
                echo = null;
            }
        },
    };
}
