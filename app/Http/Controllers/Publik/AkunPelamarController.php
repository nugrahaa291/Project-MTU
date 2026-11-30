<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Lamaran;
use App\Models\Pelamar;
use App\Models\User;
use App\Services\KelayakanLamaran;
use App\Services\LoginKaryawan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AkunPelamarController extends Controller
{
    public function form(Request $request): View|RedirectResponse
    {
        if ($request->user('pelamar')) {
            return redirect()->route('pelamar.riwayat');
        }

        return view('pelamar.masuk', ['daftar' => $request->routeIs('pelamar.daftar')]);
    }

    public function daftar(Request $request): RedirectResponse
    {
        abort_if($request->user('pelamar'), 403);
        $request->merge(['email' => Str::lower(trim($request->string('email')))]);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:pelamar,email'],
            'password' => ['required', 'confirmed', Password::min(8), 'max:72'],
        ]);
        try {
            $pelamar = Pelamar::create($data);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['email' => 'Email sudah digunakan.']);
        }
        Auth::guard('pelamar')->login($pelamar);

        return $this->selesai($request);
    }

    public function masuk(Request $request, LoginKaryawan $login): RedirectResponse
    {
        abort_if($request->user('pelamar'), 403);

        $data = $request->validate([
            'identifier' => 'required|string|max:150',
            'password' => 'required|string',
        ]);

        $identifier = trim($data['identifier']);

        // Cek apakah input berupa email atau NIP
        $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);

        if ($isEmail) {
            // Login dengan email (pelamar atau karyawan yang punya profil pelamar)
            $email = Str::lower($identifier);
            $profil = Pelamar::where('email', $email)->first();

            if ($profil?->user_id) {
                // Pelamar yang terhubung dengan karyawan
                $nip = $profil->user?->karyawan?->nip;
                if (! $nip) {
                    return back()->withErrors(['identifier' => 'Akun karyawan tidak aktif.']);
                }
                try {
                    $user = $login->verifikasi($nip, $data['password'], $request->ip(), untukPelamar: true);
                } catch (ValidationException $e) {
                    return back()->withErrors(['identifier' => $e->errors()['nip'][0]])->onlyInput('identifier');
                }
                if ($user->id !== $profil->user_id) {
                    return back()->withErrors(['identifier' => 'Periksa kembali akun Anda.']);
                }
                if ($user->must_change_password) {
                    return $this->wajibGantiPassword($user, 'identifier');
                }
                Auth::guard('pelamar')->login($profil->setRelation('user', $user));
            } elseif (! Auth::guard('pelamar')->attempt(['email' => $email, 'password' => $data['password'], 'user_id' => null])) {
                return back()->withErrors(['identifier' => 'Email atau password tidak cocok.'])->onlyInput('identifier');
            }
        } else {
            // Login dengan NIP (karyawan)
            try {
                $user = $login->verifikasi($identifier, $data['password'], $request->ip(), untukPelamar: true);
            } catch (ValidationException $e) {
                return back()->withErrors(['identifier' => 'NIP atau password tidak cocok.'])->onlyInput('identifier');
            }

            if ($user->must_change_password) {
                return $this->wajibGantiPassword($user, 'identifier');
            }

            try {
                $pelamar = $login->profilPelamar($user, null);
            } catch (ValidationException $e) {
                // Karyawan lama sudah membuktikan NIP; tampilkan opsi tautkan hanya pada profil tujuannya.
                $profilTujuan = $user->karyawan->lamaran?->pelamar_id
                    ?? Pelamar::where('email', Str::lower($user->email))->value('id');
                $request->session()->put('pelamar.profil_untuk_nip', $profilTujuan);

                return back()->withErrors(['identifier' => $e->getMessage()])->onlyInput('identifier');
            } catch (UniqueConstraintViolationException) {
                return back()->withErrors(['identifier' => 'Profil sudah terdaftar. Silakan masuk kembali.']);
            }

            Auth::guard('pelamar')->login($pelamar);
        }

        return $this->selesai($request);
    }

    public function hubungkanKaryawan(Request $request, LoginKaryawan $login): RedirectResponse
    {
        return $this->gunakanAkunKaryawan($request, $login, $request->user('pelamar'));
    }

    private function gunakanAkunKaryawan(Request $request, LoginKaryawan $login, ?Pelamar $pemilik): RedirectResponse
    {
        $data = $request->validate(['nip' => 'required|string|max:30', 'password' => 'required|string|max:255']);
        $user = $login->verifikasi($data['nip'], $data['password'], $request->ip(), untukPelamar: true);
        if ($user->must_change_password) {
            return $this->wajibGantiPassword($user, 'nip');
        }
        try {
            $pelamar = $login->profilPelamar($user, $pemilik);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['nip' => 'Profil sudah terdaftar. Silakan masuk kembali.']);
        }
        Auth::guard('pelamar')->login($pelamar);
        if ($pemilik) {
            $request->session()->flash('success', 'Akun terhubung. Gunakan password karyawan untuk kedua portal.');
        }

        return $this->selesai($request);
    }

    private function wajibGantiPassword(User $user, string $kolom): RedirectResponse
    {
        if (! $user->karyawan->aktif) {
            return redirect()->route('pelamar.password-mantan')->with('nip_password', $user->karyawan->nip);
        }

        return back()->withErrors([$kolom => 'Masuk ke halaman Absen dengan NIP dan password saat ini, lalu buat password baru.']);
    }

    protected function selesai(Request $request): RedirectResponse
    {
        $pelamar = $request->user('pelamar');
        if ($pelamar->user_id) {
            $sidik = $pelamar->sidikPasswordKaryawan();
            if (! $sidik) {
                Auth::guard('pelamar')->logout();

                return redirect()->route('pelamar.login')->with('error', 'Periksa status dan password akun karyawan melalui halaman Absen.');
            }
            $request->session()->put('pelamar.sidik', $sidik);
        }
        $request->session()->regenerate();

        $lowongan = $request->session()->pull('pelamar.lowongan');

        return $lowongan ? redirect()->route('lamaran.create', $lowongan) : redirect()->route('pelamar.riwayat');
    }

    public function tautkanLamaran(Request $request): RedirectResponse
    {
        $data = $request->validate(['kode' => 'required|string|max:20', 'no_hp' => 'required|string|max:20']);
        try {
            $jumlah = DB::transaction(function () use ($request, $data) {
                $pelamar = Pelamar::lockForUpdate()->findOrFail($request->user('pelamar')->id);
                $jumlah = Lamaran::whereNull('pelamar_id')->whereDoesntHave('karyawan')->where('kode', strtoupper(trim($data['kode'])))
                    ->where('no_hp', Lamaran::normalisasiHp($data['no_hp']))
                    ->update(['pelamar_id' => $pelamar->id]);
                if ($jumlah) {
                    foreach ($pelamar->karyawanAktifTerkait()->get() as $pegawai) {
                        KelayakanLamaran::tutupLamaranLain($pegawai);
                    }
                }

                return $jumlah;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $jumlah = 0;
        }

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Lamaran berhasil ditautkan.' : 'Lamaran tidak dapat ditautkan. Periksa kode dan nomor HP.');
    }

    public function riwayat(Request $request): View
    {
        $pelamar = $request->user('pelamar');
        $asalKaryawan = $pelamar->user?->karyawan?->lamaran_id;
        $daftar = $pelamar->lamaran()
            ->when($asalKaryawan, fn ($query) => $query->orWhere(fn ($asal) => $asal
                ->whereKey($asalKaryawan)->whereNull('pelamar_id')))
            ->with('lowongan')->latest()->orderByDesc('id')->paginate(12);

        return view('pelamar.riwayat', compact('pelamar', 'daftar'));
    }

    public function notifikasi(Request $request): View
    {
        $notifikasi = $request->user('pelamar')->notifications()->latest()->paginate(20);

        return view('pelamar.notifikasi', compact('notifikasi'));
    }

    public function bacaNotifikasi(Request $request, string $notifikasi): RedirectResponse
    {
        $request->user('pelamar')->notifications()->findOrFail($notifikasi)->markAsRead();

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function profil(Request $request): View
    {
        $pelamar = $request->user('pelamar')->loadMissing('user.karyawan');

        return view('pelamar.profil', compact('pelamar'));
    }

    public function ubahPassword(Request $request): RedirectResponse
    {
        $pelamar = $request->user('pelamar');
        $user = $pelamar->user;
        $passwordSaatIni = $user?->password ?? $pelamar->password;
        $data = $request->validate([
            'current_password' => ['bail', $passwordSaatIni ? 'required' : 'nullable', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password',
                Password::min(8)->letters()->numbers(), 'max:72',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Gunakan password teks maksimal 72 byte.');
                    }
                }],
        ]);

        if ($passwordSaatIni && ! Hash::check($data['current_password'], $passwordSaatIni)) {
            throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        if ($user) {
            $user->password = $data['password'];
            $user->must_change_password = false;
            $user->save();
            $user->tokens()->delete();
            $pelamar->setRelation('user', $user);
            $request->session()->put('pelamar.sidik', $pelamar->sidikPasswordKaryawan());
        } else {
            $pelamar->password = $data['password'];
            $pelamar->save();
        }

        return back()->with('success', 'Password berhasil diperbarui.');
    }

    public function keluar(Request $request): RedirectResponse
    {
        Auth::guard('pelamar')->logout();
        $request->session()->forget('pelamar');
        $request->session()->regenerate(true);

        return redirect()->route('beranda');
    }
}
