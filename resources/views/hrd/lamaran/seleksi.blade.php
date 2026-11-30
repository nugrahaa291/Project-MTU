@extends('layouts.panel')
@section('judul', 'Seleksi')

@section('content')
    @php
        $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd';
        $tabs = [
            'lamaran' => 'Lamaran Masuk',
            'interview' => 'Interview',
            'riwayat' => 'Riwayat',
        ];
    @endphp

    <nav aria-label="Tahap seleksi" class="mb-4 flex flex-wrap gap-2">
        @foreach ($tabs as $nilai => $label)
            <a href="{{ route($rute.'.seleksi.index', ['tab' => $nilai]) }}"
               class="btn {{ $tab === $nilai ? 'btn-primary' : 'btn-outline' }}"
               @if ($tab === $nilai) aria-current="page" @endif>
                {{ $label }}
            </a>
        @endforeach
    </nav>

    @if ($tab === 'lamaran')
        @include('hrd.lamaran.index')
    @else
        @include('hrd.lamaran.interview', ['tahap' => $tab])
    @endif
@endsection
