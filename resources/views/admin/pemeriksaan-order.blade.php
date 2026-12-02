@extends('layouts.panel')
@section('judul', 'Pemeriksaan Order')
@section('content')
<nav aria-label="Daftar pemeriksaan" class="mb-4 flex gap-4">
    <a class="btn btn-outline" href="{{ route('admin.order.pemeriksaan') }}">Antrean pemeriksaan</a>
    <a class="btn btn-outline" href="{{ route('admin.order.pemeriksaan', ['semua' => 1]) }}">Semua pemeriksaan</a>
</nav>
@if ($errors->any()) <p role="alert" class="card mb-4 p-4">{{ $errors->first() }}</p> @endif
<div class="table-wrap">
    <table class="table-base">
        <thead><tr>
            <th>ID order</th><th>Nama driver</th><th>Tujuan</th><th>Jadwal berangkat</th>
            <th>Pemberi instruksi</th><th>Instruksi PT</th><th>Bukti berangkat</th><th>Bukti selesai</th>
        </tr></thead>
        <tbody>
            @forelse ($daftar as $order)
                @php $bukti = $order->bukti->keyBy('tahap_order'); $awal = $bukti->get('berangkat'); @endphp
                <tr>
                    <td>{{ $order->kodeOrder() }}</td><td>{{ $order->karyawan->nama }}</td><td>{{ $order->tujuan }}</td>
                    <td>{{ $order->berangkat }}</td><td>{{ $order->pemberi_instruksi }}</td><td>{{ $order->instruksi }}</td>
                    @foreach (['berangkat', 'selesai'] as $tahap)
                        @php $b = $bukti->get($tahap); $id = "bukti-{$order->id}-{$tahap}"; @endphp
                        <td class="bukti-order-cell">
                            @if ($b)
                                <div class="tindakan-bukti">
                                    <a href="#{{ $id }}" data-buka-bukti class="btn btn-outline btn-sm" aria-haspopup="dialog">Tinjau {{ $tahap }}</a>
                                    <span class="status-bukti" data-status="{{ $b->status->value }}">{{ $b->status->label() }}</span>
                                </div>
                                <dialog id="{{ $id }}" data-dialog-bukti aria-labelledby="judul-{{ $id }}" class="w-full space-y-3 p-5 text-left text-sm text-ink">
                                    <div class="flex items-start justify-between gap-3">
                                        <h2 id="judul-{{ $id }}" class="text-lg font-bold">Bukti {{ $tahap }} · {{ $order->kodeOrder() }} · {{ $order->karyawan->nama }}</h2>
                                        <form method="dialog"><button class="btn btn-outline btn-sm">Tutup</button></form>
                                    </div>
                                    @include('admin.bukti-order')
                                </dialog>
                            @else
                                Belum dikirim.
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="8">Belum ada bukti order untuk diperiksa.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $daftar->withQueryString()->links() }}
@endsection
