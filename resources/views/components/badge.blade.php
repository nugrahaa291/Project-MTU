@props(['warna' => 'slate'])
@php
    $kelas = [
        'slate' => 'bg-slate-100 text-slate-700',
        'green' => 'bg-green-100 text-green-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'red' => 'bg-red-100 text-red-700',
        'blue' => 'bg-brand-soft text-brand',
        'brand' => 'bg-brand-soft text-brand-dark',
    ][$warna] ?? 'bg-slate-100 text-slate-700';
@endphp
<span {{ $attributes->merge(['class' => "inline-flex min-h-7 items-center rounded-full border border-current/10 px-2.5 py-0.5 text-xs font-semibold $kelas"]) }}>{{ $slot }}</span>
