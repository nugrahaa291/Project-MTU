@extends('layouts.panel')
@section('judul', 'Karyawan')

@section('content')
    @php $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd'; @endphp
    <p class="mb-4 text-sm text-gray-600">Karyawan baru muncul di sini setelah pelamar yang diterima mengaktifkan akun karyawan.</p>
    <form method="GET" data-ajax-filter data-ajax-target="#ajax-results" class="card mb-5 grid gap-4 p-4 sm:grid-cols-2">
        <label class="label">Cari karyawan
            <input name="q" value="{{ request('q') }}" placeholder="Nama atau NIP" class="input mt-1">
        </label>
        <label class="label">Status karyawan
            <select name="aktif" class="input mt-1">
                <option value="">Semua status</option>
                <option value="1" @selected(request('aktif') === '1')>Aktif</option>
                <option value="0" @selected(request('aktif') === '0')>Nonaktif</option>
            </select>
        </label>
    </form>

    <div id="ajax-results">
    <div class="table-wrap">
        <table class="table-base">
            <thead><tr><th>NIP</th><th>Nama</th><th>Unit</th><th>Tgl Masuk</th><th>Status</th><th class="text-right">Tindakan</th></tr></thead>
            <tbody>
                @forelse ($karyawan as $k)
                    <tr>
                        <td class="font-mono text-xs">{{ $k->nip }}</td>
                        <td><p class="font-medium">{{ $k->nama }}</p><p class="text-xs text-gray-500">{{ $k->user->email }}</p></td>
                        <td>{{ $k->jabatan->nama }}</td>
                        <td class="whitespace-nowrap text-gray-600">{{ $k->tanggal_masuk->format('d/m/Y') }}</td>
                        <td><x-badge :warna="$k->aktif ? 'green' : 'slate'">{{ $k->aktif ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                        <td class="text-right"><a href="{{ route($rute.'.karyawan.show', $k) }}" class="btn btn-outline btn-sm">Detail</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-gray-500">Belum ada karyawan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $karyawan->links() }}</div>
    </div>
@endsection
