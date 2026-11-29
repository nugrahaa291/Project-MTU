<?php

namespace App\Services;

use App\Enums\StatusLamaran;
use App\Exceptions\RekrutmenException;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Models\Pelamar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RekrutmenService
{
    public function __construct(private KaryawanService $karyawanService) {}

    public function periksa(Lamaran $lamaran, array $verifikasi, ?string $alasan, int $petugas, bool $lanjut): void
    {
        DB::transaction(function () use ($lamaran, $verifikasi, $alasan, $petugas, $lanjut) {
            $lamaran = $this->kunci($lamaran);
            if ($lamaran->lolos_berkas_pada || ! $lamaran->status->bisaPindahKe(StatusLamaran::Ditolak)) {
                throw new RekrutmenException('Pemeriksaan berkas untuk lamaran ini sudah selesai.');
            }

            foreach ($verifikasi as $kolom => $nilai) {
                if ($nilai === 'valid' && (blank($lamaran->{$kolom}) || ! Storage::disk('local')->exists($lamaran->{$kolom}))) {
                    throw new RekrutmenException('Berkas '.Lamaran::DOKUMEN[$kolom].' belum tersedia untuk diverifikasi.');
                }
            }

            if ($lanjut) {
                foreach ($lamaran->lowongan->daftarDokumen() as $dokumen) {
                    $pilihan = isset($dokumen['pilihan']) ? array_keys($dokumen['pilihan']) : [$dokumen['kunci']];
                    if ($dokumen['wajib'] && ! in_array('valid', array_intersect_key($verifikasi, array_flip($pilihan)), true)) {
                        throw new RekrutmenException('Periksa berkas wajib sebelum lanjut ke interview: '.$dokumen['label'].'.');
                    }
                }
                $lamaran->status = StatusLamaran::Seleksi;
                $lamaran->lolos_berkas_pada = now();
            }

            $lamaran->update(['verifikasi_berkas' => $verifikasi, 'alasan_seleksi' => $alasan, 'diperiksa_oleh' => $petugas]);
        });
    }

    public function catatInterview(Lamaran $lamaran, array $data, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $data, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if ($lamaran->status !== StatusLamaran::Seleksi || ! $lamaran->lolos_berkas_pada || $lamaran->dinilai_pada || $lamaran->kehadiran !== 'hadir') {
                throw new RekrutmenException('Hasil interview hanya bisa dicatat untuk pelamar yang sudah lolos berkas dan menunggu interview.');
            }
            $lamaran->update([...$data, 'dinilai_oleh' => $petugas, 'dinilai_pada' => now()]);
        });
    }

    public function tolak(Lamaran $lamaran, string $catatan, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $catatan, $petugas) {
            $lamaran = $this->kunci($lamaran);
            $this->pindah($lamaran, StatusLamaran::Ditolak);
            if ($lamaran->lolos_berkas_pada && ! $lamaran->dinilai_pada && $lamaran->kehadiran !== 'absen') {
                throw new RekrutmenException('Isi hasil interview sebelum mengambil keputusan akhir.');
            }
            $lamaran->update([
                'status' => StatusLamaran::Ditolak,
                'catatan' => $catatan,
                'diputuskan_oleh' => $petugas,
                'diputuskan_pada' => now(),
            ]);
        });
    }

    public function terima(Lamaran $lamaran, array $data, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $data, $petugas) {
            $lamaran = $this->kunci($lamaran);
            $this->pindah($lamaran, StatusLamaran::Diterima);
            if (! $lamaran->lolos_berkas_pada || ! $lamaran->dinilai_pada || $lamaran->rekomendasi_interview !== 'lanjut') {
                throw new RekrutmenException('Penerimaan memerlukan verifikasi berkas dan hasil interview dengan rekomendasi lanjut.');
            }

            $lowongan = Lowongan::whereKey($lamaran->lowongan_id)->lockForUpdate()->firstOrFail();
            if ($lowongan->jumlahDiterima() >= $lowongan->kuota) {
                throw new RekrutmenException('Kuota lowongan "'.$lowongan->judul.'" sudah penuh ('.$lowongan->kuota.' orang).');
            }

            $lamaran->update([...$data, 'status' => StatusLamaran::Diterima, 'diputuskan_oleh' => $petugas, 'diputuskan_pada' => now()]);
        });
    }

    public function aktivasi(Lamaran $lamaran, Pelamar $pemilik, ?string $password): void
    {
        DB::transaction(function () use ($lamaran, $pemilik, $password) {
            KelayakanLamaran::kunciNik($lamaran->nik);
            $pelamar = Pelamar::lockForUpdate()->findOrFail($pemilik->id);
            $lamaran = $this->kunci($lamaran);
            abort_unless($lamaran->pelamar_id === $pelamar->id, 404);
            if ($lamaran->status !== StatusLamaran::Diterima || ! $lamaran->mulai_kerja) {
                throw new RekrutmenException('Lamaran belum tersedia untuk aktivasi.');
            }
            if ($lamaran->aktivasi_pada) {
                if (! $pelamar->karyawanAktif()) {
                    throw new RekrutmenException('Lamaran ini sudah pernah diaktifkan. Lihat riwayat Anda di Lamaran Saya.');
                }

                return;
            }
            if ($pelamar->karyawanAktif()) {
                throw new RekrutmenException(KelayakanLamaran::PESAN_AKTIF);
            }
            if ($pelamar->user_id) {
                $pegawai = $pelamar->user->karyawan()->lockForUpdate()->first();
                if (! $pelamar->sidikPasswordKaryawan() || $pegawai?->nik !== $lamaran->nik) {
                    throw new RekrutmenException('Profil karyawan tidak sesuai. Hubungi Admin.');
                }
                $pegawai->update([
                    // Pertahankan tautan tunggal ke riwayat sebelum ada akun pelamar.
                    'lamaran_id' => $pegawai->lamaran && $pegawai->lamaran->pelamar_id === null
                        ? $pegawai->lamaran_id : $lamaran->id,
                    'jabatan_id' => $lamaran->lowongan->jabatan_id,
                    'tanggal_masuk' => $lamaran->mulai_kerja->toDateString(),
                    'tanggal_keluar' => null,
                    'proyek' => null,
                    'aktif' => true,
                ]);
                $lamaran->update(['aktivasi_pada' => now()]);
                KelayakanLamaran::tutupLamaranLain($pegawai->refresh());
            } else {
                if (User::where('email', $pelamar->email)->exists() || Karyawan::where('nik', $lamaran->nik)->exists()) {
                    throw new RekrutmenException('Hubungkan akun karyawan yang sudah ada atau hubungi Admin.');
                }
                if (! $pelamar->password && ! $password) {
                    throw new RekrutmenException('Buat password karyawan untuk melanjutkan.');
                }
                [$pegawai] = $this->karyawanService->buatDariLamaran($lamaran, $pelamar->email, $lamaran->mulai_kerja->toDateString());
                $pegawai->user->forceFill(['password' => $pelamar->password ?? $password, 'must_change_password' => false])->save();
                $pelamar->forceFill(['user_id' => $pegawai->user_id, 'password' => null])->save();
                $lamaran->update(['aktivasi_pada' => now()]);
            }
        }, 3);
    }

    private function kunci(Lamaran $lamaran): Lamaran
    {
        return Lamaran::whereKey($lamaran->id)->lockForUpdate()->firstOrFail();
    }

    private function pindah(Lamaran $lamaran, StatusLamaran $tujuan): void
    {
        if (! $lamaran->status->bisaPindahKe($tujuan)) {
            throw new RekrutmenException(
                'Lamaran berstatus "'.$lamaran->status->label().'" tidak bisa dipindah ke "'.$tujuan->label().'".'
            );
        }
    }
}
