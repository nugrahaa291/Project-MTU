<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusLamaran;
use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\KegiatanAbsensi;
use App\Models\Lamaran;
use App\Models\Lowongan;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $statistik = [
            'lowongan_dibuka' => Lowongan::terbuka()->count(),
            'lamaran_baru' => Lamaran::where('status', StatusLamaran::Diajukan->value)->count(),
            'lamaran_seleksi' => Lamaran::tahapInterview()->count(),
            'karyawan_aktif' => Karyawan::aktif()->count(),
            'izin_menunggu' => KegiatanAbsensi::izinMenunggu()->count(),
        ];

        $sekarang = now();
        $lamaranTerbaru = Lamaran::with('lowongan')
            // Dahulukan tanggal lolos berkas. Keputusan dan penilaian menangani catatan lama.
            // Autosave tidak mengisi salah satu tanggal ini, sehingga lamaran tetap tampil.
            ->whereRaw(
                'COALESCE(lolos_berkas_pada, diputuskan_pada, dinilai_pada, CASE WHEN status = ? THEN updated_at END, ?) >= ?',
                [StatusLamaran::Diterima->value, $sekarang, $sekarang->copy()->subDays(3)],
            )
            ->latest()
            ->orderByDesc('id')
            ->simplePaginate(5, pageName: 'lamaran_page')
            ->fragment('lamaran-masuk-terbaru');

        return view('admin.dashboard', compact('statistik', 'lamaranTerbaru'));
    }
}
