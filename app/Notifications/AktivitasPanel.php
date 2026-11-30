<?php

namespace App\Notifications;

use App\Enums\JenisKegiatan;
use App\Enums\StatusKegiatan;
use App\Models\KegiatanAbsensi;
use App\Models\Lamaran;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Kirim;

class AktivitasPanel extends Notification
{
    public function __construct(private array $aktivitas) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->aktivitas;
    }

    public static function lamaranBaru(Lamaran $lamaran): void
    {
        self::kirim(['jenis' => 'lamaran', 'id' => $lamaran->id,
            'judul' => 'Lamaran baru dari '.$lamaran->nama.' untuk '.$lamaran->lowongan->judul], ['admin', 'hrd']);
    }

    public static function kegiatanBaru(KegiatanAbsensi $kegiatan): void
    {
        if ($kegiatan->status !== StatusKegiatan::Menunggu) {
            return;
        }
        if ($kegiatan->jenis === JenisKegiatan::Order && $kegiatan->order_driver_id) {
            self::kirim(['jenis' => 'order', 'id' => $kegiatan->order_driver_id, 'tahap' => $kegiatan->tahap_order,
                'judul' => 'Bukti '.$kegiatan->tahap_order.' dari '.$kegiatan->karyawan->nama], ['admin']);
        } elseif ($kegiatan->jenis === JenisKegiatan::Izin) {
            self::kirim(['jenis' => 'izin', 'id' => $kegiatan->id,
                'judul' => 'Pengajuan izin dari '.$kegiatan->karyawan->nama], ['admin']);
        }
    }

    private static function kirim(array $data, array $roles): void
    {
        $penerima = User::where('is_active', true)->whereIn('role', $roles)->get();
        Kirim::send($penerima, new self($data));
    }
}
