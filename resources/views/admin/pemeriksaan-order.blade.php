@extends('layouts.panel')
@section('judul', 'Pemeriksaan Order')
@section('content')
<nav aria-label="Daftar pemeriksaan" class="mb-4 flex gap-4">
    <a class="btn btn-outline" href="{{ route('admin.order.pemeriksaan') }}">Antrean pemeriksaan</a>
    <a class="btn btn-outline" href="{{ route('admin.order.pemeriksaan', ['semua' => 1]) }}">Semua pemeriksaan</a>
</nav>
@if ($errors->any()) <p role="alert" class="card mb-4 p-4">{{ $errors->first() }}</p> @endif
@forelse ($daftar as $order)
    @php $bukti = $order->bukti->keyBy('tahap_order'); $awal = $bukti->get('berangkat'); @endphp
    <article class="card mb-5 p-5">
        <h2 class="text-lg font-bold">#{{ $order->id }} · {{ $order->karyawan->nama }} · {{ $order->tujuan }}</h2>
        <p>{{ $order->berangkat }} · {{ $order->pemberi_instruksi }} · {{ $order->instruksi }}</p>
        <div class="mt-4 grid gap-5 md:grid-cols-2">
        @foreach (['berangkat', 'selesai'] as $tahap)
            @php $b = $bukti->get($tahap); @endphp
            <section id="bukti-{{ $order->id }}-{{ $tahap }}">
            <h3 class="font-bold">Bukti {{ $tahap }}</h3>
            @if (! $b)
                <p>Belum dikirim.</p>
            @else
                <p>{{ $b->status->label() }} · {{ $b->waktuWib()->format('d/m/Y H:i:s T') }}</p>
                <p>{{ $b->nama_lokasi }} {{ $b->lat_aktual }}, {{ $b->lng_aktual }} @if ($b->akurasi_meter !== null) (±{{ $b->akurasi_meter }} m) @endif</p>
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
                        <label class="block">Catatan pemeriksaan<textarea name="alasan" maxlength="1000" class="input" placeholder="Wajib untuk klarifikasi, penolakan, atau perubahan penolakan"></textarea></label>
                        @if ($terhalang)
                            <a class="btn btn-outline" href="#bukti-{{ $order->id }}-berangkat">Tinjau Bukti Berangkat</a>
                        @else
                            <button class="btn btn-primary" name="aksi" value="setujui">{{ $gabungan ? 'Setujui Berangkat & Selesai' : 'Setujui '.ucfirst($tahap) }}</button>
                        @endif
                        <button class="btn btn-outline" name="aksi" value="klarifikasi">Minta klarifikasi</button>
                        <button class="btn btn-outline" name="aksi" value="tolak">Tolak bukti</button>
                    </form>
                @endif
            @endif
            </section>
        @endforeach
        </div>
    </article>
@empty
    <p class="card p-5">Belum ada bukti order untuk diperiksa.</p>
@endforelse
{{ $daftar->withQueryString()->links() }}
@endsection
