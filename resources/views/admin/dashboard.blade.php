@extends('layouts.panel')
@section('judul', 'Dashboard Utama Administrator')

@section('content')
    @php
        $total = $statistik['total_user_aktif'] + $statistik['total_user_nonaktif'];
        $persen = $total ? round(100 * $statistik['total_user_aktif'] / $total) : 0;
    @endphp
    <div class="dashboard-lead">
        <section class="metric-hero">
            <div><h2>Total pengguna</h2><strong>{{ number_format($total, 0, ',', '.') }}</strong>
                <p>{{ $statistik['total_user_aktif'] }} aktif · {{ $statistik['total_user_nonaktif'] }} nonaktif</p>
            </div>
            <div class="metric-ring" style="--share: {{ $persen }}%"><span>{{ $persen }}%<small>aktif</small></span></div>
        </section>
        <section class="shortcut-panel"><h2>Akses cepat</h2><div class="shortcut-grid">
            @foreach ([['admin.users.create','user','Tambah Pengguna'], ['admin.order.index','kalender','Jadwal Order'], ['admin.order.pemeriksaan','check','Periksa Order']] as [$rute,$ikon,$nama])
                <a href="{{ route($rute) }}"><span><x-ikon :nama="$ikon" /></span>{{ $nama }}</a>
            @endforeach
        </div></section>
    </div>
    {{-- KARTU OPERASIONAL (FITUR ADMIN HRD SEBELUMNYA) --}}
    <h3 class="mb-3 text-xs font-semibold tracking-wider text-gray-400 uppercase">Statistik Operasional Perusahaan</h3>
    @php
        $kartuOperasional = [
            ['Lowongan dibuka', $statistik['lowongan_dibuka'], route('admin.lowongan.index'), 'border-l-brand'],
            ['Lamaran baru', $statistik['lamaran_baru'], route('admin.seleksi.index', ['tab' => 'lamaran', 'status' => 'diajukan']), 'border-l-blue-500'],
            ['Tahap Interview', $statistik['lamaran_seleksi'], route('admin.seleksi.index', ['tab' => 'interview']), 'border-l-amber-500'],
            ['Karyawan aktif', $statistik['karyawan_aktif'], route('admin.karyawan.index'), 'border-l-emerald-600'],
            ['Izin menunggu keputusan', $statistik['izin_menunggu'], route('admin.izin.index'), 'border-l-amber-500'],
        ];
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($kartuOperasional as [$label, $angka, $url, $border])
            <a href="{{ $url }}" class="card metric-card block p-5 transition hover:shadow-md">
                <x-ikon :nama="['document','mail','search','users','kalender','check','clock'][$loop->index]" class="metric-icon" /><p class="metric-label">{{ $label }}</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ $angka }}</p>
            </a>
        @endforeach
    </div>

    <div class="mt-8">
            <div class="mb-3 flex items-center justify-between">
                <h3 class="font-bold text-gray-900">Lamaran Masuk Terbaru</h3>
                <a href="{{ route('admin.seleksi.index') }}" class="text-xs font-semibold text-brand hover:underline">Lihat Semua &rarr;</a>
            </div>
            <div class="table-wrap">
                <table class="table-base">
                    <thead><tr><th>Pelamar</th><th>Lowongan</th><th>Status</th><th></th></tr></thead>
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
                                    <a href="{{ route('admin.lamaran.show', $l) }}" class="font-semibold text-brand text-xs">Buka &rarr;</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-sm text-gray-500">Belum ada lamaran.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

@endsection
