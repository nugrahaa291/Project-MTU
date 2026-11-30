<?php

namespace App\Services;

use App\Enums\StatusLamaran;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\Pelamar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KelayakanLamaran
{
    public const PESAN_AKTIF = 'Selama masih menjadi karyawan aktif, Anda dapat melihat riwayat lamaran tetapi belum dapat melamar kembali.';

    /** Dipanggil di dalam transaksi, termasuk saat belum ada baris karyawan untuk NIK ini. */
    public static function kunciNik(string $nik): void
    {
        $kunci = hash('sha256', $nik);
        $identitas = DB::table('kunci_nik_rekrutmen');
        $identitas->insertOrIgnore(['kunci' => $kunci]);
        $identitas->where('kunci', $kunci)->lockForUpdate()->first();
    }

    public static function periksa(Pelamar $pelamar, string $nik): void
    {
        if ($pelamar->karyawanAktif() || Karyawan::aktif()->where('nik', $nik)->exists()
            || ($pelamar->user_id && $pelamar->user?->karyawan?->nik !== $nik)) {
            throw ValidationException::withMessages(['nik' => 'Lamaran tidak dapat dikirim dengan data ini. Periksa identitas Anda atau hubungi Admin.']);
        }
    }

    /** Pertahankan lamaran asal, hasil penolakan, dan seluruh riwayat penerimaan yang sudah selesai. */
    public static function tutupLamaranLain(Karyawan $pegawai): void
    {
        $asal = $pegawai->lamaran;
        Lamaran::where(function ($query) use ($pegawai, $asal) {
            $query->where('nik', $pegawai->nik)
                ->orWhereIn('pelamar_id', Pelamar::select('id')->where('user_id', $pegawai->user_id));
            if ($asal?->pelamar_id) {
                $query->orWhere('pelamar_id', $asal->pelamar_id);
            }
        })->whereNull('aktivasi_pada')
            ->whereDoesntHave('karyawan')
            ->where(fn ($query) => $query->whereIn('status', [
                StatusLamaran::Diajukan,
                StatusLamaran::Seleksi,
                StatusLamaran::LolosInterview,
                StatusLamaran::LolosPemberkasan,
            ])
                ->orWhere(fn ($pending) => $pending->where('status', StatusLamaran::Diterima)->whereNotNull('mulai_kerja')))
            ->update(['status_sebelum_ditutup' => DB::raw('status'), 'status' => StatusLamaran::Ditutup]);
    }
}
