@extends('layouts.publik')
@section('judul', 'Perbarui password')
@section('content')
<div class="mx-auto max-w-md px-4 py-8">
    <form class="card space-y-4 p-5" method="post" action="{{ route('pelamar.password-mantan.update') }}">
        @csrf
        <h1 class="text-2xl font-bold">Perbarui password pelamar</h1>
        <x-field name="nip" label="NIP" :value="session('nip_password')" autocomplete="username" required />
        <x-field name="current_password" type="password" label="Password saat ini" autocomplete="current-password" required />
        <x-field name="password" type="password" label="Password baru" hint="Minimal 8 karakter dengan huruf dan angka." autocomplete="new-password" required />
        <x-field name="password_confirmation" type="password" label="Ulangi password baru" autocomplete="new-password" required />
        <button class="btn btn-primary">Simpan password</button>
    </form>
</div>
@endsection
