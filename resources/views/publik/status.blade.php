@extends('layouts.publik')
@section('judul', 'Cek Status Lamaran')

@section('content')
    <div class="mx-auto max-w-xl px-4 py-12">
        <h1 class="text-2xl font-bold">Cek Status Lamaran</h1>
        <p class="mb-6 text-gray-600">Sudah menjadi karyawan? Masuk dengan NIP dan password untuk melihat riwayat di <a href="{{ route('pelamar.riwayat') }}" class="font-semibold text-brand-dark">Lamaran Saya</a>. Formulir di bawah tersedia untuk lamaran lama yang belum terhubung ke akun atau data karyawan.</p>

        <form method="POST" action="{{ route('status.cek') }}" class="card space-y-4 p-6">
            @csrf
            <x-field name="kode" label="Kode Lamaran" placeholder="LMR-XXXXXXXX" :value="request('kode')" required />
            <x-field name="no_hp" label="Nomor HP" placeholder="081234567890" inputmode="tel" required />
            <button class="btn btn-dark w-full">Cek Status</button>
        </form>

        @if ($lamaran)
            @php
                $status = $lamaran->status;
                $seleksiGagal = in_array($status, [
                    \App\Enums\StatusLamaran::Ditolak,
                    \App\Enums\StatusLamaran::DitolakBerkas,
                ], true) && ! $lamaran->lolos_berkas_pada;
                $interviewGagal = $status === \App\Enums\StatusLamaran::TidakLolosInterview;
                $penerimaanGagal = $status === \App\Enums\StatusLamaran::TidakLolosPemberkasan
                    || ($status === \App\Enums\StatusLamaran::Ditolak && $lamaran->dinilai_pada);
                $seleksiSelesai = $lamaran->lolos_berkas_pada || $seleksiGagal || $interviewGagal
                    || $status === \App\Enums\StatusLamaran::LolosInterview
                    || in_array($status, [
                        \App\Enums\StatusLamaran::LolosPemberkasan,
                        \App\Enums\StatusLamaran::TidakLolosPemberkasan,
                        \App\Enums\StatusLamaran::Diterima,
                    ], true);
                $interviewSelesai = $lamaran->dinilai_pada || $interviewGagal
                    || in_array($status, [
                        \App\Enums\StatusLamaran::LolosInterview,
                        \App\Enums\StatusLamaran::LolosPemberkasan,
                        \App\Enums\StatusLamaran::TidakLolosPemberkasan,
                        \App\Enums\StatusLamaran::Diterima,
                    ], true);
                $penerimaanSelesai = $status === \App\Enums\StatusLamaran::Diterima
                    || $status === \App\Enums\StatusLamaran::Ditutup
                    || $penerimaanGagal;
                $tahapInterview = match ($status) {
                    \App\Enums\StatusLamaran::LolosInterview => 'Lolos Interview',
                    \App\Enums\StatusLamaran::TidakLolosInterview => 'Tidak Lolos Interview',
                    default => 'Interview',
                };
                $tahapPenerimaan = match (true) {
                    $penerimaanGagal => 'Tidak Lolos',
                    $status === \App\Enums\StatusLamaran::Diterima => 'Diterima',
                    in_array($status, [\App\Enums\StatusLamaran::LolosInterview, \App\Enums\StatusLamaran::LolosPemberkasan], true) => 'Menunggu Penerimaan',
                    default => 'Penerimaan',
                };
                $akunKaryawanDibuat = (bool) $lamaran->aktivasi_pada;
                $tahap = [
                    ['Diajukan', true, false],
                    ['Seleksi Berkas', $seleksiSelesai, $seleksiGagal],
                    [$tahapInterview, $interviewSelesai, $interviewGagal],
                    [$tahapPenerimaan, $penerimaanSelesai, $penerimaanGagal],
                    [$akunKaryawanDibuat ? 'Karyawan Dibuat' : 'Buat Akun Karyawan', $akunKaryawanDibuat, false],
                ];
            @endphp
            <div class="card mt-6 border-l-4 p-6 {{ $lamaran->warnaPublik() === 'green' ? 'border-l-green-600' : ($lamaran->warnaPublik() === 'red' ? 'border-l-red-600' : 'border-l-amber-400') }}">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-gray-500">{{ $lamaran->kode }}</p>
                        <h2 class="text-lg font-bold">{{ $lamaran->nama }}</h2>
                        <p class="text-sm text-gray-600">{{ $lamaran->lowongan->namaKontekstual() }}</p>
                    </div>
                    <x-badge :warna="$lamaran->warnaPublik()">{{ $lamaran->statusPublik() }}</x-badge>
                </div>

                <ol class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    @foreach ($tahap as $i => [$nama, $selesai, $gagal])
                        <li class="flex flex-col items-center text-center text-xs">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full font-bold
                                {{ $gagal ? 'bg-red-600 text-white' : ($selesai ? 'bg-green-600 text-white' : 'bg-gray-200 text-gray-500') }}">
                                {{ $i + 1 }}
                            </span>
                            <span class="mt-1 font-medium">{{ $nama }}</span>
                        </li>
                    @endforeach
                </ol>

                <p class="mt-6 text-xs text-gray-500">Dikirim pada {{ $lamaran->created_at->translatedFormat('d F Y, H:i') }}</p>
                @if ($lamaran->status->value === 'diterima' && $lamaran->mulai_kerja)
                    <p class="mt-3"><a class="underline" href="{{ route('pelamar.riwayat') }}">Buka Lamaran Saya</a> untuk melihat informasi mulai kerja.</p>
                @elseif ($lamaran->status->value === 'diterima')
                    <p class="mt-3 rounded-md bg-green-50 p-3 text-sm text-green-800">Selamat, Anda diterima. Informasi jadwal kerja dan pembuatan akun karyawan tersedia melalui akun pelamar.</p>
                @endif
            </div>
        @endif
    </div>
@endsection
