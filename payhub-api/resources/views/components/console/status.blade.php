@props(['status' => null, 'label' => null])

@php
    $tone = \App\Application\Http\Views\StatusTone::for((string) $status);
    $tones = [
        'emerald' => 'bg-brand-100 text-brand-800',
        'amber' => 'bg-amber-100 text-amber-800',
        'sky' => 'bg-sky-100 text-sky-800',
        'rose' => 'bg-rose-100 text-rose-700',
        'violet' => 'bg-violet-100 text-violet-700',
        'slate' => 'bg-ink-100 text-ink-600',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'badge '.($tones[$tone] ?? $tones['slate'])]) }}>
    {{ $label ?: \App\Application\Http\Views\StatusTone::label((string) $status) }}
</span>
