<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusLamaran;
use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $karyawanAktif = Karyawan::aktif()->count();

        $statistik = [
            // Statistik Operasional (Dasar Dashboard Admin HRD sebelumnya)
            'lowongan_dibuka' => Lowongan::terbuka()->count(),
            'lamaran_baru' => Lamaran::where('status', StatusLamaran::Diajukan->value)->count(),
            'lamaran_seleksi' => Lamaran::where('status', StatusLamaran::Seleksi->value)->count(),
            'karyawan_aktif' => $karyawanAktif,
            'izin_menunggu' => \App\Models\KegiatanAbsensi::izinMenunggu()->count(),
            'total_user_aktif' => User::where('is_active', true)->count(),
            'total_user_nonaktif' => User::where('is_active', false)->count(),
        ];

        $lamaranTerbaru = Lamaran::with('lowongan')
            ->where(function ($q) {
                $q->where('status', '!=', StatusLamaran::Diterima->value)
                    ->orWhere(function ($sub) {
                        $sub->where('status', StatusLamaran::Diterima->value)
                            ->where(function ($tgl) {
                                $batas = now()->subDays(3);
                                $tgl->where('diputuskan_pada', '>=', $batas)
                                    ->orWhere(function ($fallback) use ($batas) {
                                        $fallback->whereNull('diputuskan_pada')
                                            ->where('updated_at', '>=', $batas);
                                    });
                            });
                    });
            })
            ->latest()
            ->limit(6)
            ->get();

        return view('admin.dashboard', compact('statistik', 'lamaranTerbaru'));
    }
}
