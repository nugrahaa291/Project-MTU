@extends('layouts.panel')
@section('judul', 'Pengajuan Izin')

@section('content')
    <p class="mb-4 text-sm text-gray-600">
        {{ $wajibPengganti ? 'Pilih pengganti sebelum menyetujui izin lain-lain.' : 'Pengganti dapat ditambahkan saat menyetujui izin lain-lain.' }}
    </p>

    <h2 class="mb-3 text-lg font-bold">Menunggu keputusan ({{ $menunggu->count() }})</h2>
    <div class="space-y-4">
        @forelse ($menunggu as $g)
            @php $tgl = $g->tanggal->toDateString(); $w = $g->waktuWib(); @endphp
            <div id="izin-{{ $g->id }}" class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-lg font-bold">{{ $g->karyawan->nama }}</p>
                        <p class="text-sm text-gray-500">{{ $g->karyawan->nip }} &middot; {{ $g->karyawan->jabatan->nama }}</p>
                    </div>
                    <div class="text-right text-sm text-gray-500">
                        <p>Izin tanggal <strong class="text-ink">{{ $g->tanggal->translatedFormat('d F Y') }}</strong></p>
                        <p>Diajukan {{ $w->format('d/m/Y H:i T') }}</p>
                    </div>
                </div>
                <p class="mt-3 rounded-md bg-gray-50 p-3 text-sm whitespace-pre-line">{{ $g->alasan }}</p>

                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <form method="POST" action="{{ route('admin.izin.setujui', $g) }}" class="grid min-w-0 content-end gap-2 rounded-lg border-l-2 border-brand bg-slate-50 p-4" data-konfirmasi="Setujui izin {{ $g->karyawan->nama }} dengan pengganti yang dipilih?">
                        @csrf
                        @if ($g->kategori_izin->value === 'lainnya')
                        <label class="label" for="pengganti-{{ $g->id }}">Karyawan pengganti ({{ $wajibPengganti ? 'wajib' : 'opsional' }})</label>
                        <select id="pengganti-{{ $g->id }}" name="pengganti_id" class="input" @required($wajibPengganti)>
                            <option value="">Pilih pengganti...</option>
                            @foreach ($kandidat as $k)
                                @continue($k->id === $g->karyawan_id)
                                @php $izin = in_array($k->id, $sedangIzin[$tgl] ?? [], true); @endphp
                                <option value="{{ $k->id }}" @disabled($izin)>{{ $k->nama }} ({{ $k->nip }}){{ $izin ? ' - sedang izin' : '' }}</option>
                            @endforeach
                        </select>
                        @endif
                        <button class="btn btn-primary w-full">Setujui</button>
                    </form>

                    <form method="POST" action="{{ route('admin.izin.tolak', $g) }}" class="grid min-w-0 content-end gap-2 rounded-lg border border-line p-4" data-konfirmasi="Tolak pengajuan izin {{ $g->karyawan->nama }}?">
                        @csrf
                        <label class="label" for="alasan-{{ $g->id }}">Alasan penolakan (wajib bila ditolak)</label>
                        <input id="alasan-{{ $g->id }}" name="alasan_penolakan" class="input" placeholder="Contoh: belum ada karyawan pengganti" maxlength="500">
                        <button class="btn btn-outline w-full border-red-200 text-red-800">Tolak</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-gray-500">Tidak ada pengajuan yang menunggu.</div>
        @endforelse
    </div>

    <h2 class="mt-8 mb-3 text-lg font-bold">Riwayat keputusan</h2>
    <div class="table-wrap">
        <table class="table-base">
            <thead><tr><th>Karyawan</th><th>Tanggal izin</th><th>Keputusan</th><th>Keterangan</th><th>Oleh</th></tr></thead>
            <tbody>
                @forelse ($diputuskan as $g)
                    <tr>
                        <td class="font-medium">{{ $g->karyawan->nama }}</td>
                        <td class="whitespace-nowrap">{{ $g->tanggal->format('d/m/Y') }}</td>
                        <td><x-badge :warna="$g->status->warna()">{{ $g->status->label() }}</x-badge></td>
                        <td class="text-sm">
                            @if ($g->pengganti) Pengganti: <strong>{{ $g->pengganti->nama }}</strong> @endif
                            @if ($g->kategori_izin->value === 'lainnya' && $g->status === \App\Enums\StatusKegiatan::Disetujui)
                                <form method="post" action="{{ route('admin.izin.pengganti', $g) }}" class="flex gap-2">
                                    @csrf
                                    <select class="input" name="pengganti_id" aria-label="Pilih pengganti" required>
                                        <option value="">Pilih pengganti</option>
                                        @foreach ($kandidat as $k)
                                            @if ($k->id !== $g->karyawan_id)<option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->nip }})</option>@endif
                                        @endforeach
                                    </select>
                                    <button class="btn btn-outline">{{ $g->pengganti_id ? 'Ganti petugas' : 'Tugaskan' }}</button>
                                </form>
                            @endif
                            @if ($g->alasan_penolakan) {{ $g->alasan_penolakan }} @endif
                        </td>
                        <td class="text-xs text-gray-500">{{ $g->pemutus?->name }}<br>{{ $g->diputuskan_pada?->copy()->timezone(config('absensi.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">Belum ada keputusan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $diputuskan->links() }}
@endsection
