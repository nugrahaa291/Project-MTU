<div class="table-wrap">
    <table class="table-base">
        <thead>
            <tr>
                <th>Pelamar</th><th>Lowongan</th><th>Status</th>
                <th>{{ $tahap === 'interview' ? 'Jadwal interview' : 'Diperbarui' }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lamaran as $item)
                <tr class="relative focus-within:bg-gray-50">
                    <td>
                        <a class="font-semibold text-brand-dark after:absolute after:inset-0"
                           href="{{ route($rute.'.lamaran.show', [$item, 'tab' => $tahap, 'page' => $lamaran->currentPage()]) }}">
                            {{ $item->nama }}
                        </a>
                        <p class="font-mono text-xs text-gray-500">{{ $item->kode }}</p>
                    </td>
                    <td>{{ $item->lowongan->judul }}</td>
                    <td><x-badge :warna="$item->warnaPublik()">{{ $item->statusPublik() }}</x-badge></td>
                    <td>{{ $tahap === 'interview' ? ($item->jadwal_interview?->translatedFormat('d M Y, H:i') ?? 'Belum dijadwalkan') : $item->updated_at->translatedFormat('d M Y, H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-8 text-center text-gray-500">{{ $tahap === 'interview' ? 'Tidak ada pelamar yang menunggu interview.' : 'Belum ada riwayat lamaran.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $lamaran->links() }}</div>
