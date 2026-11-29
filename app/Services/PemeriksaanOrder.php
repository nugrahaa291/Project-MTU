<?php

namespace App\Services;

use App\Enums\StatusKegiatan as Status;
use App\Models\KegiatanAbsensi;
use App\Models\OrderDriver;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PemeriksaanOrder
{
    public function putuskan(OrderDriver $order, User $admin, array $data): void
    {
        abort_unless($admin->isAdmin() && $admin->is_active, 403);
        DB::transaction(function () use ($order, $admin, $data) {
            $order = OrderDriver::lockForUpdate()->findOrFail($order->id);
            if ((int) $data['revisi'] !== (int) $order->revisi) {
                throw ValidationException::withMessages(['aksi' => 'Bukti telah berubah. Periksa kembali sebelum memutuskan.']);
            }
            $bukti = $order->bukti->keyBy('tahap_order');
            $tahap = $data['tahap'];
            $target = $bukti->get($tahap);
            $alasan = trim($data['alasan'] ?? '');
            $aksi = $data['aksi'];
            if (! $target || $target->status === Status::Disetujui) {
                throw ValidationException::withMessages(['aksi' => 'Tahap ini belum tersedia atau sudah disetujui.']);
            }
            if ($alasan === '' && ($aksi !== 'setujui' || $target->catatanBukti()->where('aksi', Status::Ditolak->value)->exists())) {
                throw ValidationException::withMessages(['alasan' => 'Isi alasan keputusan atau perubahan penolakan.']);
            }
            if ($aksi === 'setujui' && $tahap === 'selesai') {
                $awal = $bukti->get('berangkat');
                if ($awal?->status === Status::Menunggu && ($data['gabungan'] ?? false)) {
                    $this->catat($awal, Status::Disetujui, $admin, $alasan);
                } elseif ($awal?->status !== Status::Disetujui) {
                    throw ValidationException::withMessages(['aksi' => 'Tinjau bukti berangkat terlebih dahulu.']);
                }
            }
            $status = match ($aksi) {
                'setujui' => Status::Disetujui,
                'klarifikasi' => Status::Klarifikasi,
                'tolak' => Status::Ditolak,
            };
            $this->catat($target, $status, $admin, $alasan);
            $order->increment('revisi');
        });
    }

    private function catat(KegiatanAbsensi $bukti, Status $status, User $admin, string $pesan): void
    {
        $bukti->update(['status' => $status, 'alasan_penolakan' => $pesan ?: null,
            'diputuskan_oleh' => $admin->id, 'diputuskan_pada' => now()]);
        $bukti->catatanBukti()->create(['user_id' => $admin->id, 'aksi' => $status->value, 'pesan' => $pesan ?: null]);
    }
}
