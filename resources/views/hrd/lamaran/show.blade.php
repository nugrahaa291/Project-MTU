@extends('layouts.panel')
@section('judul', 'Detail Lamaran')

@section('content')
    @php
        $status = $lamaran->status;
        $bisaPeriksa = ! $lamaran->lolos_berkas_pada && $status->bisaPindahKe(\App\Enums\StatusLamaran::Ditolak);
        $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd';
    @endphp
    <a href="{{ route($rute.'.lamaran.index') }}" class="mb-3 inline-block text-sm text-gray-500 hover:text-brand">&larr; Daftar lamaran</a>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- DATA PELAMAR --}}
        <div class="space-y-6 xl:col-span-2">
            <div class="card p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold">{{ $lamaran->nama }}</h2>
                        <p class="font-mono text-xs text-gray-500">{{ $lamaran->kode }}</p>
                    </div>
                    <x-badge :warna="$status->warna()">{{ $lamaran->statusPublik() }}</x-badge>
                </div>

                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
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

            @include('hrd.lamaran.pemeriksaan')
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
        </div>

        {{-- AKSI --}}
        <aside class="space-y-4">
            <div class="card p-5 text-sm">
                <p class="text-gray-500">Kuota lowongan</p>
                <p class="text-2xl font-bold">{{ $lamaran->lowongan->diterima_count }} / {{ $lamaran->lowongan->kuota }}</p>
            </div>

            @if ($status === \App\Enums\StatusLamaran::Seleksi && $lamaran->dinilai_pada && $lamaran->rekomendasi_interview === 'lanjut')
                <form method="POST" action="{{ route($rute.'.lamaran.terima', $lamaran) }}" class="card space-y-3 border-green-200 p-5" data-konfirmasi="Terima pelamar dan kirim informasi mulai kerja?">
                    @csrf
                    <h3 class="font-bold text-green-700">Keputusan penerimaan</h3>
                    @include('hrd.lamaran.mulai-kerja')
                    <x-field name="catatan" label="Alasan penerimaan" as="textarea" maxlength="1000" hint="Jelaskan bagaimana kualifikasi, berkas, dan hasil interview mendukung penerimaan." required />
                    <button class="btn w-full bg-green-600 text-white hover:bg-green-700">Terima Pelamar</button>
                </form>
            @endif

            @if ($bisaPeriksa || ($status === \App\Enums\StatusLamaran::Seleksi && ($lamaran->dinilai_pada || $lamaran->kehadiran === 'absen')))
                <form method="POST" action="{{ route($rute.'.lamaran.tolak', $lamaran) }}" class="card space-y-3 p-5" data-konfirmasi="Tolak lamaran ini? Keputusan tidak dapat dibatalkan.">
                    @csrf
                    <h3 class="font-bold text-red-700">Tolak</h3>
                    <x-field name="alasan_penolakan" label="Alasan penolakan (internal)" as="textarea" maxlength="1000" required />
                    <button class="btn btn-danger w-full">Tolak Lamaran</button>
                </form>
            @endif

            @if ($status === \App\Enums\StatusLamaran::Diterima && $lamaran->mulai_kerja && ! $lamaran->aktivasi_pada)
                <details class="card p-5">
                    <summary>Informasi mulai kerja</summary>
                    @if ($lamaran->lokasi_seragam)
                        <p>Pengambilan seragam: {{ $lamaran->mulai_kerja->copy()->subDays(3)->format('d/m/Y') }} sampai {{ $lamaran->mulai_kerja->copy()->subDay()->format('d/m/Y') }} pukul 15.00 WIB.</p>
                    @endif
                    <form method="post" class="space-y-3" action="{{ route($rute.'.lamaran.mulai', $lamaran) }}">
                        @csrf
                        @include('hrd.lamaran.mulai-kerja')
                        <button class="btn btn-outline">Perbarui jadwal masuk</button>
                    </form>
                </details>
            @endif
            @if ($lamaran->karyawan)
                <a href="{{ route($rute.'.karyawan.show', $lamaran->karyawan) }}" class="btn btn-outline w-full">Lihat Data Karyawan &rarr;</a>
            @endif
        </aside>
    </div>
@endsection
