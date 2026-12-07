<div class="table-wrap">
<table class="table-base">
    <thead><tr><th>Driver</th><th>Status</th><th>Berangkat</th><th>Selesai</th><th>Keterangan / izin</th></tr></thead>
    <tbody>
    @forelse ($harian as $driver)
        @php
            $order = $orderHarian->get($driver->id, collect())->pluck('bukti')
                ->concat($driver->kegiatan->where('jenis.value','order')->whereNull('order_driver_id')->map(fn ($g) => collect([$g])));
            $izin = $driver->kegiatan->where('jenis.value', 'izin');
            $sah = $izin->first(fn ($i) => $i->status->value === 'disetujui' || ($i->kategori_izin?->value === 'libur' && $i->status->value === 'tercatat'));
            $libur = $sah?->kategori_izin?->label() ?? ($driver->jadwalLibur->isNotEmpty() ? 'Libur terjadwal' : null);
        @endphp
        <tr><td>{{ $driver->nama }}<small class="block">{{ $driver->jabatan?->nama }}</small></td>
            <td>{{ $libur ?? ($order->isNotEmpty() ? 'Order' : ($masaDepan ? '—' : 'Stand by')) }}</td>
            @foreach (['berangkat','selesai'] as $tahap)
                <td>@forelse ($order as $bukti)
                    @php($b = $bukti->first(fn ($g) => ($g->tahap_order ?? 'berangkat') === $tahap))
                    <div class="py-1">
                        @if ($id = $bukti->first()->order_driver_id)
                            <a class="font-semibold underline" href="{{ route('admin.order.pemeriksaan',['order_id'=>$id]) }}">{{ sprintf('ORD-%06d', $id) }}</a>
                        @endif
                        @if ($b)<p>{{ $b->waktuWib()->format($b->tanggal->toDateString() === $dari ? 'H:i' : 'd/m H:i') }} · {{ $b->tujuan }}</p>{{ $b->status->label() }}
                        @else — @endif
                    </div>
                @empty — @endforelse</td>
            @endforeach
            <td>@forelse ($izin->filter(fn ($i) => ! $masaDepan || $i->id === $sah?->id) as $i)
                <p>{{ $i->kategori_izin?->label() }} · {{ $i->status->label() }} · {{ $i->alasan }}</p>
            @empty {{ $libur ?? '—' }} @endforelse</td>
        </tr>
    @empty <tr><td colspan="5">Tidak ada driver sesuai filter.</td></tr> @endforelse
    </tbody>
</table>
</div>
{{ $harian->links() }}
