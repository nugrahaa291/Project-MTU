<?php

namespace App\Services;

use App\Models\JadwalDriver;
use App\Models\KegiatanAbsensi;
use Illuminate\Support\Collection;

class DaftarLibur
{
    public function ambil(string $awal, string $akhir, ?int $driver = null, ?int $unit = null, string $cari = ''): Collection
    {
        $jadwal = JadwalDriver::libur()->with(['karyawan.jabatan', 'driverPengganti']);
        $izin = KegiatanAbsensi::izinBerlaku()->with(['karyawan.jabatan', 'pengganti']);

        foreach ([$jadwal, $izin] as $query) {
            $query->whereDate('tanggal', '>=', $awal)->whereDate('tanggal', '<=', $akhir);
            if ($driver) {
                $query->where('karyawan_id', $driver);
            }
            if ($unit || $cari !== '') {
                $query->whereHas('karyawan', function ($k) use ($unit, $cari) {
                    $k->when($unit, fn ($q) => $q->where('jabatan_id', $unit))
                        ->when($cari !== '', fn ($q) => $q->where(fn ($nama) => $nama
                            ->whereLike('nama', "%{$cari}%")->orWhereLike('nip', "%{$cari}%")));
                });
            }
        }

        $hasil = collect();
        foreach ($jadwal->get() as $j) {
            $hasil->push($this->baris($j, 'Libur', $j->driverPengganti?->nama, $j->keterangan));
        }
        foreach ($izin->orderBy('id')->get() as $i) {
            $hasil->push($this->baris($i, $i->kategori_izin->label(), $i->pengganti?->nama, $i->alasan));
        }

        return $hasil->unique(fn ($r) => implode('|', [$r['tanggal'], $r['nip'], $r['status']]))
            ->sortBy([['tanggal', 'asc'], ['nama', 'asc']])->values();
    }

    private function baris($catatan, string $status, ?string $pengganti, ?string $keterangan): array
    {
        $driver = $catatan->karyawan;
        return [
            'tanggal' => $catatan->tanggal->toDateString(), 'nip' => $driver->nip,
            'nama' => $driver->nama, 'unit' => $driver->jabatan?->nama, 'status' => $status,
            'pengganti' => $pengganti, 'keterangan' => $keterangan,
        ];
    }
}
