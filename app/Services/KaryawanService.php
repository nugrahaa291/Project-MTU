<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\RekrutmenException;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KaryawanService
{
    /**
     * Membuat akun login (User) + data Karyawan sekaligus.
     * Dibungkus transaksi: kalau salah satu gagal, dua-duanya dibatalkan.
     *
     * @param  array{nama:string,email:string,nik:string,no_hp:string,alamat?:?string,jabatan_id:int,tanggal_masuk:string,lamaran_id?:?int,nip?:?string}  $data
     * @return array{0: Karyawan, 1: string} [karyawan, passwordSementara]
     */
    public function buat(array $data): array
    {
        $nipManual = isset($data['nip']) ? trim((string) $data['nip']) : '';
        if ($nipManual !== '' && Karyawan::where('nip', $nipManual)->exists()) {
            throw new RekrutmenException('NIP '.$nipManual.' sudah dipakai karyawan lain.');
        }

        return DB::transaction(function () use ($data, $nipManual) {
            KelayakanLamaran::kunciNik($data['nik']);
            if (Karyawan::where('nik', $data['nik'])->exists()) {
                throw new RekrutmenException('NIK '.$data['nik'].' sudah terdaftar sebagai karyawan.');
            }

            // Karyawan login dengan NIP + password. Password sementara wajib diganti saat login pertama.
            $passwordSementara = self::passwordSementara();

            $user = new User([
                'name' => $data['nama'],
                'email' => $data['email'],
                'password' => $passwordSementara, // di-hash otomatis oleh cast 'hashed'
            ]);
            // Kolom sensitif diisi lewat forceFill dari kode kita, bukan dari input pengguna
            $user->forceFill([
                'role' => Role::Karyawan,
                'is_active' => true,
                'must_change_password' => true,
            ])->save();

            $karyawan = Karyawan::create([
                'user_id' => $user->id,
                'lamaran_id' => $data['lamaran_id'] ?? null,
                'jabatan_id' => $data['jabatan_id'],
                'nik' => $data['nik'],
                'nama' => $data['nama'],
                'no_hp' => $data['no_hp'],
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $data['tanggal_masuk'],
                'aktif' => true,
            ]);

            // NIP yang diisi HRD dipakai apa adanya; bila kosong dibuat otomatis (tahun+bulan+nomor urut)
            $karyawan->update([
                'nip' => $nipManual !== '' ? $nipManual
                    : now()->format('ym').str_pad((string) $karyawan->id, 4, '0', STR_PAD_LEFT),
            ]);

            KelayakanLamaran::tutupLamaranLain($karyawan);

            return [$karyawan, $passwordSementara];
        }, 3);
    }

    /** Jembatan Lamaran (Hired) -> Karyawan. */
    public function buatDariLamaran(Lamaran $lamaran, string $email, string $tanggalMasuk): array
    {
        $lamaran->loadMissing('lowongan');

        return $this->buat([
            'nama' => $lamaran->nama,
            'email' => $email,
            'nik' => $lamaran->nik,
            'no_hp' => $lamaran->no_hp,
            'alamat' => $lamaran->alamat,
            'jabatan_id' => $lamaran->lowongan->jabatan_id,
            'tanggal_masuk' => $tanggalMasuk,
            'lamaran_id' => $lamaran->id,
        ]);
    }

    /** Membuat password sementara baru (misalnya karyawan lupa password). */
    public function resetPassword(Karyawan $karyawan): string
    {
        $password = self::passwordSementara();

        $user = $karyawan->user;
        $user->password = $password;
        $user->forceFill(['must_change_password' => true])->save();

        // Cabut semua token API: perangkat lama harus login ulang
        $user->tokens()->delete();

        return $password;
    }

    /** Mengubah status kerja dan akses absensi. Akses akun dikelola terpisah oleh Admin. */
    public function setAktif(Karyawan $karyawan, bool $aktif): void
    {
        DB::transaction(function () use ($karyawan, $aktif) {
            KelayakanLamaran::kunciNik($karyawan->nik);
            $karyawan->update([
                'aktif' => $aktif,
                'tanggal_keluar' => $aktif ? null : ($karyawan->tanggal_keluar ?? today()),
            ]);

            if ($aktif) {
                KelayakanLamaran::tutupLamaranLain($karyawan);
            } else {
                $karyawan->user->tokens()->delete(); // putus akses mobile seketika
            }
        });
    }

    public static function passwordSementara(): string
    {
        return Str::password(16, symbols: false);
    }
}
