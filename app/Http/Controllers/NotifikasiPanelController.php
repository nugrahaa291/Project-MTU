<?php

namespace App\Http\Controllers;

use App\Notifications\AktivitasPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotifikasiPanelController extends Controller
{
    private function tersedia(Request $request)
    {
        $query = $request->user()->notifications()->where('type', AktivitasPanel::class);
        if (! $request->user()->isAdmin()) {
            $query->where('data->jenis', 'lamaran');
        }

        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->tersedia($request)->whereNull('read_at');
        $items = $query->orderByDesc('id')->limit(30)->get()->map(fn ($n) => [
            'id' => $n->id, 'judul' => $n->data['judul'],
            'buka' => route('panel.notifikasi.buka', $n->id),
        ]);

        return response()->json($items)->header('Cache-Control', 'private, no-store');
    }

    public function buka(Request $request, string $id): RedirectResponse
    {
        $notif = $this->tersedia($request)->findOrFail($id);
        $data = $notif->data;
        $prefix = $request->user()->isAdmin() ? 'admin' : 'hrd';
        $tujuan = match ($data['jenis']) {
            'lamaran' => route($prefix.'.lamaran.show', $data['id']),
            'order' => route('admin.order.pemeriksaan', ['order_id' => $data['id']]).'#bukti-'.$data['id'].'-'.$data['tahap'],
            'izin' => route('admin.izin.index').'#izin-'.$data['id'],
        };
        $notif->markAsRead();

        return redirect($tujuan);
    }
}
