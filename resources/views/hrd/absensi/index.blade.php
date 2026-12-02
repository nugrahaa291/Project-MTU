@extends('layouts.panel')
@section('judul', 'Catatan Manual')

@section('content')
    @if (auth()->user()?->isAdmin())
        <h2 class="mt-8 mb-3 text-lg font-bold">Catat Izin / Sakit / Cuti / Alpa</h2>
        <form method="POST" action="{{ route('admin.absensi.store') }}" class="card grid max-w-4xl gap-4 p-5 sm:grid-cols-4">
            @csrf
            <x-field name="karyawan_id" label="Karyawan" as="select" required>
                <option value="">Pilih...</option>
                @foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected(old('karyawan_id') == $k->id)>{{ $k->nama }}</option>@endforeach
            </x-field>
            <x-field name="tanggal" label="Tanggal" type="date" :value="$hariIni" required />
            <x-field name="status" label="Status" as="select" required>
                @foreach (\App\Enums\StatusAbsensi::manual() as $s)<option value="{{ $s->value }}" @selected(old('status') === $s->value)>{{ $s->label() }}</option>@endforeach
            </x-field>
            <x-field name="keterangan" label="Keterangan" />
            <div class="sm:col-span-4"><button class="btn btn-primary">Simpan Catatan</button></div>
        </form>
    @endif
@endsection
