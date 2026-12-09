@props(['name' => 'modal', 'title' => '', 'maxWidth' => 'max-w-lg'])

<div
    x-show="{{ $name }}"
    x-cloak
    x-transition.opacity
    class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 p-0 sm:items-center sm:p-4"
    role="dialog"
    aria-modal="true"
    @keydown.escape.window="{{ $name }} = false"
>
    <div
        class="flex max-h-[92vh] w-full {{ $maxWidth }} flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl"
        @click.outside="{{ $name }} = false"
    >
        <div class="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
            <h2 class="text-base font-semibold text-ink-900">{{ $title }}</h2>
            <button type="button" class="text-ink-400 hover:text-ink-700" @click="{{ $name }} = false" aria-label="Fermer">
                <x-console.icon name="x" class="h-5 w-5" />
            </button>
        </div>

        <div class="scroll-thin flex-1 overflow-y-auto px-5 py-4">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
