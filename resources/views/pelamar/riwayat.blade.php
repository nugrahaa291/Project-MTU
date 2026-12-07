@extends('layouts.publik')
@section('judul', 'Lamaran Saya')
@section('content')
<div class="mx-auto max-w-5xl px-4 py-8">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0"><h1 class="text-2xl font-bold">Lamaran Saya</h1><p class="break-all text-gray-600">{{ $pelamar->email }}</p></div>
    </div>
    @if ($pelamar->karyawanAktif())
        <div class="mb-4 space-y-2">
            <p>{{ \App\Services\KelayakanLamaran::PESAN_AKTIF }}</p>
            <a class="btn btn-dark" href="{{ route('pwa') }}">Masuk ke Portal Karyawan</a>
        </div>
    @else
        <a class="btn btn-dark mb-4" href="{{ route('lowongan.index') }}">Cari Lowongan</a>
    @endif
    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($daftar as $lamaran)
            @php
                $statusCardBorder = match ($lamaran->warnaPublik()) {
                    'green' => 'border-l-green-600',
                    'red' => 'border-l-red-600',
                    default => 'border-l-amber-400',
                };
            @endphp
            <article class="card min-w-0 border-l-4 p-5 {{ $statusCardBorder }}">
                <p class="text-sm text-gray-500">{{ $lamaran->kode }} · {{ $lamaran->created_at->translatedFormat('d F Y') }}</p>
                <h2 class="my-2 break-words text-lg font-bold">{{ $lamaran->lowongan->namaKontekstual() }}</h2>
                @if ($lamaran->pelamar_id === null)
                    <x-badge :warna="$lamaran->warnaPublik()">{{ $lamaran->status->label() }}</x-badge>
                    <p class="mt-3 text-sm">Lamaran asal yang tercatat pada data karyawan Anda.</p>
                @else
                    <x-badge :warna="$lamaran->warnaPublik()">{{ $lamaran->statusPublik() }}</x-badge>
                    @include('pelamar.tindak-lanjut')
                @endif
            </article>
        @empty
            <p class="card p-5">{{ $pelamar->user_id ? 'Belum ada riwayat lamaran yang terhubung ke akun Anda.' : 'Belum ada lamaran.' }}</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $daftar->links() }}</div>
    @if (! $pelamar->user_id && session('pelamar.profil_untuk_nip') === $pelamar->id)
        <details class="card mt-5 p-5" @if ($errors->has('nip') || $errors->has('password')) open @endif>
            <summary class="cursor-pointer font-semibold">Sudah menjadi karyawan dan punya NIP?</summary>
            <p class="my-3 text-sm">Setelah terhubung, gunakan password karyawan untuk kedua portal. Anda bisa mengganti password di <a class="underline" href="{{ route('pwa') }}">halaman Absen</a>.</p>
            <form class="grid items-end gap-3 sm:grid-cols-3" method="post" action="{{ route('pelamar.hubungkan.karyawan') }}">
                @csrf
                <x-field name="nip" label="NIP karyawan" autocomplete="username" required />
                <x-field name="password" type="password" label="Password karyawan" autocomplete="current-password" required />
                <button class="btn btn-dark">Hubungkan akun</button>
            </form>
        </details>
    @endif
</div>
@endsection
