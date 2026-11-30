<section id="interview" class="card space-y-3 p-6">
    <h3 class="font-bold">Undangan Interview</h3>
    @if ($lamaran->jadwal_interview)
        <p>Jadwal: {{ $lamaran->jadwal_interview->translatedFormat('l, d F Y, H.i') }} WIB</p>
        <p>Alamat: {{ $lamaran->lokasi_interview }}</p>
        <p>Narahubung: {{ $lamaran->kontak_interview }}</p>
        <p class="text-xs text-gray-500">
            Waktu ACC Admin:
            {{ $lamaran->undangan_interview_pada ? $lamaran->undangan_interview_pada->translatedFormat('d F Y, H:i').' WIB' : 'Tidak tercatat untuk undangan lama' }}
        </p>
    @endif

    @if ($lamaran->status === \App\Enums\StatusLamaran::Seleksi && ! $lamaran->jadwal_interview && ! $lamaran->dinilai_pada)
        <form class="space-y-3 border-t border-line pt-3" method="post" action="{{ route($rute.'.interview.jadwal', $lamaran) }}">
            @csrf
            <x-field name="jadwal_interview" type="datetime-local" label="Jadwal interview tatap muka (WIB)" :value="$lamaran->jadwal_interview?->format('Y-m-d\TH:i')" required />
            <x-field name="lokasi_interview" label="Alamat interview" :value="$lamaran->lokasi_interview" required />
            <x-field name="kontak_interview" label="Narahubung" :value="$lamaran->kontak_interview" required />
            <button class="btn btn-dark">Kirim Undangan</button>
        </form>
    @endif

    @if ($lamaran->dinilai_pada)
        <div class="border-t border-line pt-3">
            <p class="font-semibold">{{ $lamaran->statusPublik() }}</p>
            <p class="text-xs text-gray-500">
                Dicatat oleh {{ $lamaran->penilai?->name ?? 'Petugas' }} ·
                {{ $lamaran->dinilai_pada->translatedFormat('d F Y, H:i') }}
            </p>
        </div>
    @endif

    @include('hrd.lamaran.interview-keputusan', ['lamaran' => $lamaran, 'rute' => $rute])
</section>
