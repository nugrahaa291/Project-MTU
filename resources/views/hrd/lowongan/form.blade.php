@extends('layouts.panel')
@section('judul', $lowongan->exists ? 'Edit Lowongan' : 'Buat Lowongan')

@section('content')
    @php $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd'; @endphp
    <form method="POST" class="card max-w-3xl space-y-4 p-6"
          action="{{ $lowongan->exists ? route($rute.'.lowongan.update', $lowongan) : route($rute.'.lowongan.store') }}">
        @csrf
        @if ($lowongan->exists) @method('PUT') @endif

        <x-field name="judul" label="Posisi" :value="$lowongan->judul" placeholder="Contoh: Staf Administrasi" required />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="jabatan_id" label="Unit / Penugasan" as="select" hint="Unit otomatis dipakai saat pelamar diterima." required>
                <option value="">Pilih Unit...</option>
                @foreach ($jabatan as $j)
                    <option value="{{ $j->id }}" @selected(old('jabatan_id', $lowongan->jabatan_id) == $j->id)>{{ $j->nama }}</option>
                @endforeach
            </x-field>
            <x-field name="lokasi" label="Lokasi Penempatan" :value="$lowongan->lokasi" required />
            <x-field name="kuota" label="Kuota" type="number" min="1" :value="$lowongan->kuota" required />
            <x-field name="status" label="Status" as="select" required>
                @foreach (\App\Enums\StatusLowongan::cases() as $s)
                    <option value="{{ $s->value }}" @selected(old('status', $lowongan->status?->value) === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </x-field>
            <x-field name="tanggal_buka" label="Tanggal Dibuka" type="date" :value="$lowongan->tanggal_buka?->toDateString()" required />
                        <x-field name="tanggal_tutup" label="Tanggal Ditutup" type="date" :value="$lowongan->tanggal_tutup?->toDateString()" required />
        </div>
        <x-field name="paket_dokumen" label="Paket dokumen" as="select" data-unit-pilih required>
            @foreach (config('dokumen_lamaran.paket') as $kode => $paket)
                <option value="{{ $kode }}" @selected(old('paket_dokumen', $lowongan->paket_dokumen ?: 'umum') === $kode)>{{ $paket['label'] }}</option>
            @endforeach
        </x-field>
        <details><summary>Lihat isi paket dokumen</summary>
        @foreach (config('dokumen_lamaran.paket') as $kode => $paket)
            <p class="font-semibold">{{ $paket['label'] }}</p>
            <ul data-unit-dokumen="{{ $kode }}" class="text-sm">
                @foreach ((new \App\Models\Lowongan(['paket_dokumen' => $kode]))->daftarDokumen() as $dokumen)
                    <li>{{ $dokumen['label'] }} · {{ $dokumen['wajib'] ? 'Wajib' : 'Opsional' }}</li>
                @endforeach
            </ul>
        @endforeach
        </details>
        <details><summary>Dokumen wajib tambahan</summary>
            @foreach (array_keys(config('dokumen_lamaran.berkas')) as $kode)
                <label class="block"><input type="checkbox" name="berkas_tambahan[]" value="{{ $kode }}" @checked(in_array($kode, old('berkas_tambahan', $lowongan->berkas_tambahan ?? [])))> {{ \App\Models\Lamaran::DOKUMEN[$kode] }}</label>
            @endforeach
        </details>
        <x-field name="deskripsi" label="Deskripsi pekerjaan" as="textarea" :value="$lowongan->deskripsi" />
        <x-field name="persyaratan" label="Persyaratan" as="textarea" rows="5" :value="$lowongan->persyaratan" hint="Satu persyaratan per baris." />
        <div class="flex gap-2">
            <button class="btn btn-primary">Simpan</button>
            <a href="{{ route($rute.'.lowongan.index') }}" class="btn btn-outline">Batal</a>
        </div>
    </form>
@endsection
