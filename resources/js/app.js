// Livewire 4 gestiona e inicializa Alpine.js automáticamente mediante @livewireScripts.

let mapModulePromise = null;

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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            void bootCentinelaLeafletMaps();
            void bootRateLimitWebSocket();
        });
    } else {
        void bootCentinelaLeafletMaps();
        void bootRateLimitWebSocket();
    }

    document.addEventListener('livewire:navigating', () => {
        void teardownCentinelaLeafletMaps();
    });

    document.addEventListener('livewire:navigated', () => {
        void bootCentinelaLeafletMaps();
    });
}
