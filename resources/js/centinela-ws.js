import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let activeEcho = null;
const activeSubscriptions = new Map();
const dispatchTimers = new Map();
let soundEnabled = false;
let sharedAudioContext = null;
let soundButtonBound = false;
let clockIntervalId = null;

/**
 * Lee la configuración pública de cliente Reverb desde el `<body>` y el meta CSRF.
 */
export function readReverbClientConfig(root = typeof document !== 'undefined' ? document : null) {
    const body = root?.body ?? (typeof document !== 'undefined' ? document.body : null);
    const dataset = body?.dataset ?? {};
    const csrfMeta = root?.querySelector?.('meta[name="csrf-token"]')
        ?? (typeof document !== 'undefined' ? document.querySelector('meta[name="csrf-token"]') : null);

    const enabled = String(dataset.reverbEnabled ?? '').toLowerCase() === 'true';
    const key = String(dataset.reverbKey ?? '').trim();
    const fallbackHost = typeof window !== 'undefined' ? window.location.hostname : 'localhost';
    const host = String(dataset.reverbHost ?? fallbackHost).trim() || fallbackHost;
    const port = Number.parseInt(String(dataset.reverbPort ?? '8080'), 10) || 8080;
    const scheme = String(dataset.reverbScheme ?? 'http').toLowerCase();
    const csrfToken = csrfMeta?.getAttribute?.('content') ?? '';

    return {
        enabled: enabled && key !== '',
        key,
        host,
        port,
        scheme,
        csrfToken,
    };
}

/**
 * Genera un timbre suave de dos notas con Web Audio API (100 % offline, sin archivos externos).
 */
export function playWaitingRoomChime(AudioContextCtor = null) {
    const Ctor = AudioContextCtor
        ?? (typeof window !== 'undefined' ? (window.AudioContext || window.webkitAudioContext) : null);

    if (typeof Ctor !== 'function') {
        return false;
    }

    try {
        if (!sharedAudioContext || sharedAudioContext.state === 'closed') {
            sharedAudioContext = new Ctor();
        }

        if (sharedAudioContext.state === 'suspended' && typeof sharedAudioContext.resume === 'function') {
            void sharedAudioContext.resume();
        }

        const now = sharedAudioContext.currentTime;
        const notes = [
            { freq: 523.25, start: 0, duration: 0.22 },
            { freq: 659.25, start: 0.18, duration: 0.32 },
        ];

        for (const note of notes) {
            const oscillator = sharedAudioContext.createOscillator();
            const gain = sharedAudioContext.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(note.freq, now + note.start);

            gain.gain.setValueAtTime(0.0001, now + note.start);
            gain.gain.exponentialRampToValueAtTime(0.14, now + note.start + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + note.start + note.duration);

            oscillator.connect(gain);
            gain.connect(sharedAudioContext.destination);
            oscillator.start(now + note.start);
            oscillator.stop(now + note.start + note.duration + 0.02);
        }

        return true;
    } catch {
        return false;
    }
}

function updateSoundButtonAppearance(button, enabled) {
    button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
    const iconOff = button.querySelector('[data-sound-icon-off]');
    const iconOn = button.querySelector('[data-sound-icon-on]');
    const label = button.querySelector('[data-sound-label]');

    iconOff?.classList.toggle('hidden', enabled);
    iconOff?.classList.toggle('inline-flex', !enabled);
    iconOn?.classList.toggle('hidden', !enabled);
    iconOn?.classList.toggle('inline-flex', enabled);

    if (label) {
        label.textContent = enabled ? 'Aviso sonoro activo' : 'Activar aviso sonoro';
    }
}

export function bindWaitingRoomControls(root = typeof document !== 'undefined' ? document : null) {
    if (!root) {
        return;
    }

    const soundButton = root.querySelector?.('[data-waiting-room-sound-toggle]');
    if (soundButton) {
        updateSoundButtonAppearance(soundButton, soundEnabled);
    }

    if (!soundButtonBound && typeof document !== 'undefined') {
        soundButtonBound = true;
        document.addEventListener('click', (event) => {
            const button = event.target instanceof Element
                ? event.target.closest('[data-waiting-room-sound-toggle]')
                : null;
            if (!(button instanceof HTMLButtonElement)) {
                return;
            }

            soundEnabled = !soundEnabled;
            updateSoundButtonAppearance(button, soundEnabled);

            if (soundEnabled) {
                playWaitingRoomChime();
            }
        });
    }

    const clockEl = root.querySelector?.('[data-waiting-room-clock]');
    if (clockEl && clockIntervalId === null && typeof window !== 'undefined') {
        const formatClock = () => {
            const target = document.querySelector('[data-waiting-room-clock]');
            if (!target) {
                window.clearInterval(clockIntervalId);
                clockIntervalId = null;
                return;
            }

            try {
                target.textContent = new Intl.DateTimeFormat('es-AR', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false,
                }).format(new Date());
            } catch {
                // Mantener la hora renderizada por el servidor si Intl falla.
            }
        };

        clockIntervalId = window.setInterval(formatClock, 15000);
    }
}

function scheduleLivewireDispatch(eventName, payload, win = typeof window !== 'undefined' ? window : null) {
    if (!eventName || !win?.Livewire?.dispatch) {
        return;
    }

    const existing = dispatchTimers.get(eventName);
    if (existing) {
        clearTimeout(existing);
    }

    const timer = setTimeout(() => {
        dispatchTimers.delete(eventName);
        try {
            win.Livewire.dispatch(eventName, { payload });
        } catch {
            // Respaldo silencioso por wire:poll si el componente ya se desmontó.
        }
    }, 120);

    dispatchTimers.set(eventName, timer);
}

/**
 * Recolecta todos los nodos declarativos `[data-centinela-ws-channel]` y suscribe
 * canales Reverb (públicos o privados) sin duplicar conexiones ni filtrar PII.
 */
export function collectRealtimeTargets(root = typeof document !== 'undefined' ? document : null) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return [];
    }

    return Array.from(root.querySelectorAll('[data-centinela-ws-channel]'))
        .map((el) => ({
            channel: String(el.dataset.centinelaWsChannel ?? '').trim(),
            visibility: String(el.dataset.centinelaWsVisibility ?? 'private').toLowerCase() === 'public' ? 'public' : 'private',
            event: String(el.dataset.centinelaWsEvent ?? '').trim(),
            livewireEvent: String(el.dataset.centinelaWsLivewireEvent ?? '').trim(),
            windowEvent: String(el.dataset.centinelaWsWindowEvent ?? '').trim(),
            chimeOnCall: String(el.dataset.centinelaWsChimeOnCall ?? '').toLowerCase() === 'true',
        }))
        .filter((target) => target.channel !== '' && target.event !== '');
}

export function initRealtimeSubscriptions(root = typeof document !== 'undefined' ? document : null, deps = {}) {
    bindWaitingRoomControls(root);

    const targets = collectRealtimeTargets(root);
    if (targets.length === 0) {
        return { connected: false, subscriptions: 0 };
    }

    const config = deps.config ?? readReverbClientConfig(root);
    if (!config.enabled) {
        return { connected: false, subscriptions: 0 };
    }

    const win = deps.window ?? (typeof window !== 'undefined' ? window : null);
    const EchoCtor = deps.Echo ?? Echo;
    const PusherCtor = deps.Pusher ?? Pusher;

    try {
        if (!activeEcho) {
            if (win) {
                win.Pusher = PusherCtor;
            }
            const useTls = config.scheme === 'https';

            activeEcho = new EchoCtor({
                broadcaster: 'reverb',
                key: config.key,
                wsHost: config.host,
                wsPort: config.port,
                wssPort: config.port,
                forceTLS: useTls,
                enabledTransports: useTls ? ['wss', 'ws'] : ['ws', 'wss'],
                authEndpoint: '/broadcasting/auth',
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': config.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            });
        }

        // Agrupar handlers por (visibility, channel, event) para no duplicar listeners.
        const grouped = new Map();
        for (const target of targets) {
            const key = `${target.visibility}|${target.channel}|${target.event}`;
            if (!grouped.has(key)) {
                grouped.set(key, {
                    visibility: target.visibility,
                    channel: target.channel,
                    event: target.event,
                    livewireEvents: new Set(),
                    windowEvents: new Set(),
                    chimeOnCall: false,
                });
            }
            const entry = grouped.get(key);
            if (target.livewireEvent) {
                entry.livewireEvents.add(target.livewireEvent);
            }
            if (target.windowEvent) {
                entry.windowEvents.add(target.windowEvent);
            }
            if (target.chimeOnCall) {
                entry.chimeOnCall = true;
            }
        }

        for (const [key, entry] of grouped.entries()) {
            if (activeSubscriptions.has(key)) {
                continue;
            }

            const channelInstance = entry.visibility === 'public'
                ? activeEcho.channel(entry.channel)
                : activeEcho.private(entry.channel);

            channelInstance.listen(entry.event, (payload) => {
                if (entry.chimeOnCall && soundEnabled && (payload?.action === 'called' || payload?.status === 'called')) {
                    playWaitingRoomChime(deps.AudioContext);
                }

                for (const lwEvent of entry.livewireEvents) {
                    scheduleLivewireDispatch(lwEvent, payload, win);
                }

                for (const winEvent of entry.windowEvents) {
                    if (win && typeof win.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
                        win.dispatchEvent(new CustomEvent(winEvent, { detail: payload }));
                    }
                }
            });

            activeSubscriptions.set(key, entry);
        }

        return { connected: true, subscriptions: activeSubscriptions.size };
    } catch {
        // Degradación silenciosa: wire:poll sigue operando en modo Offline-First.
        return { connected: false, subscriptions: 0 };
    }
}

export function destroyRealtimeSubscriptions() {
    for (const timer of dispatchTimers.values()) {
        clearTimeout(timer);
    }
    dispatchTimers.clear();

    if (clockIntervalId !== null && typeof window !== 'undefined') {
        window.clearInterval(clockIntervalId);
        clockIntervalId = null;
    }

    if (activeEcho) {
        const leftChannels = new Set();
        for (const entry of activeSubscriptions.values()) {
            if (!leftChannels.has(entry.channel)) {
                leftChannels.add(entry.channel);
                try {
                    activeEcho.leave(entry.channel);
                } catch {
                    // Ignorar errores de desconexión.
                }
            }
        }
        try {
            activeEcho.disconnect();
        } catch {
            // Ignorar errores de desconexión.
        }
        activeEcho = null;
    }

    activeSubscriptions.clear();
}

export function setWaitingRoomSoundEnabledForTest(enabled) {
    soundEnabled = Boolean(enabled);
}
