@php $rute = request()->routeIs('admin.*') ? 'admin' : 'hrd'; @endphp
    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($lamaran as $item)
            @php
                $statusCardBorder = match ($item->warnaPublik()) {
                    'green' => 'border-l-green-600',
                    'red' => 'border-l-red-600',
                    default => 'border-l-amber-400',
                };
            @endphp
            <article class="card min-w-0 border-l-4 p-5 {{ $statusCardBorder }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="break-words text-lg font-bold">{{ $item->nama }}</h2>
                        <p class="font-mono text-xs text-gray-500">{{ $item->kode }}</p>
                    </div>
                    <x-badge :warna="$item->warnaPublik()">{{ $item->statusPublik() }}</x-badge>
                </div>
                <p class="mt-3 font-medium">{{ $item->lowongan->judul }}</p>

                @if ($tahap !== 'riwayat')
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-gray-500">Jadwal interview</dt>
                            <dd class="font-medium">{{ $item->jadwal_interview ? $item->jadwal_interview->translatedFormat('l, d F Y, H.i').' WIB' : 'Belum dijadwalkan' }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Waktu ACC Admin</dt>
                            <dd class="font-medium">{{ $item->undangan_interview_pada ? $item->undangan_interview_pada->translatedFormat('d F Y, H.i').' WIB' : 'Belum tercatat' }}</dd>
                        </div>
                    </dl>
                @endif

                @if ($tahap === 'interview' && $item->status === \App\Enums\StatusLamaran::Seleksi)
                    @include('hrd.lamaran.interview-keputusan', ['lamaran' => $item, 'rute' => $rute])
                @elseif ($tahap === 'riwayat')
                    <p class="mt-4 border-t border-line pt-4 text-sm">
                        Riwayat diperbarui {{ $item->updated_at->translatedFormat('d F Y, H:i') }}
                    </p>
                @elseif (in_array($item->status, [\App\Enums\StatusLamaran::LolosInterview, \App\Enums\StatusLamaran::LolosPemberkasan], true))
                    <p class="mt-4 border-t border-line pt-4 text-sm text-green-700">Memenuhi syarat interview. Lanjutkan proses penerimaan melalui detail lamaran.</p>
                @endif

                <a class="btn btn-dark btn-sm mt-4" href="{{ route($rute.'.lamaran.show', $item) }}#interview">Lihat detail lamaran</a>
            </article>
        @empty
            <p class="card p-5 text-gray-500">
                @if ($tahap === 'riwayat')
                    Belum ada riwayat lamaran.
                @elseif ($tahap === 'interview')
                    Tidak ada pelamar yang menunggu interview.
                @else
                    Tidak ada lamaran pada tahap ini.
                @endif
            </p>
        @endforelse
    </div>

    <div class="mt-4">{{ $lamaran->links() }}</div>
