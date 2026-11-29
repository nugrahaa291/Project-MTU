<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LoginKaryawan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordMantanKaryawanController extends Controller
{
    public function update(Request $request, LoginKaryawan $login): RedirectResponse
    {
        $data = $request->validate([
            'nip' => ['required', 'string', 'max:30'],
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers(),
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Gunakan password teks maksimal 72 byte.');
                    }
                }],
        ]);
        $user = $login->verifikasi($data['nip'], $data['current_password'], $request->ip(), untukPelamar: true);
        DB::transaction(function () use ($user, $data) {
            $akun = User::lockForUpdate()->findOrFail($user->id);
            if (! $akun->is_active || ! $akun->isKaryawan() || ! $akun->must_change_password || $akun->karyawan?->aktif !== false
                || ! hash_equals($akun->password, $user->password)) {
                throw ValidationException::withMessages(['nip' => 'Periksa kembali akun Anda.']);
            }

            $akun->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
            $akun->tokens()->delete();
        });

        return redirect()->route($request->user('pelamar') ? 'pelamar.riwayat' : 'pelamar.login')
            ->with('success', 'Password diperbarui. Gunakan password baru untuk mengakses akun pelamar.');
    }
}
