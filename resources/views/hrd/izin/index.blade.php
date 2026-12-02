@extends('layouts.panel')
@section('judul', 'Pengajuan Izin')

@section('content')
<h2 class="mb-3 text-lg font-bold">Menunggu keputusan ({{ $menunggu->count() }})</h2>
<div class="table-wrap">
    <table class="table-base">
        <thead><tr><th>NIP</th><th>Nama</th><th>Tanggal pengajuan</th><th>Tanggal izin</th><th>Alasan</th><th>Driver pengganti</th><th>Alasan penolakan</th></tr></thead>
        <tbody>
        @forelse ($menunggu as $g)
            <tr id="izin-{{ $g->id }}">
                <td>{{ $g->karyawan->nip }}</td><td>{{ $g->karyawan->nama }}</td>
                <td>{{ $g->waktuWib()->format('d/m/Y H:i') }}</td>
                <td>{{ $g->tanggal->format('d/m/Y') }}<br>{{ $g->kategori_izin->label() }}</td>
                <td class="whitespace-pre-line">{{ $g->alasan }}
                    @if ($g->lampiran)<a class="btn btn-outline btn-sm" href="{{ route('admin.kegiatan.lampiran', $g) }}" target="_blank" rel="noopener">Lihat SKD</a>@endif
                </td>
                <td>@include('hrd.izin.dialog', ['aksi' => 'setujui'])</td>
                <td>@include('hrd.izin.dialog', ['aksi' => 'tolak'])</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center">Tidak ada pengajuan yang menunggu.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<h2 class="mb-3 mt-8 text-lg font-bold">Riwayat keputusan</h2>
<div class="table-wrap">
    <table class="table-base">
        <thead><tr><th>Driver</th><th>Tanggal izin</th><th>Keputusan</th><th>Pengganti</th><th>Tindakan</th></tr></thead>
        <tbody>
        @forelse ($diputuskan as $g)
            <tr>
                <td>{{ $g->karyawan->nama }}</td><td>{{ $g->tanggal->format('d/m/Y') }}</td>
                <td>
                    <x-badge :warna="$g->status->warna()">{{ $g->status->label() }}</x-badge>
                    <p class="text-xs text-gray-500">{{ $g->pemutus?->name }} · {{ $g->diputuskan_pada?->copy()->timezone(config('absensi.timezone'))->format('d/m/Y H:i') }}</p>
                    @if ($g->alasan_penolakan)<p>{{ $g->alasan_penolakan }}</p>@endif
                </td>
                <td>{{ $g->pengganti?->nama ?? '—' }}</td>
                <td>
                    @if ($g->kategori_izin->value === 'lainnya' && $g->status === \App\Enums\StatusKegiatan::Disetujui)
                        @include('hrd.izin.dialog', ['aksi' => 'pengganti'])
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center">Belum ada keputusan.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $diputuskan->links() }}
@endsection
