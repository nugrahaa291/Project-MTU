@extends('layouts.publik')
@section('judul', 'Notifikasi')

@section('content')
    <div class="mx-auto max-w-3xl px-4 py-8">
        <h1 class="mb-6 text-2xl font-bold">Notifikasi</h1>
        <div class="space-y-3">
            @forelse ($notifikasi as $item)
                @php
                    $statusCardBorder = match ($item->data['warna'] ?? 'amber') {
                        'green' => 'border-l-green-600',
                        'red' => 'border-l-red-600',
                        default => 'border-l-amber-400',
                    };
                @endphp
                <article class="card flex flex-wrap items-start justify-between gap-4 border-l-4 p-5 {{ $statusCardBorder }}">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h2 class="font-bold">{{ $item->data['judul'] ?? 'Pembaruan lamaran' }}</h2>
                            <x-badge :warna="$item->data['warna'] ?? 'amber'">{{ $item->data['status'] ?? 'Menunggu pemeriksaan' }}</x-badge>
                        </div>
                        <p class="mt-1 text-sm">{{ $item->data['pesan'] ?? '' }}</p>
                        @if (isset($item->data['jadwal']))
                            <p class="mt-2 text-sm">Jadwal: {{ $item->data['jadwal'] }}</p>
                            <p class="text-sm">Alamat: {{ $item->data['alamat'] }}</p>
                            <p class="text-sm">Narahubung: {{ $item->data['narahubung'] }}</p>
                        @endif
                        <p class="mt-2 text-xs text-gray-500">{{ $item->created_at->translatedFormat('d F Y, H:i') }}</p>
                    </div>
                    @if (! $item->read_at)
                        <form method="post" action="{{ route('pelamar.notifikasi.baca', $item->id) }}">
                            @csrf
                            <button class="btn btn-dark btn-sm">Tandai dibaca</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="card p-5">Belum ada notifikasi.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $notifikasi->links() }}</div>
    </div>
@endsection
