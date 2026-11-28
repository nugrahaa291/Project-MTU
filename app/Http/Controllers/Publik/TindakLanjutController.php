<?php

namespace App\Http\Controllers\Publik;

use App\Enums\StatusLamaran;
use App\Exceptions\RekrutmenException;
use App\Http\Controllers\Controller;
use App\Models\Lamaran;
use App\Services\RekrutmenService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class TindakLanjutController extends Controller
{
    public function konfirmasi(Request $request, Lamaran $lamaran): RedirectResponse
    {
        abort_unless($lamaran->pelamar_id === $request->user('pelamar')->id, 404);
        $jumlah = Lamaran::whereKey($lamaran->id)->where('status', StatusLamaran::Seleksi)
            ->where('jadwal_interview', '>', now())->whereNull('kehadiran')->whereNull('konfirmasi_pada')
            ->update(['konfirmasi_pada' => now()]);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Kehadiran dikonfirmasi.' : 'Undangan sudah ditutup atau dikonfirmasi.');
    }

    public function aktivasi(Request $request, Lamaran $lamaran, RekrutmenService $service): RedirectResponse
    {
        $pelamar = $request->user('pelamar');
        abort_unless($lamaran->pelamar_id === $pelamar->id, 404);
        $rules = ['bersedia' => 'accepted'];
        if (! $pelamar->user_id && ! $pelamar->password) {
            $rules['password'] = ['bail', 'required', 'string', 'confirmed', Password::min(8)->letters()->numbers(),
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Gunakan password teks maksimal 72 byte.');
                    }
                }];
        }
        $data = $request->validate($rules);
        try {
            $service->aktivasi($lamaran, $pelamar, $data['password'] ?? null);
        } catch (RekrutmenException $e) {
            return back()->with('error', $e->getMessage());
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Data akun sudah terdaftar. Periksa akun karyawan Anda.');
        }
        $request->session()->regenerate();
        $request->session()->put('pelamar.sidik', $pelamar->refresh()->sidikPasswordKaryawan());

        return redirect()->route('pelamar.riwayat')->with('success', 'Akun karyawan aktif.');
    }
}
