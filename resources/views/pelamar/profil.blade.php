@extends('layouts.publik')
@section('judul', 'Profil Saya')
@section('content')
<div class="mx-auto grid max-w-5xl gap-6 px-4 py-8 md:grid-cols-2">
    <section class="card p-5 sm:p-8">
        <h1 class="mb-6 text-2xl font-bold">Profil Saya</h1>
        <dl class="space-y-4">
            <div>
                <dt class="text-sm text-gray-500">Nama</dt>
                <dd class="font-semibold">{{ $pelamar->nama }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500">Email</dt>
                <dd class="break-all font-semibold">{{ $pelamar->email }}</dd>
            </div>
            @if ($pelamar->user?->karyawan)
                <div>
                    <dt class="text-sm text-gray-500">NIP</dt>
                    <dd class="font-semibold">{{ $pelamar->user->karyawan->nip }}</dd>
                </div>
            @endif
        </dl>
    </section>

    <section class="card p-5 sm:p-8">
        <h2 class="mb-2 text-xl font-bold">Ubah password</h2>
        @if ($pelamar->user_id)
            <p class="mb-5 text-sm text-gray-600">Password baru juga digunakan untuk akun karyawan dan portal absensi.</p>
        @else
            <p class="mb-5 text-sm text-gray-600">Gunakan password baru untuk masuk ke akun pelamar.</p>
        @endif
        <form method="post" action="{{ route('pelamar.password.update') }}" class="space-y-4">
            @csrf
            @method('PUT')
            @if ($pelamar->password || $pelamar->user_id)
                <x-field name="current_password" label="Password saat ini" type="password" autocomplete="current-password" required />
            @endif
            <x-field name="password" label="Password baru" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Ulangi password baru" type="password" autocomplete="new-password" required />
            <button class="btn btn-primary w-full">Simpan password</button>
        </form>
    </section>
</div>
@endsection
