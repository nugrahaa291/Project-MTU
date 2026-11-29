<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('jadwal_driver')]
#[Fillable([
    'karyawan_id',
    'tanggal',
    'status_jadwal',
    'sumber',
    'batch_id',
    'proyek',
    'driver_pengganti_id',
    'status_verifikasi',
    'alasan_pengecualian',
    'keterangan',
    'created_by',
])]
class JadwalDriver extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $jadwal) {
            if (! $jadwal->isDirty(['tanggal', 'status_jadwal', 'driver_pengganti_id', 'karyawan_id'])) {
                return;
            }
            $tanggal = $jadwal->tanggal->toDateString();
            $id = $jadwal->driver_pengganti_id;
            Karyawan::whereKey(array_filter([$jadwal->karyawan_id, $id]))->orderBy('id')->lockForUpdate()->get(['id']);
            if ($jadwal->status_jadwal === 'libur' && OrderDriver::where('karyawan_id', $jadwal->karyawan_id)
                ->whereDate('berangkat', $tanggal)->whereNull('dibatalkan_pada')->whereNull('kegiatan_id')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['tanggal' => 'Batalkan atau pindahkan order driver sebelum menjadwalkan libur.']);
            }
            $lain = self::whereDate('tanggal', $tanggal)
                ->when($jadwal->exists, fn ($q) => $q->where('id', '!=', $jadwal->id));
            if ($id && ((int) $id === (int) $jadwal->karyawan_id || (clone $lain)->where(fn ($q) => $q
                ->where('driver_pengganti_id', $id)
                ->orWhere(fn ($libur) => $libur->where('karyawan_id', $id)->where('status_jadwal', 'libur')))->lockForUpdate()->first())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['driver_pengganti_id' => 'Pengganti bentrok dengan jadwal pada tanggal tersebut.']);
            }
            if ($jadwal->status_jadwal === 'libur' && (clone $lain)->where('driver_pengganti_id', $jadwal->karyawan_id)->lockForUpdate()->first()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['tanggal' => 'Driver sudah menjadi pengganti pada tanggal tersebut.']);
            }
            $izin = KegiatanAbsensi::whereDate('tanggal', $tanggal)->where('jenis', 'izin');
            if ($jadwal->status_jadwal === 'libur' && (clone $izin)->where('status', 'disetujui')
                ->where('pengganti_id', $jadwal->karyawan_id)->lockForUpdate()->first()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['tanggal' => 'Driver sudah ditugaskan sebagai pengganti izin pada tanggal tersebut.']);
            }
            if ($id && (clone $izin)->whereIn('status', ['tercatat', 'disetujui'])
                ->where(fn ($q) => $q->where('karyawan_id', $id)->orWhere('pengganti_id', $id))->lockForUpdate()->first()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['driver_pengganti_id' => 'Driver pengganti sedang izin atau sudah memiliki penugasan pengganti.']);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function driverPengganti(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'driver_pengganti_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(JadwalImportBatch::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function riwayatPerubahan(): HasMany
    {
        return $this->hasMany(JadwalRiwayatPerubahan::class, 'jadwal_id');
    }

    public function scopeLibur(Builder $query): Builder
    {
        return $query->where('status_jadwal', 'libur');
    }

    public function scopeKerja(Builder $query): Builder
    {
        return $query->where('status_jadwal', 'kerja');
    }
}
