// Livewire 4 gestiona e inicializa Alpine.js automáticamente mediante @livewireScripts.

let mapModulePromise = null;
let realtimeModulePromise = null;

async function bootCentinelaLeafletMaps() {
    if (typeof document === 'undefined' || !document.querySelector('[data-centinela-map]')) {
        return;
    }

    mapModulePromise ??= import('./map.js');
    const { initAllLeafletMaps } = await mapModulePromise;
    await initAllLeafletMaps(document);
}

async function teardownCentinelaLeafletMaps() {
    if (!mapModulePromise) {
        return;
    }

    const { destroyAllLeafletMaps } = await mapModulePromise;
    destroyAllLeafletMaps();
}

async function bootCentinelaRealtime() {
    if (
        typeof document === 'undefined'
        || (!document.querySelector('[data-centinela-ws-channel]') && !document.querySelector('[data-waiting-room-sound-toggle]'))
    ) {
        return;
    }

    realtimeModulePromise ??= import('./centinela-ws.js');
    const { initRealtimeSubscriptions } = await realtimeModulePromise;
    initRealtimeSubscriptions(document);
}

async function teardownCentinelaRealtime() {
    if (!realtimeModulePromise) {
        return;
    }

    const { destroyRealtimeSubscriptions } = await realtimeModulePromise;
    destroyRealtimeSubscriptions();
}

function bindPasswordVisibilityToggles() {
    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-password-toggle]') : null;
        if (!button) {
            return;
        }

        const wrapper = button.closest('[data-password-field]');
        const input = wrapper?.querySelector('[data-password-input]');
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        const isVisible = input.type === 'text';
        input.type = isVisible ? 'password' : 'text';

        const nextLabel = isVisible ? 'Mostrar contraseña' : 'Ocultar contraseña';
        button.setAttribute('aria-label', nextLabel);
        button.setAttribute('aria-pressed', isVisible ? 'false' : 'true');
        button.setAttribute('title', nextLabel);

        const showIcon = button.querySelector('[data-password-icon-show]');
        const hideIcon = button.querySelector('[data-password-icon-hide]');
        showIcon?.classList.toggle('hidden', !isVisible);
        showIcon?.classList.toggle('inline-flex', isVisible);
        hideIcon?.classList.toggle('hidden', isVisible);
        hideIcon?.classList.toggle('inline-flex', !isVisible);
    });
}

function bindTwoFactorControls() {
    document.addEventListener('click', async (event) => {
        const copyBtn = event.target instanceof Element ? event.target.closest('[data-copy-text]') : null;
        if (copyBtn instanceof HTMLButtonElement) {
            const text = copyBtn.dataset.copyText ?? '';
            if (text && navigator.clipboard?.writeText) {
                try {
                    await navigator.clipboard.writeText(text);
                    const original = copyBtn.dataset.originalLabel ?? copyBtn.textContent?.trim() ?? 'Copiar';
                    copyBtn.dataset.originalLabel = original;
                    copyBtn.textContent = copyBtn.dataset.copyFeedback ?? 'Copiado';
                    window.setTimeout(() => {
                        copyBtn.textContent = original;
                    }, 2000);
                } catch {
                    // El usuario puede seleccionar y copiar manualmente el texto visible.
                }
            }
            return;
        }

        const toggleBtn = event.target instanceof Element ? event.target.closest('[data-two-factor-toggle]') : null;
        if (!(toggleBtn instanceof HTMLButtonElement)) {
            return;
        }

        const form = toggleBtn.closest('[data-two-factor-form]');
        const totpPanel = form?.querySelector('[data-two-factor-totp-panel]');
        const recoveryPanel = form?.querySelector('[data-two-factor-recovery-panel]');
        const totpInput = totpPanel?.querySelector('input');
        const recoveryInput = recoveryPanel?.querySelector('input');
        if (!totpPanel || !recoveryPanel || !(totpInput instanceof HTMLInputElement) || !(recoveryInput instanceof HTMLInputElement)) {
            return;
        }

        const showingRecovery = !recoveryPanel.classList.contains('hidden');
        if (showingRecovery) {
            recoveryPanel.classList.add('hidden');
            recoveryInput.disabled = true;
            recoveryInput.value = '';
            totpPanel.classList.remove('hidden');
            totpInput.disabled = false;
            totpInput.focus();
            toggleBtn.textContent = 'Usar un código de recuperación';
        } else {
            totpPanel.classList.add('hidden');
            totpInput.disabled = true;
            totpInput.value = '';
            recoveryPanel.classList.remove('hidden');
            recoveryInput.disabled = false;
            recoveryInput.focus();
            toggleBtn.textContent = 'Usar código de 6 dígitos del autenticador';
        }
    });
}

async function bootRateLimitWebSocket() {
    if (typeof document === 'undefined') {
        return;
    }

    const panel = document.querySelector('[data-rate-limit-panel]');
    if (!panel) {
        return;
    }

    const { initRateLimitWebSocket } = await import('./rate-limit-ws.js');
    initRateLimitWebSocket(panel);
}

if (typeof document !== 'undefined') {
    bindPasswordVisibilityToggles();
    bindTwoFactorControls();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            void bootCentinelaLeafletMaps();
            void bootCentinelaRealtime();
            void bootRateLimitWebSocket();
        });
    } else {
        void bootCentinelaLeafletMaps();
        void bootCentinelaRealtime();
        void bootRateLimitWebSocket();
    }

    document.addEventListener('livewire:navigating', () => {
        void teardownCentinelaLeafletMaps();
        void teardownCentinelaRealtime();
    });

    document.addEventListener('livewire:navigated', () => {
        void bootCentinelaLeafletMaps();
        void bootCentinelaRealtime();
    });
}
