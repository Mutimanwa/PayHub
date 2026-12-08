<div
    x-show="confirmState.open"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 p-4 sm:items-center"
    role="dialog"
    aria-modal="true"
    @keydown.escape.window="confirmState.open && resolveConfirm(false)"
>
    <div class="w-full max-w-md rounded-2xl bg-white shadow-xl" @click.outside="resolveConfirm(false)">
        <div class="p-5">
            <h2 class="text-base font-semibold text-ink-900" x-text="confirmState.title"></h2>
            <p class="mt-1 text-sm text-ink-600" x-text="confirmState.message"></p>
        </div>
        <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
            <button type="button" class="btn-secondary btn-sm" @click="resolveConfirm(false)" x-text="confirmState.cancelLabel"></button>
            <button
                type="button"
                class="btn-sm"
                :class="confirmState.tone === 'rose' ? 'btn-danger' : 'btn-primary'"
                @click="resolveConfirm(true)"
                x-text="confirmState.confirmLabel"
            ></button>
        </div>
    </div>
</div>
