@props(['tone' => 'info', 'title' => null, 'message' => null, 'dismissible' => false])

@php
    $tones = [
        'info' => 'border-sky-200 bg-sky-50 text-sky-900',
        'success' => 'border-brand-200 bg-brand-50 text-brand-900',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'danger' => 'border-rose-200 bg-rose-50 text-rose-900',
        'rose' => 'border-rose-200 bg-rose-50 text-rose-900',
    ];
    $icons = [
        'info' => 'info',
        'success' => 'check',
        'warning' => 'alert',
        'danger' => 'alert',
        'rose' => 'alert',
    ];
    $classes = $tones[$tone] ?? $tones['info'];
    $icon = $icons[$tone] ?? $icons['info'];
@endphp

<div {{ $attributes->merge(['class' => "flex gap-3 rounded-xl border px-4 py-3 text-sm {$classes}"]) }} role="alert">
    <x-console.icon :name="$icon" class="mt-0.5 h-5 w-5 shrink-0" />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="{{ $title ? 'mt-0.5' : '' }}">
            {{ $message ?: $slot }}
        </div>
    </div>

    @if ($dismissible)
        <button
            type="button"
            class="shrink-0 opacity-60 hover:opacity-100"
            onclick="this.closest('[role=alert]').remove()"
            aria-label="Fermer"
        >
            <x-console.icon name="x" class="h-4 w-4" />
        </button>
    @endif
</div>
