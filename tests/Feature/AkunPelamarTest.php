<?php

namespace Tests\Feature;

use App\Models\Lamaran;
use App\Models\Pelamar;
use App\Notifications\NotifikasiRekrutmen;
use App\Services\KaryawanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

class AkunPelamarTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_menu_pelamar_dan_tombol_cari_lowongan_saat_panel_juga_login(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Pelamar', 'email' => 'menu@example.test']);
        $this->actingAs($this->admin(), 'web')->actingAs($pelamar, 'pelamar');
        $this->get(route('pelamar.riwayat'))->assertOk()
            ->assertSee('Lamaran Saya')->assertSee('Cari Lowongan')
            ->assertDontSee('Sudah menjadi karyawan dan punya NIP?')->assertDontSee('Buat Akun Karyawan')
            ->assertSee('href="'.route('lowongan.index').'"', false)
            ->assertDontSee('Dashboard')->assertDontSee('Login Panel')
            ->assertSee('Tentang Kami')->assertSee('Cek Status')->assertSee('Lowongan Kerja')
            ->assertSee('href="'.route('beranda').'"', false)
            ->assertSee('href="'.route('pelamar.profil').'"', false)
            ->assertSee('Riwayat Lowongan')->assertSee('Logout')
            ->assertSee('aria-label="Notifikasi"', false);
        $this->get(route('lowongan.index'))->assertOk()->assertSee('Riwayat Lowongan');
    }

    public function test_pelamar_dapat_melihat_profil_dan_mengubah_password(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Akun Profil', 'email' => 'profil@example.test', 'password' => 'Awal12345']);
        $this->actingAs($pelamar, 'pelamar');

        $this->get(route('pelamar.profil'))->assertOk()->assertSee('Akun Profil')->assertSee('profil@example.test');
        $this->put(route('pelamar.password.update'), [
            'current_password' => 'Awal12345',
            'password' => 'Baru12345',
            'password_confirmation' => 'Baru12345',
        ])->assertRedirectBack()->assertSessionHas('success', 'Password berhasil diperbarui.');

        $this->assertTrue(Hash::check('Baru12345', $pelamar->fresh()->password));
        $this->post(route('pelamar.keluar'));
        $this->post(route('pelamar.login.store'), [
            'identifier' => $pelamar->email,
            'password' => 'Baru12345',
        ])->assertRedirect(route('pelamar.riwayat'));
    }

    public function test_password_pelamar_tidak_berubah_jika_password_lama_salah(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Akun Profil', 'email' => 'profil-lama@example.test', 'password' => 'Awal12345']);
        $this->actingAs($pelamar, 'pelamar');

        $this->put(route('pelamar.password.update'), [
            'current_password' => 'PasswordSalah',
            'password' => 'Baru12345',
            'password_confirmation' => 'Baru12345',
        ])->assertInvalid(['current_password' => 'Password saat ini tidak sesuai.']);

        $this->assertTrue(Hash::check('Awal12345', $pelamar->fresh()->password));
    }

    public function test_pelamar_terhubung_mengubah_password_akun_karyawan_dan_sesi_tetap_aktif(): void
    {
        $karyawan = $this->karyawan();
        $token = $karyawan->user->createToken('app');
        $pelamar = Pelamar::create(['nama' => $karyawan->nama, 'email' => $karyawan->user->email]);
        $pelamar->forceFill(['user_id' => $karyawan->user_id])->save();
        $this->post(route('pelamar.login.store'), [
            'identifier' => $karyawan->nip,
            'password' => self::PASSWORD_KARYAWAN,
        ])->assertRedirect(route('pelamar.riwayat'));

        $this->put(route('pelamar.password.update'), [
            'current_password' => self::PASSWORD_KARYAWAN,
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertRedirectBack();

        $this->assertTrue(Hash::check('PasswordBaru123', $karyawan->user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->get(route('pelamar.profil'))->assertOk();
    }

    public function test_pelamar_tanpa_password_dapat_menetapkannya_dari_profil(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Akun Google', 'email' => 'google@example.test']);
        $this->actingAs($pelamar, 'pelamar');

        $this->put(route('pelamar.password.update'), [
            'password' => 'Baru12345',
            'password_confirmation' => 'Baru12345',
        ])->assertRedirectBack();

        $this->assertTrue(Hash::check('Baru12345', $pelamar->fresh()->password));
    }

    public function test_profil_pelamar_hanya_dapat_diakses_setelah_login(): void
    {
        $this->get(route('pelamar.profil'))->assertRedirect(route('pelamar.login'));
        $this->put(route('pelamar.password.update'), [])->assertRedirect(route('pelamar.login'));
    }

    public function test_navbar_menampilkan_jumlah_notifikasi_dan_status_lolos_berwarna_hijau(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Dina', 'email' => 'dina-badge@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
            'jadwal_interview' => now()->addDay(),
        ]);
        $pelamar->notify(new NotifikasiRekrutmen('Undangan Interview', 'Silakan hadir.', [
            'lamaran_id' => $lamaran->id,
            'status' => $lamaran->statusPublik(),
            'warna' => 'green',
        ], ['database']));
        $pelamar->notify(new NotifikasiRekrutmen('Pembaruan', 'Menunggu pemeriksaan.', [
            'lamaran_id' => $lamaran->id,
            'status' => $lamaran->statusPublik(),
            'warna' => 'amber',
        ], ['database']));

        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))
            ->assertOk()
            ->assertSee('2 notifikasi belum dibaca')
            ->assertSee('bg-green-100 text-green-700')
            ->assertSee('Lolos berkas · tahap interview');
        $this->get(route('pelamar.notifikasi'))
            ->assertOk()
            ->assertSee('bg-green-100 text-green-700');
    }

    public function test_daftar_dari_lowongan_dan_riwayat_setelah_login_ulang(): void
    {
        Storage::fake('local');
        $lowongan = $this->lowongan();
        $url = route('lamaran.create', $lowongan);
        $this->get($url)->assertRedirect(route('pelamar.login'));
        $this->postJson($url, [])->assertUnauthorized();
        $data = ['nama' => 'Budi', 'email' => 'budi@example.test', 'password' => 'Rahasia123'];
        $this->post(route('pelamar.daftar'), [...$data, 'password_confirmation' => $data['password']])->assertRedirect($url);
        $this->post($url, $this->dataLamaran())->assertRedirect();
        $lamaran = Lamaran::sole();
        $this->get(route('pelamar.riwayat'))->assertSee($lamaran->kode);
        $this->post(route('pelamar.keluar'));
        $this->post(route('pelamar.login.store'), ['identifier' => $data['email'], ...$data])->assertRedirect(route('pelamar.riwayat'));
        $this->get(route('pelamar.riwayat'))->assertSee($lamaran->kode);
        $this->assertGuest('web');

        $this->actingAs(Pelamar::create(['email' => 'lain@example.test', 'nama' => 'Lain']), 'pelamar');
        $this->get(route('lamaran.berhasil', $lamaran))->assertNotFound();
        $this->get(route('pelamar.riwayat'))->assertDontSee($lamaran->kode);
        $this->post(route('status.cek'), ['kode' => $lamaran->kode, 'no_hp' => $lamaran->no_hp])->assertSessionHasErrors('kode');
        $this->post(route('pelamar.tautkan'), ['kode' => $lamaran->kode, 'no_hp' => $lamaran->no_hp])->assertSessionHas('error');
    }

    public function test_pin_lama_diganti_sekali_dan_password_baru_bisa_dipakai_di_kedua_portal(): void
    {
        $karyawan = $this->karyawan();
        $user = $karyawan->user;
        $user->update(['password' => '482913']);
        $kredensial = ['nip' => $karyawan->nip, 'password' => 'KerjaBaru123'];
        $lama = ['nip' => $karyawan->nip, 'password' => '482913'];

        $this->post(route('pelamar.login.store'), ['identifier' => $lama['nip'], ...$lama])->assertSessionHasErrors('identifier');
        $this->assertGuest('pelamar');
        $token = $this->postJson('/api/login', [...$lama, 'device_name' => 'HP'])
            ->assertOk()->assertJsonPath('must_change_password', true)->json('token');
        $header = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertForbidden();
        $this->putJson('/api/password', ['current_password' => '482913', 'password' => $kredensial['password'],
            'password_confirmation' => $kredensial['password']], $header)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', [...$lama, 'device_name' => 'HP'])->assertUnauthorized();
        $this->postJson('/api/login', [...$kredensial, 'device_name' => 'HP'])->assertOk()->assertJsonPath('must_change_password', false);

        $this->get(route('pelamar.login', ['karyawan' => 1]))->assertOk()->assertSee('Email / NIP');
        $this->post(route('pelamar.login.store'), ['identifier' => $kredensial['nip'], ...$kredensial])->assertRedirect(route('pelamar.riwayat'));
        $profil = Pelamar::sole();
        $this->assertSame($user->id, $profil->user_id);
        $this->assertNull($profil->password);
        $this->assertGuest('web');
        $this->get(route('pelamar.riwayat'))->assertOk();
        $this->post(route('pelamar.keluar'));
        $this->post(route('pelamar.login.store'), ['identifier' => $profil->email, 'password' => $kredensial['password']])->assertRedirect(route('pelamar.riwayat'));
        $this->assertAuthenticatedAs($profil, 'pelamar');

        $sementara = app(KaryawanService::class)->resetPassword($karyawan);
        $this->app['auth']->forgetGuards();
        $this->get(route('pelamar.riwayat'))->assertRedirect(route('pelamar.login'));
        $this->post(route('pelamar.login.store'), ['identifier' => $kredensial['nip'], ...$kredensial])->assertSessionHasErrors('identifier');
        $this->post(route('pelamar.login.store'), ['identifier' => $karyawan->nip, ...$kredensial, 'password' => $sementara])->assertSessionHasErrors('identifier');
        $this->assertGuest('pelamar');
    }

    public function test_email_sama_memerlukan_bukti_kedua_akun_dan_menjaga_riwayat(): void
    {
        $karyawan = $this->karyawan();
        $pelamar = Pelamar::create(['nama' => 'Akun awal', 'email' => $karyawan->user->email, 'password' => 'PelamarAwal123']);
        $lamaran = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id]);
        $pegawai = ['nip' => $karyawan->nip, 'password' => self::PASSWORD_KARYAWAN];
        $akunAwal = ['email' => $pelamar->email, 'password' => 'PelamarAwal123'];
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai['nip'], ...$pegawai])->assertSessionHasErrors('identifier');
        $this->assertGuest('pelamar');
        $this->post(route('pelamar.login.store'), ['identifier' => $akunAwal['email'], ...$akunAwal])->assertRedirect(route('pelamar.riwayat'));
        $this->get(route('pelamar.riwayat'))->assertSee('Sudah menjadi karyawan dan punya NIP?');
        $this->post(route('pelamar.hubungkan.karyawan'), [...$pegawai, 'password' => 'Salah123'])->assertSessionHasErrors('nip');
        $this->assertNull($pelamar->fresh()->user_id);
        $this->post(route('pelamar.hubungkan.karyawan'), $pegawai)->assertRedirect(route('pelamar.riwayat'));
        $this->get(route('pelamar.riwayat'))->assertSee($lamaran->kode);
        $this->post(route('pelamar.keluar'));
        $this->post(route('pelamar.login.store'), ['identifier' => $akunAwal['email'], ...$akunAwal])->assertSessionHasErrors('identifier');
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai['nip'], ...$pegawai])->assertRedirect(route('pelamar.riwayat'));
        $this->assertAuthenticatedAs($pelamar, 'pelamar');
        $this->assertSame(1, Pelamar::count());
        app(KaryawanService::class)->setAktif($karyawan, false);
        $this->app['auth']->forgetGuards();
        $this->get(route('pelamar.riwayat'))->assertOk()->assertSee('Cari Lowongan');
        $this->post(route('pelamar.keluar'));
        $this->post(route('pelamar.login.store'), ['identifier' => $pelamar->email, ...$pegawai])->assertRedirect(route('pelamar.riwayat'));
        $this->assertAuthenticatedAs($pelamar, 'pelamar');
    }

    public function test_password_diubah_di_absen_langsung_berlaku_untuk_profil_google_yang_ditautkan(): void
    {
        $karyawan = $this->karyawan();
        $pelamar = Pelamar::create(['nama' => 'Akun Google', 'email' => 'pribadi@example.test']);
        $pelamar->forceFill(['google_id' => 'google-sub-asli'])->save();
        $pegawai = ['nip' => $karyawan->nip, 'password' => self::PASSWORD_KARYAWAN];
        $this->actingAs($pelamar, 'pelamar')->post(route('pelamar.hubungkan.karyawan'), $pegawai)->assertRedirect(route('pelamar.riwayat'));
        $this->assertSame('google-sub-asli', $pelamar->fresh()->google_id);
        $token = $this->postJson('/api/login', [...$pegawai, 'device_name' => 'HP'])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/password', ['current_password' => self::PASSWORD_KARYAWAN,
            'password' => 'PasswordKedua123', 'password_confirmation' => 'PasswordKedua123'],
            ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get(route('pelamar.riwayat'))->assertRedirect(route('pelamar.login'));
        $this->post(route('pelamar.login.store'), ['identifier' => $pelamar->email, 'password' => self::PASSWORD_KARYAWAN])->assertSessionHasErrors('identifier');
        $this->post(route('pelamar.login.store'), ['identifier' => $pelamar->email, 'password' => 'PasswordKedua123'])->assertRedirect(route('pelamar.riwayat'));
        $this->assertAuthenticatedAs($pelamar, 'pelamar');
        $this->assertGuest('web');
    }

    public function test_login_nip_menampilkan_lamaran_asal_lama_dan_mempertahankannya_saat_bergabung_kembali(): void
    {
        $asal = $this->lamaran($this->lowongan(), ['status' => 'diterima']);
        $pegawai = $this->karyawan(['lamaran_id' => $asal->id, 'nik' => $asal->nik]);
        $asing = $this->lamaran($this->lowongan(), ['nik' => $asal->nik, 'no_hp' => $asal->no_hp]);
        $bukti = ['kode' => $asal->kode, 'no_hp' => $asal->no_hp];
        $this->post(route('status.cek'), $bukti)->assertSessionHasErrors('kode');
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai->nip, 'password' => self::PASSWORD_KARYAWAN])
            ->assertRedirect(route('pelamar.riwayat'));
        $this->get(route('pelamar.riwayat'))->assertOk()->assertSee($asal->kode)->assertDontSee($asing->kode);
        $pelamar = Pelamar::sole();
        app(KaryawanService::class)->setAktif($pegawai, false);
        $baru = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id, 'nik' => $pegawai->nik,
            'status' => 'diterima', 'mulai_kerja' => now()->addWeek()]);
        $this->post(route('pelamar.aktivasi', $baru), ['bersedia' => 1])->assertSessionHas('success');
        $this->assertSame('diterima', $baru->fresh()->status->value);
        $this->get(route('pelamar.riwayat'))->assertSee($asal->kode)->assertSee($baru->kode);
        $this->post(route('pelamar.keluar'));
        $lain = Pelamar::create(['nama' => 'Lain', 'email' => 'pemilik-lain@example.test']);
        $this->actingAs($lain, 'pelamar')->post(route('pelamar.tautkan'), $bukti)->assertSessionHas('error');
        $this->get(route('pelamar.riwayat'))->assertDontSee($asal->kode);
        $this->assertNull($asal->fresh()->pelamar_id);
    }

    public function test_riwayat_asal_tidak_mengambil_lamaran_dari_pemilik_lain(): void
    {
        $pemilik = Pelamar::create(['nama' => 'Pemilik', 'email' => 'asal@example.test']);
        $asal = $this->lamaran($this->lowongan(), ['pelamar_id' => $pemilik->id]);
        $pegawai = $this->karyawan(['lamaran_id' => $asal->id]);
        $profil = Pelamar::create(['nama' => 'Pegawai', 'email' => $pegawai->user->email]);
        $profil->forceFill(['user_id' => $pegawai->user_id])->save();
        $this->post(route('pelamar.login.store'), ['identifier' => $profil->email, 'password' => self::PASSWORD_KARYAWAN])
            ->assertRedirect(route('pelamar.riwayat'));
        $this->get(route('pelamar.riwayat'))->assertOk()->assertDontSee($asal->kode);
    }

    public function test_lamaran_lama_harus_dibuktikan_sebelum_ditautkan(): void
    {
        $lama = $this->lamaran($this->lowongan());
        $pelamar = Pelamar::create(['nama' => 'Pelamar', 'email' => $lama->email]);
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))->assertDontSee($lama->kode);
        $this->post(route('pelamar.tautkan'), ['kode' => $lama->kode, 'no_hp' => '000'])->assertSessionHas('error');
        $this->post(route('pelamar.tautkan'), ['kode' => $lama->kode, 'no_hp' => $lama->no_hp])->assertSessionHas('success');
        $this->get(route('pelamar.riwayat'))->assertSee($lama->kode);
    }

    public function test_google_baru_memerlukan_email_terverifikasi_dan_kembali_ke_lowongan(): void
    {
        config(['services.google' => ['client_id' => 'test', 'client_secret' => 'test', 'redirect' => route('pelamar.google.callback')]]);
        $profil = ['sub' => 'sub-baru', 'email' => 'baru@example.test', 'name' => 'Baru'];
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'uji']),
            'openidconnect.googleapis.com/*' => Http::sequence()->push($profil + ['email_verified' => false])
                ->push($profil + ['email_verified' => true]),
        ]);
        $url = route('lamaran.create', $this->lowongan());
        $this->get($url)->assertRedirect(route('pelamar.login'));
        $this->get(route('pelamar.google'));
        $this->get(route('pelamar.google.callback', ['code' => 'uji', 'state' => session('pelamar.google.state')]))->assertSessionHas('error');
        $this->assertGuest('pelamar');
        $this->get(route('pelamar.google'));
        $this->get(route('pelamar.google.callback', ['code' => 'uji', 'state' => session('pelamar.google.state')]))->assertRedirect($url);
        $this->assertAuthenticatedAs(Pelamar::sole(), 'pelamar');
        $this->assertGuest('web');
    }

    public function test_google_memeriksa_state_dan_kepemilikan_akun_sebelum_menautkan(): void
    {
        config(['services.google' => ['client_id' => 'test', 'client_secret' => 'test', 'redirect' => route('pelamar.google.callback')]]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'uji']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => 'google-uji', 'email' => 'akun@example.test', 'email_verified' => true]),
        ]);
        $pelamar = Pelamar::create(['nama' => 'Akun', 'email' => 'akun@example.test', 'password' => 'Rahasia123']);
        $callback = fn ($state) => $this->get(route('pelamar.google.callback', ['code' => 'uji', 'state' => $state]));
        $start = function () {
            $this->get(route('pelamar.google'))->assertRedirectContains('accounts.google.com');

            return session('pelamar.google.state');
        };
        $start();
        $callback('salah')->assertSessionHas('error');
        Http::assertNothingSent();
        $callback($start())->assertSessionHas('error');
        $this->assertGuest('pelamar');
        $this->actingAs($pelamar, 'pelamar');
        $callback($start())->assertSessionHas('success');
        $this->assertSame('google-uji', $pelamar->fresh()->google_id);
        $this->post(route('pelamar.keluar'));
        $callback($start())->assertRedirect(route('pelamar.riwayat'));
        $this->assertAuthenticatedAs($pelamar, 'pelamar');
    }
}
