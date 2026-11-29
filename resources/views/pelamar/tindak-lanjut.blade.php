@if ($lamaran->status === \App\Enums\StatusLamaran::Ditutup)
    <p class="mt-3 text-sm">Proses lamaran berakhir karena data pelamar sudah tercatat sebagai karyawan aktif saat itu.</p>
@endif
@if ($lamaran->status === \App\Enums\StatusLamaran::Seleksi && $lamaran->jadwal_interview && ! $lamaran->dinilai_pada)
    <section class="mt-4 space-y-2 text-sm">
        <h3 class="font-bold">Undangan Interview Tatap Muka</h3>
        <p>Jadwal: {{ $lamaran->jadwal_interview->translatedFormat('l, d F Y, H.i') }} WIB</p>
        <p>Lokasi: {{ $lamaran->lokasi_interview }}</p>
        <p>Bawa dokumen yang Anda unggah saat melamar.</p>
        <p>Narahubung: {{ $lamaran->kontak_interview }}</p>
        @if ($lamaran->konfirmasi_pada)
            <p>Anda telah mengonfirmasi kehadiran.</p>
        @elseif ($lamaran->jadwal_interview->isFuture() && ! $lamaran->kehadiran)
            <form method="post" action="{{ route('pelamar.konfirmasi', $lamaran) }}">@csrf<button class="btn btn-primary">Konfirmasi Kehadiran</button></form>
        @endif
    </section>
@endif
@if ($lamaran->status === \App\Enums\StatusLamaran::Diterima && $lamaran->mulai_kerja)
    <section class="mt-4 space-y-2 text-sm">
        <h3 class="font-bold">Selamat, Anda lolos seleksi sebagai {{ $lamaran->lowongan->judul }}.</h3>
        <p>Mulai kerja: {{ $lamaran->mulai_kerja->translatedFormat('l, d F Y, H.i') }} WIB</p>
        <p>Lokasi kerja: {{ $lamaran->lokasi_kerja }}</p>
        @if ($lamaran->lokasi_seragam)
            <p>Pengambilan seragam: Batas pengambilan sampai {{ $lamaran->mulai_kerja->copy()->subDay()->translatedFormat('d F Y') }} pukul 15.00 WIB di {{ $lamaran->lokasi_seragam }}.</p>
        @endif
        <p>Narahubung: {{ $lamaran->kontak_kerja }}</p>
        @if ($lamaran->aktivasi_pada)
            <p>NIP: <strong>{{ $pelamar->user?->karyawan?->nip }}</strong></p>
        @else
            <form class="space-y-2" method="post" action="{{ route('pelamar.aktivasi', $lamaran) }}">
                @csrf
                @if (! $pelamar->user_id && ! $pelamar->password)
                    <x-field name="password" type="password" autocomplete="new-password" label="Buat password karyawan" hint="Minimal 8 karakter dengan huruf dan angka." required />
                    <x-field name="password_confirmation" type="password" autocomplete="new-password" label="Ulangi password" required />
                @endif
                <label class="block"><input type="checkbox" name="bersedia" value="1" required> Saya bersedia bergabung sesuai jadwal di atas.</label>
                <button class="btn btn-primary">Aktifkan Akun Karyawan</button>
            </form>
        @endif
    </section>
@endif
