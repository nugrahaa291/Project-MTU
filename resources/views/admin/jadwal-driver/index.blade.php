@extends('layouts.panel')
@section('judul', 'Jadwal Libur')
@section('content')
@if ($errors->any())
    <p class="mb-4 border border-red-200 bg-red-50 p-3 text-red-800" role="alert">{{ $errors->first() }}</p>
@endif
<div class="mb-5 flex flex-wrap gap-3">
    <button class="btn btn-primary" onclick="document.getElementById('tambah-libur').showModal()">Tambah libur driver</button>
    <button class="btn btn-outline" onclick="document.getElementById('impor-libur').showModal()">Import jadwal libur</button>
</div>
<form method="get" class="mb-4 flex flex-wrap items-end gap-3">
    <label class="label">Tanggal<input class="input" type="date" name="tanggal" value="{{ $tanggal }}" required></label>
    <label class="label">Cari driver<input class="input" type="search" name="cari" value="{{ request('cari') }}" placeholder="Nama atau NIP"></label>
    <label class="label">Unit<select class="input" name="unit_id">
        <option value="">Semua unit</option>
        @foreach ($unit as $u)<option value="{{ $u->id }}" @selected(request('unit_id') == $u->id)>{{ $u->nama }}</option>@endforeach
    </select></label>
    <button class="btn btn-dark">Tampilkan</button>
    <a class="btn btn-outline" href="{{ route('admin.jadwal-driver.index') }}">Reset</a>
</form>
<div class="table-wrap">
<table class="table-base">
    <thead><tr><th>NIP</th><th>Nama</th><th>Unit</th><th>Status</th><th>Driver pengganti</th><th>Keterangan</th></tr></thead>
    <tbody>@forelse ($baris as $r)
        <tr><td>{{ $r['nip'] }}</td><td>{{ $r['nama'] }}</td><td>{{ $r['unit'] }}</td><td>{{ $r['status'] }}</td>
            <td>{{ $r['pengganti'] ?? '—' }}</td><td>{{ $r['keterangan'] ?: '—' }}</td></tr>
    @empty
        <tr><td colspan="6" class="py-6 text-center">Tidak ada driver libur sesuai filter.</td></tr>
    @endforelse</tbody>
</table>
</div>
<dialog id="tambah-libur" aria-labelledby="judul-tambah" class="m-auto w-[min(92vw,28rem)] rounded-xl bg-white p-6 shadow-xl backdrop:bg-black/50">
    <form data-pengganti-url="{{ route('admin.jadwal-driver.pengganti-tersedia') }}" method="post" action="{{ route('admin.jadwal-driver.manual') }}" class="grid gap-4">
        @csrf
        <h2 id="judul-tambah" class="text-lg font-bold">Tambah libur driver</h2>
        <label class="label">Driver<select class="input" name="karyawan_id" required><option value="">Pilih driver</option>
            @foreach ($driver as $d)<option value="{{ $d->id }}">{{ $d->nama }} · {{ $d->nip }}</option>@endforeach
        </select></label>
        <label class="label">Tanggal mulai<input class="input" type="date" name="tanggal_mulai" value="{{ $tanggal }}" required></label>
        <label class="label">Tanggal akhir (opsional)<input class="input" type="date" name="tanggal_selesai"></label>
        <label class="label">Driver pengganti<select class="input" name="driver_pengganti_id"><option value="">Tanpa pengganti</option>
            @foreach ($driver as $d)<option value="{{ $d->id }}">{{ $d->nama }} · {{ $d->nip }}</option>@endforeach
        </select></label>
        <label class="label">Keterangan<textarea class="input" name="keterangan" maxlength="500"></textarea></label>
        <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Batal</button><button class="btn btn-primary">Simpan</button></div>
    </form>
</dialog>
<dialog id="impor-libur" aria-labelledby="judul-impor" class="m-auto w-[min(92vw,28rem)] rounded-xl bg-white p-6 shadow-xl backdrop:bg-black/50">
    <form method="post" enctype="multipart/form-data" action="{{ route('admin.jadwal-driver.direct-import') }}" class="grid gap-4">
        @csrf
        <h2 id="judul-impor" class="text-lg font-bold">Import jadwal libur</h2>
        <a class="btn btn-outline" href="{{ route('admin.jadwal-driver.template', ['format'=>'tabel_standar','tahun'=>substr($tanggal,0,4),'bulan'=>substr($tanggal,5,2)]) }}">Unduh contoh Excel</a>
        <p>Isi satu baris per driver dan tanggal libur. Hapus baris contoh yang tidak akan dijadwalkan.</p>
        <input type="hidden" name="tahun" value="{{ substr($tanggal,0,4) }}">
        <input type="hidden" name="bulan" value="{{ (int) substr($tanggal,5,2) }}">
        <label class="label">File jadwal<input type="file" name="file_jadwal" class="input" accept=".xlsx,.xls,.csv" required></label>
        <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Batal</button><button class="btn btn-primary">Impor</button></div>
    </form>
</dialog>
@endsection
