<?php

namespace App\Enums;

enum StatusLamaran: string
{
    case Diajukan = 'diajukan';
    case Seleksi = 'seleksi';
    case Diterima = 'diterima'; // = Hired
    case Ditutup = 'ditutup';
    case Ditolak = 'ditolak';
    case DitolakBerkas = 'ditolak_berkas';
    case LolosInterview = 'lolos_interview';
    case TidakLolosInterview = 'gagal_interview';
    case LolosPemberkasan = 'lolos_pemberkasan';
    case TidakLolosPemberkasan = 'gagal_pemberkasan';

    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Diajukan',
            self::Seleksi => 'Dalam Seleksi',
            self::Diterima => 'Diterima',
            self::Ditolak => 'Ditolak',
            self::Ditutup => 'Ditutup otomatis',
            self::DitolakBerkas => 'Tidak Lolos Seleksi Berkas',
            self::LolosInterview => 'Lolos Interview',
            self::TidakLolosInterview => 'Tidak Lolos Interview',
            self::LolosPemberkasan => 'Lolos Pemberkasan',
            self::TidakLolosPemberkasan => 'Tidak Lolos Pemberkasan',
        };
    }

    /** Warna lencana (badge) di tampilan. */
    public function warna(): string
    {
        return match ($this) {
            self::Diajukan, self::Ditutup => 'slate',
            self::Seleksi => 'amber',
            self::Diterima, self::LolosInterview, self::LolosPemberkasan => 'green',
            self::Ditolak, self::DitolakBerkas, self::TidakLolosInterview, self::TidakLolosPemberkasan => 'red',
        };
    }

    /** Alur perpindahan status lamaran. */
    public function bisaPindahKe(self $tujuan): bool
    {
        return match ($this) {
            self::Diajukan => in_array($tujuan, [self::Seleksi, self::DitolakBerkas], true),
            self::Seleksi => in_array($tujuan, [self::DitolakBerkas, self::LolosInterview, self::TidakLolosInterview, self::Diterima], true),
            self::LolosInterview => $tujuan === self::Diterima,
            self::LolosPemberkasan => $tujuan === self::Diterima,
            self::Diterima, self::Ditolak, self::DitolakBerkas, self::TidakLolosInterview, self::TidakLolosPemberkasan, self::Ditutup => false,
        };
    }
}
