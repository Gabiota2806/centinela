<div wire:init="checkStatus" wire:poll.60s="checkStatus" data-testid="hub-connection-status" role="status" aria-live="polite">
    @if ($status === 'online')
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-brand-50 text-brand-petroleo border border-line">
            <span class="w-2 h-2 rounded-full bg-ok shrink-0"></span>
            <span>Conectado a la red de vigilancia</span>
        </span>
    @elseif ($status === 'offline')
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-warn/10 text-warn border border-warn/30">
            <span class="w-2 h-2 rounded-full bg-warn shrink-0"></span>
            <span>Sin conexión: el CAPS sigue funcionando normalmente</span>
        </span>
    @else
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-canvas text-ink-muted border border-line">
            <span class="w-2 h-2 rounded-full bg-ink-subtle animate-pulse shrink-0"></span>
            <span>Verificando conexión con la red de vigilancia...</span>
        </span>
    @endif
</div>
