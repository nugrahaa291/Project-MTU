<?php

namespace App\Services;

use App\Enums\StatusAbsensi;
use App\Models\Absensi;
use App\Models\JadwalDriver;
use App\Models\Karyawan;
use App\Models\OrderDriver;
use App\Models\KegiatanAbsensi;
use Illuminate\Database\Eloquent\Collection as KaryawanCollection;
use Illuminate\Support\Collection;

class RekapKehadiran
{
    /** Gabungkan tiga sumber berdasarkan karyawan dan tanggal operasional. */
    public function hitung(KaryawanCollection $karyawan, string $dari, string $sampai, string $hariIni): Collection
    {
        $hari = [];
        $ids = $karyawan->modelKeys();
        $tugas = OrderDriver::whereIntegerInRaw('karyawan_id', $ids)->whereNull('dibatalkan_pada')
            ->whereDate('berangkat', '>=', $dari)->whereDate('berangkat', '<=', $sampai)->cursor();
        foreach ($tugas as $order) {
            $tgl = substr($order->berangkat, 0, 10);
            $hari[$order->karyawan_id][$tgl]['order_terjadwal'] = true;
            if (! $order->kegiatan_id) {
                $hari[$order->karyawan_id][$tgl]['belum_berangkat'] = true;
                $hari[$order->karyawan_id][$tgl]['log'][] = 'Order belum dijalankan · '.$order->tujuan;
            }
        }
        foreach ([Absensi::class, JadwalDriver::class, KegiatanAbsensi::class] as $model) {
            $rows = $model::where(function ($q) use ($model, $ids) {
                $q->whereIntegerInRaw('karyawan_id', $ids);
                if ($model === JadwalDriver::class) {
                    $q->orWhereIntegerInRaw('driver_pengganti_id', $ids);
                } elseif ($model === KegiatanAbsensi::class) {
                    $q->orWhereIntegerInRaw('pengganti_id', $ids);
                }
            })->when($model === KegiatanAbsensi::class, fn ($q) => $q->whereIn('jenis', ['order', 'izin']))
                ->whereDate('tanggal', '>=', $dari)
                ->whereDate('tanggal', '<=', $sampai)->orderBy('id')->cursor();
            foreach ($rows as $row) {
                $id = $row->karyawan_id;
                $tgl = $row->tanggal->toDateString();
                if ($row instanceof Absensi) {
                    $hari[$id][$tgl]['lama'] = $row->status->value;
                    $hari[$id][$tgl]['menit'] = $row->menit_terlambat;
                } elseif ($row instanceof JadwalDriver) {
                    $hari[$id][$tgl]['jadwal'] = $row->status_jadwal;
                    if ($row->driver_pengganti_id) {
                        $hari[$row->driver_pengganti_id][$tgl]['pengganti'] = true;
                    }
                } else {
                    $jenis = $row->jenis->value;
                    $hari[$id][$tgl]['log'][] = $row->waktuWib()->format('H:i').' '.$row->jenis->label().' '.($row->tahap_order ?? '').' '.($row->tujuan ?? $row->kategori_izin?->label()).' ('.$row->status->label().')';
                    if ($row->tahap_order) {
                        if ($row->status->value === 'disetujui') {
                            if ($row->tahap_order === 'berangkat') {
                                $hari[$id][$tgl]['kerja'] = true;
                            } else {
                                $hari[$id][$tgl]['order'] = ($hari[$id][$tgl]['order'] ?? 0) + 1;
                            }
                        } elseif ($row->status->value !== 'ditolak') {
                            $hari[$id][$tgl]['bukti_menunggu'] = true;
                        }
                        continue;
                    }
                    if ($row->pengganti_id && $row->status->value === 'disetujui') {
                        $hari[$row->pengganti_id][$tgl]['pengganti'] = true;
                    }
                    if ($jenis === 'izin') {
                        if (in_array($row->status->value, ['tercatat', 'disetujui'])) {
                            $hari[$id][$tgl]['izin'][$row->kategori_izin->value] = true;
                        } elseif ($row->status->value === 'menunggu') {
                            $hari[$id][$tgl]['menunggu'] = true;
                        }
                    } else {
                        $hari[$id][$tgl]['kerja'] = true;
                        $hari[$id][$tgl]['order'] = ($hari[$id][$tgl]['order'] ?? 0) + (int) ($jenis === 'order');
                    }
                }
            }
        }

        return $karyawan->map(function (Karyawan $k) use ($hari, $hariIni, $dari, $sampai) {
            $hasil = array_fill_keys(array_column(StatusAbsensi::cases(), 'value'), 0);
            $hasil += array_fill_keys(['order', 'belum', 'tanpa_penugasan', 'periksa', 'menunggu', 'libur_terjadwal', 'hari_kerja_terjadwal', 'menit_terlambat'], 0);
            $hasil['rincian'] = [];
            $tanggal = $hari[$k->id] ?? [];
            $awal = max($dari, $k->tanggal_masuk->toDateString());
            $akhir = min($sampai, $hariIni, $k->tanggal_keluar?->toDateString() ?? $sampai);
            if ($awal <= $akhir && ($k->aktif || $k->tanggal_keluar)) {
                foreach (\Carbon\CarbonPeriod::create($awal, $akhir) as $hariAktif) {
                    $tanggal[$hariAktif->toDateString()] ??= [];
                }
            }
            krsort($tanggal);
            foreach ($tanggal as $tgl => $data) {
                $jadwal = $data['jadwal'] ?? ((isset($data['pengganti']) || isset($data['order_terjadwal'])) ? 'kerja' : null);
                $lama = $data['lama'] ?? null;
                $kerja = isset($data['kerja']) || in_array($lama, ['hadir', 'terlambat']);
                $izin = $data['izin'] ?? [];
                $hasil['hari_kerja_terjadwal'] += (int) ($jadwal === 'kerja');
                $hasil['order'] += $data['order'] ?? 0;
                $hasil['menit_terlambat'] += $data['menit'] ?? 0;
                $periksa = ($kerja && ($izin || isset($data['menunggu']) || $jadwal === 'libur' || ($lama && ! in_array($lama, ['hadir', 'terlambat']))))
                    || (isset($data['pengganti']) && ($izin || $jadwal === 'libur'))
                    || count($izin) > 1 || ($lama && $izin && ! isset($izin[$lama]) && $lama !== 'izin');
                $status = match (true) {
                    $kerja => $lama === 'terlambat' ? 'terlambat' : 'hadir',
                    $lama !== null => $lama,
                    isset($izin['sakit']) => 'sakit',
                    isset($izin['lainnya']) => 'izin',
                    $jadwal === 'libur' => 'libur_terjadwal',
                    isset($izin['libur']) => 'izin', // Libur yang dilaporkan melalui aplikasi versi lama.
                    isset($data['menunggu']) || isset($data['bukti_menunggu']) => 'menunggu',
                    isset($data['belum_berangkat']) && $tgl <= $hariIni && $tgl >= $k->tanggal_masuk->toDateString()
                        && (! $k->tanggal_keluar || $tgl <= $k->tanggal_keluar->toDateString()) => 'belum',
                    isset($data['order_terjadwal']) && $tgl <= $hariIni => 'periksa',
                    $tgl >= $awal && $tgl <= $akhir && empty($data['order']) => 'tanpa_penugasan',
                    default => null,
                };
                if ($status !== null || ! empty($data['order'])) {
                    if ($status !== null) {
                        $hasil[$status]++;
                    }
                    $hasil['periksa'] += (int) $periksa;
                    $log = $data['log'] ?? [];
                    if ($lama) {
                        $log[] = 'Catatan absensi harian: '.$lama;
                    }
                    if (isset($data['pengganti'])) {
                        $log[] = 'Penugasan pengganti';
                    }
                    $hasil['rincian'][] = ['tanggal' => $tgl, 'status' => $status ?? 'order selesai', 'periksa' => $periksa, 'log' => $log];
                }
            }
            return ['karyawan' => $k, 'proyek' => $k->proyek ?? config('absensi.proyek_default'), ...$hasil];
        });
    }
}
