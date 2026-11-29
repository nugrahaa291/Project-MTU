<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Pengaturan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PengaturanController extends Controller
{
    public function index(): View
    {
        $pengaturan = [
            'nama_perusahaan' => Pengaturan::ambil('nama_perusahaan', 'PT Multi Talent Universal (MTU)'),
            'lokasi_cabang' => Pengaturan::ambil('lokasi_cabang', 'Cabang Karawang / Operasional Wilayah'),
            'email_kontak' => Pengaturan::ambil('email_kontak', 'kontak@portal-pt.test'),
            'telepon' => Pengaturan::ambil('telepon', '0267-123456'),
            'alamat_kantor' => Pengaturan::ambil('alamat_kantor', 'Kawasan Industri KIIC, Karawang, Jawa Barat'),
            'status_kontak' => Pengaturan::ambil('status_kontak', 'Perlu Verifikasi Admin'),
            'wajib_skd' => Pengaturan::ambil('wajib_skd', '1'),
            'wajib_pengganti' => Pengaturan::ambil('wajib_pengganti', '1'),
            'min_driver_aktif' => Pengaturan::ambil('min_driver_aktif', '2'),
            'rekrutmen_minimal_usia' => Pengaturan::ambil('rekrutmen_minimal_usia', '20'),
        ];

        return view('admin.pengaturan', compact('pengaturan'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_perusahaan' => ['required', 'string', 'max:100'],
            'lokasi_cabang' => ['nullable', 'string', 'max:100'],
            'email_kontak' => ['required', 'email', 'max:100'],
            'telepon' => ['required', 'string', 'max:30'],
            'alamat_kantor' => ['nullable', 'string', 'max:300'],
            'status_kontak' => ['nullable', 'string', 'max:50'],
            'wajib_skd' => ['sometimes', 'required', 'boolean'],
            'wajib_pengganti' => ['sometimes', 'required', 'boolean'],
            'min_driver_aktif' => ['nullable', 'integer', 'min:1', 'max:100'],
            'rekrutmen_minimal_usia' => ['required', 'integer', 'min:17', 'max:30'],
        ]);

        foreach ($data as $kunci => $nilai) {
            $kategori = match (true) {
                in_array($kunci, ['min_driver_aktif', 'wajib_skd', 'wajib_pengganti']) => 'absensi',
                $kunci === 'rekrutmen_minimal_usia' => 'rekrutmen',
                default => 'umum',
            };

            Pengaturan::simpan($kunci, (string) $nilai, $kategori);
        }

        ActivityLog::catat(
            $request->user(),
            'ubah_pengaturan',
            'Memperbarui konfigurasi operasional sistem'
        );

        return back()->with('success', 'Pengaturan sistem berhasil diperbarui.');
    }
}
