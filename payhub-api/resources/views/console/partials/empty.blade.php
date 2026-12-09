@props(['icon' => 'card', 'title' => 'Aucun résultat', 'message' => null, 'colspan' => null])

<template x-if="{{ $shown ?? 'true' }}">
    <div class="py-12 text-center">
        <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-ink-100 text-ink-400">
            <x-console.icon :name="$icon" class="h-6 w-6" />
        </span>
        <p class="mt-3 text-sm font-medium text-ink-800">{{ $title }}</p>
        @if ($message)
            <p class="mx-auto mt-1 max-w-sm text-xs text-ink-500">{{ $message }}</p>
        @endif
        @isset($slot)
            <div class="mt-4">{{ $slot }}</div>
        @endisset
    </div>
</template>
