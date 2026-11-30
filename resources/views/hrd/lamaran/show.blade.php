@extends('layouts.panel')
@section('judul', 'Detail Lamaran')

@section('content')
    @php
        $status = $lamaran->status;
        $bisaPeriksa = ! $lamaran->lolos_berkas_pada
            && in_array($status, [\App\Enums\StatusLamaran::Diajukan, \App\Enums\StatusLamaran::Seleksi], true);
        $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd';
        $asal = match (request('tab')) {
            'interview' => 'interview',
            'riwayat' => 'riwayat',
            default => 'lamaran',
        };
        $labelKembali = ['lamaran' => 'Daftar lamaran', 'interview' => 'Kembali ke Interview', 'riwayat' => 'Kembali ke Riwayat'];
        $statusCardBorder = match ($lamaran->warnaPublik()) {
            'green' => 'border-l-green-600',
            'red' => 'border-l-red-600',
            default => 'border-l-amber-400',
        };
    @endphp
    <a href="{{ route($rute.'.seleksi.index', ['tab' => $asal, ...request()->only('page', 'q', 'lowongan_id', 'status')]) }}" class="btn btn-outline btn-sm mb-3">&larr; {{ $labelKembali[$asal] }}</a>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        {{-- DATA PELAMAR --}}
        <div class="min-w-0">
            <div class="card border-l-4 p-4 {{ $statusCardBorder }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold">{{ $lamaran->nama }}</h2>
                        <p class="font-mono text-xs text-gray-500">{{ $lamaran->kode }}</p>
                    </div>
                    <x-badge :warna="$lamaran->warnaPublik()">{{ $lamaran->statusPublik() }}</x-badge>
                </div>

                <dl class="mt-3 grid gap-2 break-words text-sm sm:grid-cols-2">
                    @foreach ([
                        'NIK' => $lamaran->nik,
                        'Email' => $lamaran->email,
                        'No. HP' => $lamaran->no_hp,
                        'Jenis kelamin' => $lamaran->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan',
                        'Tempat, tgl lahir' => $lamaran->tempat_lahir.', '.$lamaran->tanggal_lahir->translatedFormat('d F Y'),
                        'Pendidikan' => $lamaran->pendidikan,
                        'Melamar' => $lamaran->lowongan->judul,
                        'Dikirim' => $lamaran->created_at->translatedFormat('d F Y, H:i'),
                    ] as $k => $v)
                        <div><dt class="text-gray-500">{{ $k }}</dt><dd class="font-medium">{{ $v }}</dd></div>
                    @endforeach
                    <div class="sm:col-span-2"><dt class="text-gray-500">Alamat</dt><dd class="font-medium">{{ $lamaran->alamat }}</dd></div>
                </dl>
            </div>

        </div>
        <div class="min-w-0 space-y-3">
            @if ($lamaran->siapDiterima())
                <form method="POST" action="{{ route($rute.'.lamaran.terima', $lamaran) }}" class="card space-y-3 border-green-200 p-5" data-konfirmasi="Terima pelamar dan kirim informasi mulai kerja?">
                    @csrf
                    <h3 class="font-bold">Keputusan penerimaan</h3>
                    <x-field name="catatan" label="Alasan penerimaan" as="textarea" maxlength="1000" hint="Catat kualifikasi dan kelengkapan berkas yang mendukung keputusan." required />
                    @include('hrd.lamaran.mulai-kerja')
                    <button class="btn btn-primary w-full">Terima Pelamar</button>
                </form>
            @endif

            @if ($status === \App\Enums\StatusLamaran::Diterima && $lamaran->mulai_kerja && ! $lamaran->aktivasi_pada)
                <details class="card p-5">
                    <summary>Informasi mulai kerja</summary>
                    <form method="post" class="space-y-3" action="{{ route($rute.'.lamaran.mulai', $lamaran) }}">
                        @csrf
                        @include('hrd.lamaran.mulai-kerja')
                        <button class="btn btn-dark">Perbarui jadwal masuk</button>
                    </form>
                </details>
            @endif
            @if ($lamaran->karyawan)
                <a href="{{ route($rute.'.karyawan.show', $lamaran->karyawan) }}" class="btn btn-dark w-full">Lihat Data Karyawan &rarr;</a>
            @endif
            @if ($lamaran->lolos_berkas_pada)
                @include('hrd.lamaran.penilaian')
            @endif
            @if ($status === \App\Enums\StatusLamaran::Ditutup)
                <p class="card p-5 text-sm">Sistem menutup lamaran ini karena pelamar sudah menjadi karyawan aktif.</p>
            @endif
            @if ($lamaran->catatan || $lamaran->diputuskan_pada)
                <div class="card p-6 text-sm">
                    <h3 class="mb-1 font-bold">Keputusan HRD · {{ $lamaran->status_sebelum_ditutup ? \App\Enums\StatusLamaran::from($lamaran->status_sebelum_ditutup)->label() : $lamaran->statusPublik() }}</h3>
                    <p class="text-gray-500">{{ $lamaran->pengambilKeputusan?->name }} {{ $lamaran->diputuskan_pada?->translatedFormat('d F Y, H:i') }}</p>
                    <p class="mt-1 whitespace-pre-line">{{ $lamaran->catatan ?: '-' }}</p>
                </div>
            @endif
            @if ($bisaPeriksa)
                @include('hrd.lamaran.pemeriksaan')
            @else
                <details class="card p-4">
                    <summary class="cursor-pointer font-semibold">Lihat berkas dan catatan pemeriksaan</summary>
                    @include('hrd.lamaran.pemeriksaan')
                </details>
            @endif
        </div>
    </div>
@endsection
