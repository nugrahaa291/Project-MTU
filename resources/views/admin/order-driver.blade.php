@extends('layouts.panel')
@section('judul', 'Jadwal Order Driver')
@section('content')
<form method="get" class="card mb-3 p-4">
    <label>Ketersediaan driver untuk tanggal <input type="date" name="tanggal" value="{{ $tanggal }}" required></label>
    <button class="btn btn-outline">Lihat ketersediaan</button>
    @foreach ($driver as $k)
        <p>{{ $k->nama }} · {{ match (true) {
            (bool) $k->libur => 'Libur terjadwal', (bool) $k->izin => 'Sakit / izin', (bool) $k->izin_menunggu => 'Menunggu keputusan izin',
            $tanggal === now(config('absensi.timezone'))->toDateString() && $berjalan->has($k->id) => 'Sedang menjalankan order',
            $jadwal->has($k->id) => 'Order terjadwal', (bool) $k->selesai_dilaporkan => 'Tersedia · Selesai dilaporkan, menunggu pemeriksaan', default => 'Tersedia',
        } }}
        @foreach ($jadwal->get($k->id, collect()) as $tugas) · {{ substr($tugas->berangkat, 11, 5) }} {{ $tugas->tujuan }} @endforeach</p>
    @endforeach
</form>
<form method="post" enctype="multipart/form-data" action="{{ route('admin.order.store') }}" class="card mb-6 grid gap-4 p-5 md:grid-cols-2">
    @csrf
    <h2 class="text-lg font-bold md:col-span-2">Jadwalkan order dari PT</h2>
    <x-field name="pemberi_instruksi" label="Pemberi instruksi (PT dan nama petugas)" maxlength="255" required />
    <x-field name="instruksi" label="Instruksi PT" maxlength="255" required />
    <x-field name="nomor_surat" label="Nomor surat jalan (wajib)" required maxlength="100" placeholder="SJ-024/MTU/XI/2026" />
    <x-field name="surat_jalan" type="file" label="Unggah surat jalan (wajib, PDF/JPG/PNG, maks. 5 MB)" required accept=".pdf,.jpg,.jpeg,.png" />
    <x-field name="karyawan_id" label="Driver" as="select" required>
        <option value="">Pilih driver</option>
        @foreach ($driver as $k)<option value="{{ $k->id }}" @selected(old('karyawan_id') == $k->id)>{{ $k->nama }} · {{ $k->nip }}</option>@endforeach
    </x-field>
    <x-field name="berangkat" :label="'Jadwal keberangkatan ('.config('absensi.timezone').')'" type="datetime-local" required />
    <x-field name="tujuan" label="Tujuan pengantaran" maxlength="255" required />
    <div class="self-end"><button class="btn btn-primary">Jadwalkan order</button></div>
</form>
<div class="table-wrap"><table class="table-base">
<thead><tr><th>Jadwal</th><th>Driver</th><th>Tujuan</th><th>Instruksi PT</th><th>Status</th></tr></thead>
<tbody>
@forelse ($daftar as $order)
<tr><td>{{ $order->berangkat }}</td><td>{{ $order->karyawan->nama }}</td><td>{{ $order->tujuan }}</td>
<td>{{ $order->pemberi_instruksi }} · {{ $order->instruksi }}
@if ($order->nomor_surat)<p>Nomor surat jalan: {{ $order->nomor_surat }}</p>@endif
@if ($order->surat_jalan)<a class="underline" href="{{ route('admin.order.surat', $order) }}">Unduh surat jalan</a>@endif
</td><td>
@if ($order->bukti->isNotEmpty())
    <a class="underline" href="{{ route('admin.order.pemeriksaan', ['order_id' => $order->id]) }}">{{ $order->bukti->contains(fn ($b) => $b->tahap_order === 'selesai' && $b->status->value === 'disetujui') ? 'Order selesai' : ($order->bukti->contains('tahap_order', 'selesai') ? 'Selesai dilaporkan · Lihat pemeriksaan' : 'Sedang menjalankan order') }}</a>
@elseif ($order->kegiatan_id) Keberangkatan tercatat (arsip)
@elseif ($order->dibatalkan_pada) Dibatalkan
@else Dijadwalkan
<form method="post" action="{{ route('admin.order.batal', $order) }}" data-konfirmasi="Batalkan order ini?">@csrf<button class="btn btn-outline">Batalkan</button></form>
@endif
</td></tr>
@empty <tr><td colspan="5">Belum ada order yang dijadwalkan.</td></tr> @endforelse
</tbody></table></div>{{ $daftar->links() }}
@endsection
