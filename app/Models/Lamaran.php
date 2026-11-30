<?php

namespace App\Models;

use App\Enums\StatusLamaran;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Table('lamaran')]
#[Fillable([
    'kode', 'lowongan_id', 'pelamar_id', 'nik', 'nama', 'email', 'no_hp', 'jenis_kelamin', 'tempat_lahir',
    'tanggal_lahir', 'alamat', 'pendidikan',
    'cv', 'pas_foto', 'ktp', 'sim', 'kk', 'skck', 'domisili', 'paklaring',
    'ijazah', 'akte_lahir', 'buku_nikah', 'surat_lamaran',
    'jadwal_interview', 'undangan_interview_pada', 'lokasi_interview', 'kontak_interview', 'kehadiran',
    'mulai_kerja', 'lokasi_kerja', 'kontak_kerja', 'lokasi_seragam', 'aktivasi_pada',
    'status', 'catatan', 'diputuskan_pada', 'diputuskan_oleh',
    'verifikasi_berkas', 'alasan_seleksi', 'diperiksa_oleh', 'lolos_berkas_pada',
    'tanggal_interview', 'pewawancara', 'hasil_interview', 'rekomendasi_interview', 'dinilai_oleh', 'dinilai_pada',
])]
class Lamaran extends Model
{
    public function scopeTahapInterview(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where(function ($q) {
            $q->where(fn ($seleksi) => $seleksi->where('status', StatusLamaran::Seleksi)->whereNotNull('lolos_berkas_pada'))
                ->orWhereIn('status', [StatusLamaran::LolosInterview, StatusLamaran::LolosPemberkasan]);
        });
    }

    public function siapDiterima(): bool
    {
        return match ($this->status) {
            StatusLamaran::Seleksi, StatusLamaran::LolosInterview => $this->lolos_berkas_pada
                && $this->dinilai_pada && $this->rekomendasi_interview === 'lanjut' && $this->kehadiran === 'hadir',
            StatusLamaran::LolosPemberkasan => (bool) $this->diputuskan_pada,
            default => false,
        };
    }

    /** Kolom berkas => label tampilan. */
    public const DOKUMEN = [
        'cv' => 'CV',
        'pas_foto' => 'Pas Foto',
        'ktp' => 'KTP',
        'sim' => 'SIM',
        'kk' => 'KK (Kartu Keluarga)',
        'skck' => 'SKCK (aktif)',
        'domisili' => 'Surat Domisili',
        'paklaring' => 'Paklaring',
        'ijazah' => 'Ijazah',
        'akte_lahir' => 'Akte Lahir',
        'buku_nikah' => 'Buku Nikah',
        'surat_lamaran' => 'Surat Lamaran',
    ];

    /** Kolom data diri yang diisi pelamar pada tahap 1. */
    public const DATA_DIRI = [
        'nik', 'nama', 'email', 'no_hp', 'jenis_kelamin',
        'tempat_lahir', 'tanggal_lahir', 'alamat', 'pendidikan',
    ];

    public const PENDIDIKAN = ['SD', 'SMP', 'SMA/SMK', 'D3', 'S1', 'S2', 'S3'];

    protected function casts(): array
    {
        return [
            'mulai_kerja' => 'datetime',
            'jadwal_interview' => 'datetime',
            'undangan_interview_pada' => 'datetime',
            'tanggal_lahir' => 'date',
            'status' => StatusLamaran::class,
            'diputuskan_pada' => 'datetime',
            'verifikasi_berkas' => 'array',
            'lolos_berkas_pada' => 'datetime',
            'tanggal_interview' => 'date',
            'dinilai_pada' => 'datetime',
        ];
    }

    public function lowongan(): BelongsTo
    {
        return $this->belongsTo(Lowongan::class);
    }

    public function pelamar(): BelongsTo
    {
        return $this->belongsTo(Pelamar::class);
    }

    public function pemeriksa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diperiksa_oleh');
    }

    public function penilai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dinilai_oleh');
    }

    public function pengambilKeputusan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    public function statusPublik(): string
    {
        if ($this->status === StatusLamaran::Diterima && $this->mulai_kerja) {
            return $this->aktivasi_pada
                ? 'Lolos Seleksi · Sudah bergabung'
                : 'Lolos Seleksi · Menunggu Pembuatan Akun Karyawan';
        }
        if ($this->status === StatusLamaran::Seleksi && $this->lolos_berkas_pada) {
            return $this->dinilai_pada ? 'Menunggu keputusan akhir' : 'Lolos berkas · tahap interview';
        }

        return $this->status->label();
    }

    public function warnaPublik(): string
    {
        if ($this->status === StatusLamaran::Seleksi && $this->lolos_berkas_pada) {
            return 'green';
        }
        if ($this->status === StatusLamaran::Diajukan || $this->status === StatusLamaran::Seleksi) {
            return 'amber';
        }

        return $this->status->warna();
    }

    public function karyawan(): HasOne
    {
        return $this->hasOne(Karyawan::class);
    }

    /**
     * Berkas yang ditampilkan di halaman HRD: yang sudah diunggah,
     * ditambah yang diminta paket lowongannya (agar terlihat bila kosong).
     */
    public function berkasTampil(): array
    {
        $diminta = array_keys($this->lowongan?->paketDokumen() ?? []);

        return array_filter(
            self::DOKUMEN,
            fn ($label, $kolom) => filled($this->{$kolom}) || in_array($kolom, $diminta, true),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Menyeragamkan nomor HP: +62812.. / 62812.. / 0812.. => 0812.. */
    public static function normalisasiHp(string $hp): string
    {
        $angka = preg_replace('/\D/', '', $hp);

        return str_starts_with($angka, '62') ? '0'.substr($angka, 2) : $angka;
    }
}
