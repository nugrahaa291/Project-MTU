<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Dashboard') - {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="/password-visibility.css">
    <script defer src="/password-visibility.js"></script>
</head>
<body>
@php
    $user = auth()->user();
    $prefix = $user->isAdmin() ? 'admin' : 'hrd';
    $menu = [
        'Dashboard' => ['trending', [
            ['Dashboard', "$prefix.dashboard", ["$prefix.dashboard"]],
        ]],
        'Rekrutmen' => ['document', [
            ['Lowongan', "$prefix.lowongan.index", ["$prefix.lowongan.*"]],
            ['Seleksi', "$prefix.seleksi.index", ["$prefix.seleksi.*", "$prefix.lamaran.*", "$prefix.interview.*"]],
        ]],
    ];
    $pegawai = [['Data Karyawan', "$prefix.karyawan.index", ["$prefix.karyawan.*"]]];
    if ($user->isAdmin()) {
        $pegawai[] = ['Unit', 'admin.jabatan.index', ['admin.jabatan.*', 'admin.unit.*']];
        $menu['Kepegawaian'] = ['users', $pegawai];
        $menu['Jadwal Driver'] = ['kalender', [
            ['Jadwal & Status Driver', 'admin.order.index', ['admin.order.index']],
            ['Pemeriksaan Bukti', 'admin.order.pemeriksaan', ['admin.order.pemeriksaan']],
        ]];
        $menu['Kehadiran & Izin'] = ['clock', [
            ['Aktivitas Driver', 'admin.kegiatan.index', ['admin.kegiatan.*']],
            ['Pengajuan Izin', 'admin.izin.index', ['admin.izin.*']],
            ['Jadwal Kerja & Libur', 'admin.jadwal-driver.index', ['admin.jadwal-driver.*', 'admin.kalender.*']],
            ['Rekap', 'admin.absensi.rekap', ['admin.absensi.rekap', 'admin.absensi.index']],
        ]];
        $menu['Pengaturan'] = ['shield', [
            ['Akun Pengguna', 'admin.users.index', ['admin.users.*']],
            ['Pengaturan Sistem', 'admin.pengaturan', ['admin.pengaturan']],
        ]];
    } elseif ($user->isHrd()) {
        $menu['Data Karyawan'] = ['users', $pegawai];
    } else {
        $menu = ['Absensi Saya' => ['clock', [['Absensi Saya', 'karyawan.beranda', ['karyawan.*']]]]];
    }
    $grupAktif = null;
    $ruteTabAktif = null;
    foreach ($menu as $grup => [$ikon, $tabs]) {
        foreach ($tabs as [$nama, $rute, $pola]) {
            if (request()->routeIs(...$pola)) {
                $grupAktif = $grup;
                $ruteTabAktif = $rute;
                break 2;
            }
        }
    }
@endphp

@if ($user->isAdmin() || $user->isHrd())
<section class="desktop-required"><h1>Panel Admin &amp; HRD</h1><p>Buka panel pada layar desktop untuk melanjutkan.</p><a class="btn btn-outline" href="{{ route('lowongan.index') }}">Dashboard publik</a></section>
@endif
<div class="min-h-screen lg:flex {{ $user->isAdmin() || $user->isHrd() ? 'desktop-panel' : '' }}">
    {{-- SIDEBAR --}}
    <aside id="sidebar" class="hidden w-full shrink-0 bg-ink text-gray-300 lg:block lg:sticky lg:top-0 lg:h-dvh lg:self-start lg:overflow-y-auto lg:w-64">
        <div class="px-6 py-5"><x-merek class="mgrow-dark" /></div>
        <p class="px-6 pb-2 text-[11px] font-semibold tracking-widest text-gray-400 uppercase">Menu</p>
        <nav class="space-y-1 px-3 pb-6">
            @foreach ($menu as $grup => [$ikon, $tabs])
                <a href="{{ route($tabs[0][1]) }}"
                   @if ($grup === $grupAktif) aria-current="page" @endif
                   class="block rounded-md px-3 py-2 text-sm font-medium {{ $grup === $grupAktif ? 'bg-brand text-white' : 'hover:bg-ink-soft hover:text-white' }}">
                    <x-ikon :nama="$ikon" class="size-[18px] shrink-0" />{{ $grup }}
                </a>
            @endforeach
        </nav>
    </aside>

    {{-- KONTEN --}}
    <div class="min-w-0 flex-1">
        <header class="flex items-center justify-between border-b border-line bg-white px-4 py-3 lg:px-8">
            <button type="button" data-toggle-sidebar class="btn btn-outline btn-sm lg:hidden">&#9776; Menu</button>
            <h1 class="hidden text-lg font-bold lg:block">@yield('judul', 'Dashboard')</h1>
            <div class="flex flex-wrap items-center gap-2 text-sm">
                @if (($user->isAdmin() || $user->isHrd()) && ! $user->must_change_password)
                    @include('components.notifikasi-panel')
                @endif
                <details class="relative" data-profil-panel>
                    <summary class="btn btn-primary btn-panel-icon size-10 list-none p-0" aria-label="Menu profil" title="Menu profil">
                        <x-ikon nama="user" class="size-5" />
                    </summary>
                    <div class="absolute right-0 z-30 mt-2 w-56 max-w-[90vw] rounded-xl border border-line bg-white p-2 shadow-lg">
                        <div class="mb-1 border-b border-line px-3 py-2">
                            <p class="break-words font-semibold">{{ $user->name }}</p>
                            <p class="text-xs text-gray-500">{{ $user->role->label() }}</p>
                        </div>
                        <a href="{{ route('password.edit') }}" class="block rounded-md px-3 py-2 hover:bg-gray-50">Ganti Password</a>
                        <a href="{{ route('beranda') }}" target="_blank" rel="noopener" class="block rounded-md px-3 py-2 hover:bg-gray-50">Dashboard Publik</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="w-full rounded-md px-3 py-2 text-left font-semibold hover:bg-gray-50">Keluar</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main class="p-4 lg:p-8">
            <h1 class="mb-4 text-xl font-bold lg:hidden">@yield('judul', 'Dashboard')</h1>
            @if ($grupAktif && count($menu[$grupAktif][1]) > 1)
                <nav data-panel-tabs aria-label="{{ $grupAktif }}" class="mb-5 flex flex-wrap gap-1 rounded-2xl border border-line bg-white p-2 shadow-sm">
                    @foreach ($menu[$grupAktif][1] as [$nama, $rute])
                        <a href="{{ route($rute) }}" @if ($rute === $ruteTabAktif) aria-current="page" @endif
                           class="rounded-xl px-3 py-2 text-sm font-semibold {{ $rute === $ruteTabAktif ? 'bg-brand text-white' : 'text-ink hover:bg-brand-soft' }}">{{ $nama }}</a>
                    @endforeach
                </nav>
            @endif
            <x-flash />
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
