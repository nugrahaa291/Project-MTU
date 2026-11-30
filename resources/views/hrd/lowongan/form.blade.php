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
            @php
                $tanggal = $lowongan->tanggal_buka?->toDateString();
                $sudahDibuka = $lowongan->exists && $tanggal < today()->toDateString();
            @endphp
            <x-field name="tanggal_buka" label="Tanggal Dibuka" type="date" :min="today()->toDateString()"
                     :value="$sudahDibuka ? null : $tanggal" :required="! $sudahDibuka"
                     :hint="$sudahDibuka ? 'Kosongkan untuk mempertahankan tanggal '.$lowongan->tanggal_buka->format('d/m/Y').'.' : null" />
            <x-field name="tanggal_tutup" label="Tanggal Ditutup" type="date" :value="$lowongan->tanggal_tutup?->toDateString()" required />
        </div>
        @php
            $syaratLama = array_keys(array_filter($lowongan->paketDokumen()));
            $pilihan = array_intersect_key(\App\Models\Lamaran::DOKUMEN, config('dokumen_lamaran.berkas'));
            if (in_array('pendukung', $syaratLama, true)) {
                $pilihan['pendukung'] = config('dokumen_lamaran.pendukung.label');
            }
            $tercentang = session()->hasOldInput() ? (array) old('syarat_dokumen', []) : $syaratLama;
        @endphp
        <fieldset data-syarat-dokumen>
            <legend class="label">Syarat Dokumen</legend>
            <p class="mb-2 text-sm text-gray-500">Centang dokumen yang wajib diunggah pelamar.</p>
            <label class="mb-2 block rounded-md border border-line bg-gray-50 px-3 py-2 text-sm font-semibold" hidden data-pilih-semua-label>
                <input type="checkbox" class="mr-2" data-pilih-semua> Pilih semua
            </label>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($pilihan as $kode => $label)
                    <label class="flex cursor-pointer items-center gap-3 rounded-md border border-line px-3 py-2 text-sm">
                        <input type="checkbox" name="syarat_dokumen[]" value="{{ $kode }}" @checked(in_array($kode, $tercentang, true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @error('syarat_dokumen') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </fieldset>
        <x-field name="deskripsi" label="Deskripsi pekerjaan" as="textarea" :value="$lowongan->deskripsi" />
        <x-field name="persyaratan" label="Persyaratan" as="textarea" rows="5" :value="$lowongan->persyaratan" hint="Satu persyaratan per baris." />
        <div class="flex gap-2">
            <button class="btn btn-primary">Simpan</button>
            <a href="{{ route($rute.'.lowongan.index') }}" class="btn btn-outline">Batal</a>
        </div>
    </form>
@endsection
