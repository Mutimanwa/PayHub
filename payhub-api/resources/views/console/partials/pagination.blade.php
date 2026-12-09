@props(['meta' => null])

<div class="flex flex-wrap items-center justify-between gap-3 border-t border-ink-100 px-4 py-3 text-xs text-ink-500" x-show="meta">
    <p>
        Page <span class="font-medium text-ink-700" x-text="meta?.current_page ?? 1"></span>
        sur <span class="font-medium text-ink-700" x-text="meta?.last_page ?? 1"></span>
        · <span x-text="meta?.total ?? 0"></span> résultat(s)
    </p>

    <div class="flex items-center gap-1">
        <button
            type="button"
            class="btn-secondary btn-sm"
            :disabled="!meta || meta.current_page <= 1"
            @click="goToPage(meta.current_page - 1)"
        >
            <x-console.icon name="chevron-left" class="h-4 w-4" />
            Précédent
        </button>
        <button
            type="button"
            class="btn-secondary btn-sm"
            :disabled="!meta || meta.current_page >= meta.last_page"
            @click="goToPage(meta.current_page + 1)"
        >
            Suivant
            <x-console.icon name="chevron-right" class="h-4 w-4" />
        </button>
    </div>
</div>
