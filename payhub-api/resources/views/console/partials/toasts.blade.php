<div
    class="pointer-events-none fixed bottom-4 right-4 z-50 flex w-full max-w-sm flex-col gap-2"
    aria-live="polite"
    aria-atomic="true"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            class="pointer-events-auto flex items-start gap-3 rounded-xl border px-4 py-3 shadow-lg"
            :class="{
                'border-brand-200 bg-brand-50 text-brand-900': toast.tone === 'emerald',
                'border-rose-200 bg-rose-50 text-rose-900': toast.tone === 'rose',
                'border-amber-200 bg-amber-50 text-amber-900': toast.tone === 'amber',
                'border-sky-200 bg-sky-50 text-sky-900': toast.tone === 'sky',
            }"
            role="status"
        >
            <x-console.icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
            <p class="min-w-0 flex-1 text-sm" x-text="toast.message"></p>
            <button type="button" class="shrink-0 opacity-60 hover:opacity-100" @click="dismiss(toast.id)" aria-label="Fermer">
                <x-console.icon name="x" class="h-4 w-4" />
            </button>
        </div>
    </template>
</div>
