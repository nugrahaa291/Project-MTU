<p>{{ $b->status->label() }} · {{ $b->waktuWib()->format('d/m/Y H:i:s T') }}</p>
<p>Lokasi: {{ $b->nama_lokasi }} {{ $b->lat_aktual }}, {{ $b->lng_aktual }} @if ($b->akurasi_meter !== null) · Radius akurasi GPS ±{{ $b->akurasi_meter }} m @endif</p>
@if ($b->jarak_kantor_meter !== null)
    <p>Jarak dari kantor: {{ number_format($b->jarak_kantor_meter, 0, ',', '.') }} m</p>
@endif
@if ($b->status->value === 'disetujui')
    <p class="font-semibold text-green-700">Telah disetujui Admin {{ $b->pemutus?->name }} · {{ $b->diputuskan_pada?->timezone(config('absensi.timezone'))->format('d/m/Y H:i T') }}</p>
@endif
<a href="{{ route('admin.kegiatan.foto', $b) }}" target="_blank" rel="noopener">
    <img loading="lazy" class="my-2 max-h-52 rounded" src="{{ route('admin.kegiatan.foto', $b) }}" alt="Foto bukti {{ $tahap }}">
</a>
@foreach ($b->catatanBukti as $c)
    <p class="mb-1 text-sm">{{ $c->created_at->timezone(config('absensi.timezone'))->format('d/m H:i') }} · {{ $c->petugas->name }} · {{ ucfirst($c->aksi) }} {{ $c->pesan }}
    @if ($c->lampiran)<a class="underline" href="{{ route('admin.order.lampiran', $c) }}">Buka lampiran</a>@endif</p>
@endforeach
@if ($b->status->value !== 'disetujui')
    @php
        $gabungan = $tahap === 'selesai' && $awal?->status->value === 'menunggu';
        $terhalang = $tahap === 'selesai' && !in_array($awal?->status->value, ['disetujui', 'menunggu']);
    @endphp
    <form method="post" class="mt-3 space-y-2" action="{{ route('admin.order.putuskan', $order) }}">
        @csrf
        <input type="hidden" name="revisi" value="{{ $order->revisi }}">
        <input type="hidden" name="tahap" value="{{ $tahap }}">
        <input type="hidden" name="gabungan" value="{{ (int) $gabungan }}">
        <label class="label">Catatan pemeriksaan
            <textarea name="alasan" maxlength="1000" class="input mt-1" aria-describedby="petunjuk-{{ $b->id }}"></textarea>
        </label>
        <p id="petunjuk-{{ $b->id }}" class="text-xs text-gray-600">Wajib untuk klarifikasi, penolakan, atau perubahan penolakan.</p>
        <div class="flex flex-wrap gap-2 pt-2">
        @if ($terhalang)
            <a class="btn btn-outline" data-buka-bukti href="#bukti-{{ $order->id }}-berangkat">Tinjau Bukti Berangkat</a>
        @else
            <button class="btn btn-primary" name="aksi" value="setujui">{{ $gabungan ? 'Setujui Berangkat & Selesai' : 'Setujui '.ucfirst($tahap) }}</button>
        @endif
        <button class="btn btn-outline" name="aksi" value="klarifikasi">Minta klarifikasi</button>
        <button class="btn btn-outline" name="aksi" value="tolak">Tolak bukti</button>
        </div>
    </form>
@endif
