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
</head>
<body>
@php
    $user = auth()->user();
    $menuAdmin = [
        ['admin.dashboard', 'Dashboard', 'admin.dashboard'],
        ['admin.lowongan.index', 'Lowongan', 'admin.lowongan.*'],
        ['admin.lamaran.index', 'Lamaran Masuk', 'admin.lamaran.*'],
        ['admin.interview.index', 'Hasil Interview', 'admin.interview.*'],
        ['admin.karyawan.index', 'Karyawan', 'admin.karyawan.*'],
        ['admin.kegiatan.index', 'Aktivitas Absensi', 'admin.kegiatan.*'],
        ['admin.izin.index', 'Pengajuan Izin', 'admin.izin.*'],
        ['admin.order.index', 'Jadwal Order Driver', 'admin.order.index'],
        ['admin.order.pemeriksaan', 'Pemeriksaan Order', 'admin.order.pemeriksaan'],
        ['admin.absensi.index', 'Absensi', 'admin.absensi.index'],
        ['admin.absensi.rekap', 'Rekap Absensi', 'admin.absensi.rekap'],
        ['admin.jabatan.index', 'Unit', 'admin.jabatan.*'],
        ['admin.jadwal-driver.index', 'Jadwal Libur Driver', 'admin.jadwal-driver.*'],
        ['admin.users.index', 'Manajemen Pengguna', 'admin.users.*'],
        ['admin.pengaturan', 'Pengaturan Sistem', 'admin.pengaturan'],
    ];
    $menuHrd = [
        ['hrd.dashboard', 'Dashboard', 'hrd.dashboard'],
        ['hrd.lowongan.index', 'Lowongan', 'hrd.lowongan.*'],
        ['hrd.lamaran.index', 'Lamaran Masuk', 'hrd.lamaran.*'],
        ['hrd.interview.index', 'Hasil Interview', 'hrd.interview.*'],
        ['hrd.karyawan.index', 'Karyawan', 'hrd.karyawan.*'],
    ];
    $menuKaryawan = [['karyawan.beranda', 'Absensi Saya', 'karyawan.*']];
    $menu = $user->isAdmin() ? $menuAdmin : ($user->isHrd() ? $menuHrd : $menuKaryawan);
@endphp

<div class="min-h-screen lg:flex">
    {{-- SIDEBAR --}}
    <aside id="sidebar" class="hidden w-full shrink-0 bg-ink text-gray-300 lg:block lg:min-h-screen lg:w-64">
        <div class="px-6 py-5 text-2xl font-bold text-white">{{ config('app.name') }}<span class="text-brand">.</span></div>
        <p class="px-6 pb-2 text-[11px] font-semibold tracking-widest text-gray-400 uppercase">Menu</p>
        <nav class="space-y-1 px-3 pb-6">
            @foreach ($menu as [$rute, $label, $pola])
                <a href="{{ route($rute) }}"
                   @if(request()->routeIs($pola)) aria-current="page" @endif
                   class="block rounded-md px-3 py-2 text-sm font-medium {{ request()->routeIs($pola) ? 'bg-brand text-white' : 'hover:bg-ink-soft hover:text-white' }}">
                    <x-ikon :nama="match($label) {
                        'Dashboard', 'Rekap Absensi' => 'trending', 'Lowongan', 'Pemeriksaan Order' => 'search',
                        'Karyawan', 'Manajemen Pengguna', 'Unit' => 'users', 'Hasil Interview' => 'check',
                        'Absensi', 'Aktivitas Absensi' => 'clock', 'Jadwal Order Driver', 'Jadwal Libur Driver' => 'kalender',
                        'Pengaturan Sistem' => 'shield', default => 'document',
                    }" class="size-[18px] shrink-0" />{{ $label }}
                </a>
            @endforeach
            <a href="{{ route('lowongan.index') }}" target="_blank"
               class="block rounded-md px-3 py-2 text-sm font-medium hover:bg-ink-soft hover:text-white">Lihat Portal Publik &nearr;</a>
        </nav>
    </aside>

    {{-- KONTEN --}}
    <div class="min-w-0 flex-1">
        <header class="flex items-center justify-between border-b border-line bg-white px-4 py-3 lg:px-8">
            <button type="button" data-toggle-sidebar class="btn btn-outline btn-sm lg:hidden">&#9776; Menu</button>
            <h1 class="hidden text-lg font-bold lg:block">@yield('judul', 'Dashboard')</h1>
            <div class="flex items-center gap-3 text-sm">
                <div class="text-right leading-tight">
                    <p class="font-semibold">{{ $user->name }}</p>
                    <p class="text-xs text-gray-500">{{ $user->role->label() }}</p>
                </div>
                <a href="{{ route('password.edit') }}" class="btn btn-outline btn-sm">Ganti Password</a>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="btn btn-dark btn-sm">Keluar</button>
                </form>
            </div>
        </header>

        <main class="p-4 lg:p-8">
            <h1 class="mb-4 text-xl font-bold lg:hidden">@yield('judul', 'Dashboard')</h1>
            <x-flash />
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
