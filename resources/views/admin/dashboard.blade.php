@extends('layouts.panel')
@section('judul', 'Dashboard Utama Administrator')

@section('content')
    <div class="dashboard-lead">
        <section class="metric-hero">
            <div>
                <h2>Karyawan aktif</h2>
                <strong>{{ number_format($statistik['karyawan_aktif'], 0, ',', '.') }}</strong>
            </div>
        </section>
        <section class="shortcut-panel">
            <h2>Akses cepat</h2>
            <div class="shortcut-grid">
                @foreach ([
                    ['admin.users.create', 'user', 'Tambah Pengguna'],
                    ['admin.order.index', 'kalender', 'Jadwal Driver'],
                    ['admin.order.pemeriksaan', 'check', 'Periksa Order'],
                ] as [$rute, $ikon, $nama])
                    <a href="{{ route($rute) }}"><span><x-ikon :nama="$ikon" /></span>{{ $nama }}</a>
                @endforeach
            </div>
        </section>
    </div>

    <h3 class="mb-3 text-xs font-semibold tracking-wider text-gray-400 uppercase">Statistik Operasional Perusahaan</h3>
    @php
        $kartuOperasional = [
            ['Lowongan dibuka', $statistik['lowongan_dibuka'], route('admin.lowongan.index'), 'document'],
            ['Lamaran baru', $statistik['lamaran_baru'], route('admin.seleksi.index', ['tab' => 'lamaran', 'status' => 'diajukan']), 'mail'],
            ['Tahap Interview', $statistik['lamaran_seleksi'], route('admin.seleksi.index', ['tab' => 'interview']), 'search'],
            ['Izin menunggu keputusan', $statistik['izin_menunggu'], route('admin.izin.index'), 'kalender'],
        ];
    @endphp

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($kartuOperasional as [$label, $angka, $url, $ikon])
            <a href="{{ $url }}" class="card metric-card flex min-w-0 flex-col p-4 transition hover:shadow-md lg:p-5">
                <x-ikon :nama="$ikon" class="metric-icon" />
                <p class="metric-label">{{ $label }}</p>
                <p class="mt-auto pt-1 text-3xl font-bold text-gray-900">{{ $angka }}</p>
            </a>
        @endforeach
    </div>

    <section id="lamaran-masuk-terbaru" aria-labelledby="judul-lamaran-terbaru" class="mt-8 scroll-mt-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h3 id="judul-lamaran-terbaru" class="font-bold text-gray-900">Lamaran Masuk Terbaru</h3>
            <a href="{{ route('admin.seleksi.index') }}" class="btn btn-outline btn-sm">Lihat Semua &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="table-base">
                <thead><tr><th>Pelamar</th><th>Lowongan</th><th>Status</th><th class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($lamaranTerbaru as $l)
                        <tr>
                            <td>
                                <p class="font-medium text-gray-900">{{ $l->nama }}</p>
                                <p class="text-xs text-gray-400">{{ $l->created_at->diffForHumans() }}</p>
                            </td>
                            <td class="text-xs text-gray-600">{{ $l->lowongan->judul }}</td>
                            <td><x-badge :warna="$l->status->warna()">{{ $l->status->label() }}</x-badge></td>
                            <td class="text-right">
                                <a href="{{ route('admin.lamaran.show', $l) }}" class="btn btn-outline btn-sm">Buka &rarr;</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-sm text-gray-500">Tidak ada lamaran pada halaman ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($lamaranTerbaru->hasPages())
            <nav aria-label="Halaman lamaran terbaru" class="mt-3 flex flex-wrap justify-end gap-2">
                @if ($lamaranTerbaru->previousPageUrl())
                    <a href="{{ $lamaranTerbaru->previousPageUrl() }}" class="btn btn-outline btn-sm" rel="prev">&larr; Sebelumnya</a>
                @endif
                @if ($lamaranTerbaru->nextPageUrl())
                    <a href="{{ $lamaranTerbaru->nextPageUrl() }}" class="btn btn-outline btn-sm" rel="next">Berikutnya &rarr;</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
