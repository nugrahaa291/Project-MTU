@extends('layouts.panel')
@section('judul', 'Jadwal Driver')
@section('content')
<section class="card mb-6 p-5">
    <h2 class="mb-4 text-lg font-bold">Status Driver</h2>
    <form data-filter-driver method="get" class="mb-4 flex flex-wrap items-end gap-3">
        @if (request()->filled('tanggal_order')) <input type="hidden" name="tanggal_order" value="{{ request('tanggal_order') }}"> @endif
        @if ($unit !== '') <input type="hidden" name="unit" value="{{ $unit }}"> @endif
        <label class="text-sm font-semibold">Atur tanggal
            <input class="input mt-1" type="date" name="tanggal" value="{{ $tanggal }}" required>
        </label>
        <label class="text-sm font-semibold">Pilih status
            <select name="status" class="input mt-1">
                <option value="">Semua status</option>
                @foreach ($pilihanStatus as $kode => $label)
                    <option value="{{ $kode }}" @selected(request('status') === $kode)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button class="btn btn-outline">Terapkan</button></noscript>
    </form>
    <div class="overflow-x-auto"><table class="table-base">
        <thead><tr><th>Driver</th><th>Status</th><th>Jadwal dan tujuan</th></tr></thead>
        <tbody>
    @forelse ($driverTampil as $k)
        <tr><td class="font-semibold">{{ $k->nama }}</td><td>{{ $pilihanStatus[$statusDriver[$k->id]] }}
        </td><td>
            @if (in_array($statusDriver[$k->id], ['libur','izin'], true))
                —
            @else
            @forelse ($jadwal->get($k->id, collect())->concat($berjalan->get($k->id, collect()))->unique('id') as $tugas)
                <p>{{ substr($tugas->berangkat, 0, 16) }} · {{ $tugas->tujuan }}</p>
            @empty
                —
            @endforelse
            @endif
        </td></tr>
    @empty
        <tr><td colspan="3">Tidak ada driver yang sesuai dengan filter.</td></tr>
    @endforelse
        </tbody>
    </table></div>
</section>
<form method="post" enctype="multipart/form-data" action="{{ route('admin.order.store') }}" class="card mb-6 grid gap-4 p-5 md:grid-cols-2">
    @csrf
    <h2 class="text-lg font-bold md:col-span-2">Jadwalkan order dari PT</h2>
    <x-field name="pemberi_instruksi" label="Pemberi instruksi (PT dan nama petugas)" maxlength="255" required />
    <x-field name="instruksi" label="Instruksi PT" maxlength="255" required />
    <x-field name="nomor_surat" label="Nomor surat jalan" required maxlength="100" placeholder="SJ-024/MTU/XI/2026" />
    <x-field name="surat_jalan" type="file" label="Dokumen surat jalan" hint="PDF, JPG, atau PNG. Maksimal 5 MB." required accept=".pdf,.jpg,.jpeg,.png" />
    <x-field name="unit_id" label="Unit driver" as="select" required>
        <option value="">{{ $unitOrder->isEmpty() ? 'Belum ada unit dengan driver aktif' : 'Pilih unit' }}</option>
        @foreach ($unitOrder as $unitDriver)
            <option value="{{ $unitDriver->id }}" @selected(old('unit_id') == $unitDriver->id)>{{ $unitDriver->nama }}</option>
        @endforeach
    </x-field>
    <x-field name="karyawan_id" label="Driver" as="select" data-driver-unit required>
        <option value="">Pilih driver</option>
        @foreach ($unitOrder as $unitDriver)
            @foreach ($unitDriver->karyawan as $k)
                <option value="{{ $k->id }}" data-unit="{{ $k->jabatan_id }}" @selected(old('karyawan_id') == $k->id)>{{ $k->nama }} · {{ $k->nip }}</option>
            @endforeach
        @endforeach
    </x-field>
    <x-field name="berangkat" label="Waktu" type="datetime-local" required />
    <x-field name="tujuan" label="Tujuan pengantaran" maxlength="255" required />
    <div class="flex justify-end border-t border-line pt-4 md:col-span-2"><button class="btn btn-primary">Jadwalkan order</button></div>
</form>
<h2 id="daftar-order" class="mb-3 text-lg font-bold">Daftar order</h2>
<form method="get" action="{{ route('admin.order.index') }}#daftar-order" class="mb-3 flex flex-wrap items-end gap-2">
    <input type="hidden" name="tanggal" value="{{ $tanggal }}">
    @if (request()->filled('status')) <input type="hidden" name="status" value="{{ request('status') }}"> @endif
    <label class="label">Atur tanggal
        <input type="date" name="tanggal_order" value="{{ request('tanggal_order') }}" class="input mt-1">
    </label>
    <label class="label">Cari unit
        <input type="search" name="unit" value="{{ $unit }}" maxlength="100" class="input mt-1" placeholder="Nama unit">
    </label>
    <button class="btn btn-outline">Cari</button>
    @if ($unit !== '' || request()->filled('tanggal_order'))
        <a class="btn btn-outline" href="{{ route('admin.order.index', request()->only('tanggal', 'status')) }}#daftar-order">Hapus pencarian</a>
    @endif
</form>
<div class="table-wrap"><table class="table-base">
<thead><tr><th>ID order</th><th>Jadwal</th><th>Driver</th><th>Unit</th><th>Tujuan</th><th>Instruksi PT</th><th>Status</th><th class="text-right">Tindakan</th></tr></thead>
<tbody>
@forelse ($daftar as $order)
<tr><td class="whitespace-nowrap">{{ $order->kodeOrder() }}</td><td>{{ $order->berangkat }}</td><td>{{ $order->karyawan->nama }}</td><td>{{ $order->karyawan->jabatan?->nama ?? '—' }}</td><td>{{ $order->tujuan }}</td>
<td>{{ $order->pemberi_instruksi }} · {{ $order->instruksi }}
@if ($order->nomor_surat)<p>Nomor surat jalan: {{ $order->nomor_surat }}</p>@endif
@if ($order->surat_jalan)<a class="underline" href="{{ route('admin.order.surat', $order) }}">Unduh surat jalan</a>@endif
</td><td>
@if ($order->bukti->isNotEmpty())
    {{ $order->bukti->contains(fn ($b) => $b->tahap_order === 'selesai' && $b->status->value === 'disetujui') ? 'Order selesai' : ($order->bukti->contains('tahap_order', 'selesai') ? 'Selesai dilaporkan' : 'Sedang menjalankan order') }}
@elseif ($order->kegiatan_id) Keberangkatan tercatat (arsip)
@elseif ($order->dibatalkan_pada) Dibatalkan
@else Dijadwalkan
@endif
</td><td class="text-right">
@if ($order->bukti->isNotEmpty())
    <a class="btn btn-outline btn-sm" href="{{ route('admin.order.pemeriksaan', ['order_id' => $order->id]) }}">Lihat pemeriksaan</a>
@elseif (! $order->kegiatan_id && ! $order->dibatalkan_pada)
    <form method="post" action="{{ route('admin.order.batal', $order) }}" data-konfirmasi="Batalkan order ini?">@csrf<button class="btn btn-outline btn-sm">Batalkan</button></form>
@else
    —
@endif
</td></tr>
@empty <tr><td colspan="8">{{ $unit !== '' || request()->filled('tanggal_order') ? 'Tidak ada order sesuai filter.' : 'Belum ada order yang dijadwalkan.' }}</td></tr> @endforelse
</tbody></table></div>{{ $daftar->links() }}
@endsection
