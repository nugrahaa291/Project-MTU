<?php

namespace Tests\Feature;

use App\Enums\StatusLamaran;
use App\Models\Lamaran;
use App\Models\Pelamar;
use App\Services\KaryawanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

class KelayakanLamaranTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_aktivasi_menutup_lamaran_lain_melepas_kuota_dan_memblokir_form_lama(): void
    {
        Storage::fake('local');
        $pelamar = Pelamar::create(['nama' => 'Ana', 'email' => 'ana@example.test', 'password' => 'Awal12345']);
        $data = ['pelamar_id' => $pelamar->id, 'nik' => '1234567890123456'];
        $diterima = ['status' => 'diterima', 'mulai_kerja' => now()->addWeek()];
        $utama = $this->lamaran($this->lowongan(), [...$data, ...$diterima]);
        $penuh = $this->lowongan(['kuota' => 1]);
        $cadangan = $this->lamaran($penuh, [...$data, ...$diterima, 'catatan' => 'Keputusan HRD semula']);
        $seleksi = $this->lamaran($this->lowongan(), [...$data, 'status' => 'seleksi']);
        $lolosInterview = $this->lamaran($this->lowongan(), [...$data, 'status' => 'lolos_interview']);
        $diajukan = $this->lamaran($this->lowongan(), $data);
        $riwayat = $this->lamaran($this->lowongan(), [...$data, 'status' => 'ditolak']);
        $lain = $this->lamaran($penuh);
        $baru = $this->lowongan();
        $url = route('lamaran.create', $baru);
        $this->post(route('pelamar.login.store'), ['identifier' => $pelamar->email, 'password' => 'Awal12345'])->assertRedirect(route('pelamar.riwayat'));
        $this->get($url)->assertOk();
        $this->assertSame(0, $penuh->sisaKuota());
        $this->post(route('pelamar.aktivasi', $utama), ['bersedia' => 1])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        $this->get(route('pelamar.riwayat'))->assertOk()->assertSee('Masuk ke Portal Karyawan')
            ->assertDontSee('Cari Lowongan')->assertSee($riwayat->kode)->assertSee('Ditutup otomatis');
        $this->get(route('lowongan.show', $baru))->assertDontSee('Lamar Sekarang');
        $this->get($url)->assertRedirect(route('pelamar.riwayat'));
        $this->postJson($url, [])->assertForbidden();
        $this->assertSame(7, Lamaran::count());
        $this->assertSame(1, $penuh->sisaKuota());
        foreach ([$cadangan, $seleksi, $lolosInterview, $diajukan] as $ditutup) {
            $this->assertSame(StatusLamaran::Ditutup, $ditutup->fresh()->status);
            $this->assertSame($ditutup->status->value, $ditutup->fresh()->status_sebelum_ditutup);
        }
        $this->assertSame('Keputusan HRD semula', $cadangan->fresh()->catatan);
        $this->assertSame(StatusLamaran::Diterima, $utama->fresh()->status);
        $this->assertSame(StatusLamaran::Ditolak, $riwayat->fresh()->status);
        $this->assertSame(StatusLamaran::Diajukan, $lain->fresh()->status);
        $this->post(route('pelamar.aktivasi', $cadangan), ['bersedia' => 1])->assertSessionHas('error');
    }

    public function test_blokir_akun_tidak_mengakhiri_masa_kerja_dan_nik_aktif_ditolak_dari_akun_lain(): void
    {
        $disk = Storage::fake('local');
        $pegawai = $this->karyawan();
        $this->actingAs($this->admin())->post(route('admin.users.toggle-status', $pegawai->user))->assertSessionHas('success');
        $this->assertFalse($pegawai->user->fresh()->is_active);
        $this->assertTrue($pegawai->fresh()->aktif);
        $this->assertNull($pegawai->fresh()->tanggal_keluar);
        $lain = Pelamar::create(['nama' => 'Lain', 'email' => 'lain@example.test']);
        $url = route('lamaran.store', $this->lowongan());
        $this->actingAs($lain, 'pelamar')->post($url, $this->dataLamaran(['nik' => $pegawai->nik]))->assertSessionHasErrors('nik');
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('lamaran', 0);
    }

    public function test_migrasi_menutup_lamaran_lama_dan_dapat_memulihkan_status_awal(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Lama', 'email' => 'lama@example.test']);
        $asal = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id, 'status' => 'diterima']);
        $pegawai = $this->karyawan(['lamaran_id' => $asal->id, 'nik' => $asal->nik]);
        $pending = $this->lamaran($this->lowongan(), ['nik' => $pegawai->nik, 'status' => 'diterima',
            'mulai_kerja' => now()->addWeek(), 'catatan' => 'Lolos interview']);
        $lain = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id]);
        $migration = require database_path('migrations/2026_11_29_000001_batasi_lamaran_karyawan_aktif.php');
        $migration->down();
        $migration->up();
        $this->assertSame(StatusLamaran::Diterima, $asal->fresh()->status);
        $this->assertSame(StatusLamaran::Ditutup, $pending->fresh()->status);
        $this->assertSame(StatusLamaran::Ditutup, $lain->fresh()->status);
        $this->assertTrue($pelamar->karyawanAktif());
        $migration->down();
        $this->assertSame(StatusLamaran::Diterima, $pending->fresh()->status);
        $this->assertSame('Lolos interview', $pending->fresh()->catatan);
        $this->assertSame(StatusLamaran::Diajukan, $lain->fresh()->status);
        $migration->up();
    }

    public function test_mantan_bisa_memperbarui_password_dan_melamar_tanpa_akses_absensi(): void
    {
        Storage::fake('local');
        $pegawai = $this->karyawan(wajibGantiPassword: true);
        app(KaryawanService::class)->setAktif($pegawai, false);
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai->nip, 'password' => self::PASSWORD_KARYAWAN])
            ->assertRedirect(route('pelamar.password-mantan'));
        $this->get(route('pelamar.password-mantan'))->assertSee('Perbarui password pelamar');
        $this->post(route('pelamar.password-mantan.update'), ['nip' => $pegawai->nip, 'current_password' => self::PASSWORD_KARYAWAN,
            'password' => 'NewPass801', 'password_confirmation' => 'NewPass801'])->assertRedirect(route('pelamar.login'));
        $this->postJson('/api/login', ['nip' => $pegawai->nip, 'password' => 'NewPass801', 'device_name' => 'HP'])->assertUnauthorized();
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai->nip, 'password' => 'NewPass801'])->assertRedirect(route('pelamar.riwayat'));
        $url = route('lamaran.store', $this->lowongan());
        $this->post($url, $this->dataLamaran(['nik' => $pegawai->nik]))->assertSessionHasNoErrors();
        $this->assertSame($pegawai->nik, Lamaran::sole()->nik);
    }
}
