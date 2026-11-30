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

    public function autosimpanPemeriksaan(
        Lamaran $lamaran,
        ?string $dokumen,
        ?bool $sesuai,
        ?string $alasan,
        bool $simpanAlasan,
        int $petugas,
    ): void {
        DB::transaction(function () use ($lamaran, $dokumen, $sesuai, $alasan, $simpanAlasan, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if (! $this->pemeriksaanBerkasTerbuka($lamaran)) {
                throw new RekrutmenException('Pemeriksaan berkas untuk lamaran ini sudah ditutup.');
            }

            $updates = ['diperiksa_oleh' => $petugas];
            if ($dokumen !== null) {
                if (! array_key_exists($dokumen, $lamaran->berkasTampil()) || $sesuai === null) {
                    throw new RekrutmenException('Berkas yang dipilih tidak dapat diperiksa.');
                }
                if ($sesuai && (blank($lamaran->{$dokumen}) || ! Storage::disk('local')->exists($lamaran->{$dokumen}))) {
                    throw new RekrutmenException('Berkas '.Lamaran::DOKUMEN[$dokumen].' belum tersedia untuk diverifikasi.');
                }

                $verifikasi = $lamaran->verifikasi_berkas ?? [];
                $verifikasi[$dokumen] = $sesuai ? 'valid' : 'belum';
                $updates['verifikasi_berkas'] = $verifikasi;
            }
            if ($simpanAlasan) {
                $updates['alasan_seleksi'] = $alasan;
            }

            $lamaran->update($updates);
        });
    }

    public function periksa(Lamaran $lamaran, array $verifikasi, string $alasan, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $verifikasi, $alasan, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if (! $this->pemeriksaanBerkasTerbuka($lamaran)) {
                throw new RekrutmenException('Pemeriksaan berkas untuk lamaran ini sudah selesai.');
            }

            $hasil = $this->normalisasiVerifikasi($lamaran, $verifikasi);
            foreach ($lamaran->lowongan->daftarDokumen() as $dokumen) {
                $pilihan = isset($dokumen['pilihan']) ? array_keys($dokumen['pilihan']) : [$dokumen['kunci']];
                if ($dokumen['wajib'] && ! in_array('valid', array_intersect_key($hasil, array_flip($pilihan)), true)) {
                    throw new RekrutmenException('Periksa berkas wajib sebelum lanjut ke interview: '.$dokumen['label'].'.');
                }
            }
            if ($lamaran->status === StatusLamaran::Diajukan && ! $lamaran->status->bisaPindahKe(StatusLamaran::Seleksi)) {
                throw new RekrutmenException('Lamaran tidak dapat dilanjutkan ke seleksi interview.');
            }

            $lamaran->update([
                'status' => StatusLamaran::Seleksi,
                'verifikasi_berkas' => $hasil,
                'alasan_seleksi' => $alasan,
                'diperiksa_oleh' => $petugas,
                'lolos_berkas_pada' => now(),
            ]);
        });
    }

    public function tolakBerkas(Lamaran $lamaran, array $verifikasi, string $catatan, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $verifikasi, $catatan, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if (! $this->pemeriksaanBerkasTerbuka($lamaran)) {
                throw new RekrutmenException('Seleksi berkas untuk lamaran ini sudah selesai.');
            }
            $this->pindah($lamaran, StatusLamaran::DitolakBerkas);
            $hasil = $this->normalisasiVerifikasi($lamaran, $verifikasi);
            $lamaran->update([
                'status' => StatusLamaran::DitolakBerkas,
                'verifikasi_berkas' => $hasil,
                'alasan_seleksi' => $catatan,
                'diperiksa_oleh' => $petugas,
                'diputuskan_oleh' => $petugas,
                'diputuskan_pada' => now(),
            ]);
        });
    }

    public function catatKehadiran(Lamaran $lamaran, string $kehadiran, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $kehadiran, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if ($lamaran->status !== StatusLamaran::Seleksi || ! $lamaran->lolos_berkas_pada
                || ! $lamaran->jadwal_interview || $lamaran->jadwal_interview->isFuture()
                || $lamaran->dinilai_pada || $lamaran->kehadiran) {
                throw new RekrutmenException('Kehadiran hanya dapat dicatat setelah jadwal interview dan satu kali.');
            }
            if (! in_array($kehadiran, ['hadir', 'absen'], true)) {
                throw new RekrutmenException('Status kehadiran interview tidak valid.');
            }

            if ($kehadiran === 'hadir') {
                $lamaran->update(['kehadiran' => $kehadiran]);

                return;
            }

            $this->pindah($lamaran, StatusLamaran::TidakLolosInterview);
            $lamaran->update([
                'kehadiran' => $kehadiran,
                'status' => StatusLamaran::TidakLolosInterview,
                'rekomendasi_interview' => 'tidak_lanjut',
                'catatan' => 'Tidak hadir pada jadwal interview.',
                'dinilai_oleh' => $petugas,
                'dinilai_pada' => now(),
                'diputuskan_oleh' => $petugas,
                'diputuskan_pada' => now(),
            ]);
        });
    }

    public function catatInterview(Lamaran $lamaran, bool $lolos, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $lolos, $petugas) {
            $lamaran = $this->kunci($lamaran);
            // Hasil lama sudah dinilai, tetapi masih menunggu keputusan akhir.
            if (! $lolos && $lamaran->status === StatusLamaran::Seleksi && $lamaran->lolos_berkas_pada
                && $lamaran->dinilai_pada && $lamaran->rekomendasi_interview === 'tidak_lanjut') {
                $this->pindah($lamaran, StatusLamaran::TidakLolosInterview);
                $lamaran->update([
                    'status' => StatusLamaran::TidakLolosInterview,
                    'catatan' => $lamaran->catatan ?: 'Tidak memenuhi kualifikasi interview.',
                    'diputuskan_oleh' => $petugas,
                    'diputuskan_pada' => now(),
                ]);

                return;
            }
            if ($lamaran->status !== StatusLamaran::Seleksi || ! $lamaran->lolos_berkas_pada
                || ! $lamaran->jadwal_interview || $lamaran->jadwal_interview->isFuture()
                || $lamaran->dinilai_pada || $lamaran->kehadiran !== 'hadir') {
                throw new RekrutmenException('Hasil interview hanya dapat diputuskan setelah pelamar hadir.');
            }

            $status = $lolos ? StatusLamaran::LolosInterview : StatusLamaran::TidakLolosInterview;
            $this->pindah($lamaran, $status);
            $lamaran->update([
                'status' => $status,
                'rekomendasi_interview' => $lolos ? 'lanjut' : 'tidak_lanjut',
                'catatan' => $lolos ? null : 'Tidak memenuhi kualifikasi interview.',
                'dinilai_oleh' => $petugas,
                'dinilai_pada' => now(),
            ]);
        });
    }

    public function terima(Lamaran $lamaran, array $data, int $petugas): void
    {
        DB::transaction(function () use ($lamaran, $data, $petugas) {
            $lamaran = $this->kunci($lamaran);
            if (! $lamaran->siapDiterima()) {
                throw new RekrutmenException('Penerimaan hanya dapat diproses setelah pelamar lolos interview.');
            }
            $this->pindah($lamaran, StatusLamaran::Diterima);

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

    private function pemeriksaanBerkasTerbuka(Lamaran $lamaran): bool
    {
        return ! $lamaran->lolos_berkas_pada
            && ! $lamaran->jadwal_interview
            && ! $lamaran->undangan_interview_pada
            && ! $lamaran->kehadiran
            && ! $lamaran->dinilai_pada
            && in_array($lamaran->status, [StatusLamaran::Diajukan, StatusLamaran::Seleksi], true);
    }

    private function normalisasiVerifikasi(Lamaran $lamaran, array $verifikasi): array
    {
        $hasil = [];
        foreach ($lamaran->berkasTampil() as $kolom => $label) {
            $hasil[$kolom] = isset($verifikasi[$kolom]) ? 'valid' : 'belum';
            if ($hasil[$kolom] === 'valid' && (blank($lamaran->{$kolom}) || ! Storage::disk('local')->exists($lamaran->{$kolom}))) {
                throw new RekrutmenException('Berkas '.Lamaran::DOKUMEN[$kolom].' belum tersedia untuk diverifikasi.');
            }
        }

        return $hasil;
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
