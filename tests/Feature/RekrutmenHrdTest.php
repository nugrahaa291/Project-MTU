<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusLamaran;
use App\Models\Karyawan;
use App\Models\Pelamar;
use App\Models\User;
use App\Notifications\NotifikasiRekrutmen;
use App\Services\KaryawanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

class RekrutmenHrdTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function berkasValid(): array
    {
        $disk = Storage::fake('local');
        foreach (['x/cv.pdf', 'x/f.png', 'x/k.png'] as $path) {
            $disk->put($path, 'berkas uji');
        }

        return [
            'verifikasi' => ['cv' => 'valid', 'ktp' => 'valid', 'pas_foto' => 'valid'],
            'alasan_seleksi' => 'Pengalaman sesuai persyaratan dan didukung CV.',
        ];
    }

    private function penerimaan(): array
    {
        return ['mulai_kerja' => now()->addWeek()->format('Y-m-d H:i'), 'lokasi_kerja' => 'Kantor', 'kontak_kerja' => 'Admin', 'catatan' => 'Berkas lengkap dan memenuhi kualifikasi.'];
    }

    private function hadir($lamaran, string $role): void
    {
        $this->post(route($role.'.interview.jadwal', $lamaran), ['jadwal_interview' => now()->addHour()->format('Y-m-d\TH:i'), 'lokasi_interview' => 'Kantor', 'kontak_interview' => 'Admin'])->assertSessionHas('success');
        $this->travel(2)->hours();
        $this->post(route($role.'.interview.kehadiran', $lamaran), ['kehadiran' => 'hadir'])->assertSessionHas('success');
    }

    private function penilaian(): array
    {
        return ['lolos_interview' => '1'];
    }

    public function test_tamu_dan_karyawan_tidak_bisa_membuka_area_hrd(): void
    {
        $lamaran = $this->lamaran($this->lowongan());

        $this->get('/hrd')->assertRedirect('/login');
        $this->get(route('hrd.seleksi.index'))->assertRedirect('/login');
        $this->post(route('hrd.lamaran.terima', $lamaran))->assertRedirect('/login');
        $this->post(route('hrd.interview.tolak', $lamaran))->assertRedirect('/login');

        $karyawan = $this->karyawan();
        $this->actingAs($karyawan->user)->get('/hrd')->assertForbidden();
        $this->actingAs($karyawan->user)->get(route('hrd.seleksi.index'))->assertForbidden();
        $this->actingAs($karyawan->user)->post(route('hrd.interview.tolak', $lamaran))->assertForbidden();
        $this->assertSame(StatusLamaran::Diajukan, $lamaran->fresh()->status);
    }

    public function test_halaman_seleksi_memisahkan_lamaran_menurut_tahapnya(): void
    {
        $hrd = $this->hrd();
        $lowongan = $this->lowongan();
        $lamaranMasuk = $this->lamaran($lowongan);
        $interview = $this->lamaran($lowongan, ['status' => 'seleksi', 'lolos_berkas_pada' => now()]);
        $lolosInterview = $this->lamaran($lowongan, [
            'status' => 'lolos_interview',
            'lolos_berkas_pada' => now(),
            'dinilai_pada' => now(),
        ]);
        $riwayat = $this->lamaran($lowongan, ['status' => 'gagal_pemberkasan']);

        foreach ([
            'lamaran' => [[$lamaranMasuk], [$interview, $lolosInterview, $riwayat]],
            'interview' => [[$interview, $lolosInterview], [$lamaranMasuk, $riwayat]],
            'riwayat' => [$riwayat, [$lamaranMasuk, $interview, $lolosInterview]],
        ] as $tab => [$terlihat, $tidakTerlihat]) {
            $response = $this->actingAs($hrd)->get(route('hrd.seleksi.index', ['tab' => $tab]));
            $response->assertOk();
            foreach (is_array($terlihat) ? $terlihat : [$terlihat] as $lamaranTerlihat) {
                $response->assertSee($lamaranTerlihat->kode);
            }

            foreach ($tidakTerlihat as $lamaranLain) {
                $response->assertDontSee($lamaranLain->kode);
            }
        }

        $this->get(route('hrd.seleksi.index', ['tab' => 'lamaran', 'status' => 'diajukan']))
            ->assertSee($lamaranMasuk->kode)
            ->assertSee('Tinjau')
            ->assertDontSee($interview->kode);
        $this->get(route('hrd.lamaran.show', $lamaranMasuk))
            ->assertSee('Pemeriksaan kualifikasi dan berkas')
            ->assertSee('data-berkas-check', false)
            ->assertSee('data-autosave-pemeriksaan', false)
            ->assertSee('Catatan seleksi berkas')
            ->assertSee(route('hrd.lamaran.dokumen', [$lamaranMasuk, 'cv']));
    }

    public function test_alur_lengkap_diajukan_seleksi_diterima_membuat_akun_karyawan(): void
    {
        $hrd = $this->hrd();
        $lowongan = $this->lowongan();
        $pelamar = Pelamar::create(['nama' => 'Dewi Lestari', 'email' => 'dewi@example.com']);
        $lamaran = $this->lamaran($lowongan, ['pelamar_id' => $pelamar->id, 'nama' => $pelamar->nama, 'email' => $pelamar->email]);

        // Langsung terima dari "diajukan" ditolak: harus lewat seleksi dulu
        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $lamaran), [
            ...$this->penerimaan(),
        ])->assertSessionHas('error');
        $this->assertSame(0, Karyawan::count());

        $this->post('/hrd/lamaran/'.$lamaran->id.'/tolak')->assertNotFound();
        $this->get(route('hrd.lamaran.show', $lamaran))
            ->assertSee('data-autosave-pemeriksaan', false)
            ->assertDontSee('Simpan pemeriksaan');
        $this->actingAs($hrd)->post(route('hrd.lamaran.proses', $lamaran), $this->berkasValid())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::Seleksi, $lamaran->fresh()->status);

        $this->get(route('hrd.interview.index'))->assertOk()->assertSee($lamaran->kode);
        $this->get(route('hrd.lamaran.show', $lamaran))->assertOk()->assertSee('Kirim Undangan')->assertDontSee('Terima Pelamar');
        $this->hadir($lamaran, 'hrd');
        $this->post(route('hrd.interview.store', $lamaran), $this->penilaian())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::LolosInterview, $lamaran->fresh()->status);
        $this->get(route('hrd.interview.index', ['tahap' => 'dinilai']))->assertOk()->assertSee($lamaran->kode);
        $this->get(route('hrd.seleksi.index', ['tab' => 'interview']))
            ->assertOk()
            ->assertSee($lamaran->kode)
            ->assertDontSee('Keputusan Pemberkasan');
        $this->assertSame(0, Karyawan::count());
        $this->get(route('hrd.lamaran.show', $lamaran))->assertOk()->assertSee('Terima Pelamar');

        $response = $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $lamaran), [
            ...$this->penerimaan(), 'lokasi_seragam' => 'Ruang administrasi',
        ]);

        $response->assertSessionHas('success');
        $this->assertSame(0, Karyawan::count());
        $this->get(route('hrd.lamaran.show', $lamaran))
            ->assertDontSee('Terima Pelamar')
            ->assertDontSee('Tolak Lamaran');
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))
            ->assertSee('Buat Akun Karyawan')
            ->assertDontSee('Ruang administrasi')
            ->assertDontSee('Pengambilan seragam')
            ->assertSee('name="bersedia"', false)
            ->assertSee('data-persetujuan-aktivasi-submit disabled', false);
        $aktivasi = ['bersedia' => 1, 'password' => 'TestKerja123', 'password_confirmation' => 'TestKerja123'];
        $this->post(route('pelamar.aktivasi', $lamaran), $aktivasi)->assertSessionHas('success');
        $this->post(route('pelamar.aktivasi', $lamaran), $aktivasi)->assertSessionHas('success');
        $karyawan = Karyawan::with('user')->sole();

        $this->assertSame(StatusLamaran::Diterima, $lamaran->fresh()->status);
        $this->assertSame($hrd->id, $lamaran->fresh()->diperiksa_oleh);
        $this->assertSame($hrd->id, $lamaran->fresh()->dinilai_oleh);
        $this->assertSame($hrd->id, $lamaran->fresh()->diputuskan_oleh);
        $this->assertSame($lamaran->id, $karyawan->lamaran_id);
        $this->assertSame($karyawan->id, $pelamar->lamaran()->sole()->karyawan->id);
        $this->assertSame($lowongan->jabatan_id, $karyawan->jabatan_id); // jabatan ikut lowongan
        $this->assertSame('Dewi Lestari', $karyawan->nama);
        $this->assertSame($lamaran->nik, $karyawan->nik);
        $this->assertNotNull($karyawan->nip);

        $user = $karyawan->user;
        $this->assertSame(Role::Karyawan, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);
        $this->assertSame('dewi@example.com', $user->email);

        $this->assertTrue(Hash::check('TestKerja123', $user->password));
        $this->postJson('/api/login', ['nip' => $karyawan->nip, 'password' => 'TestKerja123', 'device_name' => 'Uji absensi'])
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_keputusan_lanjutan_untuk_lamaran_yang_dinilai_sebelum_pembaruan(): void
    {
        $review = ['status' => 'seleksi', 'lolos_berkas_pada' => now(), 'dinilai_pada' => now(), 'kehadiran' => 'hadir'];
        $lowongan = $this->lowongan();
        $lanjut = $this->lamaran($lowongan, [...$review, 'rekomendasi_interview' => 'lanjut']);
        $tidakLanjut = $this->lamaran($lowongan, [...$review, 'rekomendasi_interview' => 'tidak_lanjut']);
        $this->actingAs($this->admin());

        $this->get(route('admin.seleksi.index', ['tab' => 'interview']))->assertOk()->assertSee($lanjut->kode)->assertSee($tidakLanjut->kode);
        $this->post(route('admin.lamaran.terima', $lanjut), array_diff_key($this->penerimaan(), ['catatan' => true]))
            ->assertSessionHasErrors('catatan');
        $this->post(route('admin.lamaran.terima', $lanjut), $this->penerimaan())->assertSessionHas('success');
        $this->post(route('admin.interview.tolak', $tidakLanjut))->assertSessionHas('success');
        $this->assertSame(StatusLamaran::Diterima, $lanjut->fresh()->status);
        $this->assertSame(StatusLamaran::TidakLolosInterview, $tidakLanjut->fresh()->status);
    }

    public function test_kuota_tidak_bisa_dilampaui(): void
    {
        $hrd = $this->hrd();
        $lowongan = $this->lowongan(['kuota' => 1]);
        $a = $this->lamaran($lowongan, ['status' => 'seleksi', 'email' => 'a@example.com']);
        $b = $this->lamaran($lowongan, ['status' => 'seleksi', 'email' => 'b@example.com']);

        foreach ([$a, $b] as $lamaran) {
            $this->actingAs($hrd)->post(route('hrd.lamaran.proses', $lamaran), $this->berkasValid())->assertSessionHas('success');
            $this->hadir($lamaran, 'hrd');
            $this->post(route('hrd.interview.store', $lamaran), $this->penilaian())->assertSessionHas('success');
        }
        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $a), $this->penerimaan());
        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $b), $this->penerimaan())
            ->assertSessionHas('error');

        $this->assertSame(0, Karyawan::count());
        $this->assertSame(StatusLamaran::LolosInterview, $b->fresh()->status);
        $this->assertSame(0, User::where('email', 'b@example.com')->count());
        $this->assertTrue($lowongan->fresh()->isPenuh());
    }

    public function test_lamaran_lolos_pemberkasan_lama_tetap_dapat_diterima(): void
    {
        $hrd = $this->hrd();
        $lamaran = $this->lamaran($this->lowongan(), [
            'status' => 'lolos_pemberkasan',
            'dinilai_pada' => now(),
            'diputuskan_pada' => now(),
            'rekomendasi_interview' => 'lanjut',
        ]);

        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $lamaran), $this->penerimaan())
            ->assertSessionHas('success');

        $this->assertSame(StatusLamaran::Diterima, $lamaran->fresh()->status);
    }

    public function test_jadwal_masuk_wajib_diisi_sebelum_menerima(): void
    {
        $hrd = $this->hrd();
        $lamaran = $this->lamaran($this->lowongan(), ['status' => 'seleksi']);

        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $lamaran), [])
            ->assertSessionHasErrors('mulai_kerja');

        $this->assertSame(0, Karyawan::count());
        $this->assertSame(StatusLamaran::Seleksi, $lamaran->fresh()->status);
    }

    public function test_status_akhir_tidak_bisa_diubah_lagi(): void
    {
        $hrd = $this->hrd();
        $lowongan = $this->lowongan();
        $ditolak = $this->lamaran($lowongan, ['status' => 'ditolak']);
        $diterima = $this->lamaran($lowongan, ['status' => 'diterima']);

        $this->actingAs($hrd)->post(route('hrd.lamaran.proses', $ditolak), $this->berkasValid())->assertSessionHas('error');
        $this->actingAs($hrd)->post(route('hrd.interview.tolak', $diterima))->assertSessionHas('error');
        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $ditolak), $this->penerimaan())
            ->assertSessionHas('error');

        $this->assertSame(StatusLamaran::Ditolak, $ditolak->fresh()->status);
        $this->assertSame(StatusLamaran::Diterima, $diterima->fresh()->status);
    }

    public function test_alasan_berkas_dan_hasil_interview_wajib_sebelum_keputusan(): void
    {
        $lamaran = $this->lamaran($this->lowongan(), ['status' => 'seleksi']);
        $this->actingAs($this->admin());
        $berkas = $this->berkasValid();
        $terima = $this->penerimaan();
        $this->post(route('admin.interview.store', $lamaran))->assertSessionHasErrors('lolos_interview');
        $this->post(route('admin.lamaran.terima', $lamaran), $terima)->assertSessionHas('error');
        $this->post(route('admin.lamaran.proses', $lamaran), [...$berkas, 'alasan_seleksi' => '   '])->assertSessionHasErrors('alasan_seleksi');
        $parsial = ['verifikasi' => [], 'alasan_seleksi' => 'Periksa ulang scan KTP.'];
        $this->postJson(route('admin.lamaran.berkas', $lamaran), [
            'dokumen' => 'ktp',
            'sesuai' => false,
            'alasan_seleksi' => $parsial['alasan_seleksi'],
        ])->assertOk();
        $this->post(route('admin.lamaran.proses', $lamaran), $parsial)->assertSessionHas('error');
        $this->assertNull($lamaran->fresh()->lolos_berkas_pada);
        $this->assertSame('belum', $lamaran->fresh()->verifikasi_berkas['ktp']);
        Storage::disk('local')->delete('x/k.png');
        $this->post(route('admin.lamaran.proses', $lamaran), $berkas)->assertSessionHas('error');
        Storage::disk('local')->put('x/k.png', 'berkas');
        $this->post(route('admin.lamaran.proses', $lamaran), $berkas)->assertSessionHas('success');
        $this->assertSame('green', $lamaran->fresh()->warnaPublik());
        $this->get(route('admin.lamaran.show', $lamaran))
            ->assertSee('Pemeriksaan Berkas Lamaran Sudah Selesai')
            ->assertDontSee('Lanjut Interview');
        $this->post(route('admin.lamaran.terima', $lamaran), $terima)->assertSessionHas('error');
        $this->post(route('admin.lamaran.proses', $lamaran), $berkas)->assertSessionHas('error');
        $this->postJson(route('admin.lamaran.berkas', $lamaran), ['dokumen' => 'cv', 'sesuai' => false])->assertStatus(409);
        $this->assertSame(StatusLamaran::Seleksi, $lamaran->fresh()->status);
        $this->post(route('admin.interview.store', $lamaran))->assertSessionHasErrors('lolos_interview');
        $this->hadir($lamaran, 'admin');
        $this->post(route('admin.interview.store', $lamaran))->assertSessionHasErrors('lolos_interview');
        $this->post(route('admin.interview.store', $lamaran), $this->penilaian())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::LolosInterview, $lamaran->fresh()->status);
        $this->post(route('admin.interview.store', $lamaran), $this->penilaian())->assertSessionHas('error');
        $this->post(route('admin.lamaran.terima', $lamaran), $terima)->assertSessionHas('success');
        $this->assertSame(StatusLamaran::Diterima, $lamaran->fresh()->status);
        $this->post(route('admin.interview.tolak', $lamaran))->assertSessionHas('error');
        $this->assertSame(0, Karyawan::count());
        $this->get(route('admin.seleksi.index', ['tab' => 'riwayat']))->assertOk()->assertSee($lamaran->kode);
        $this->post(route('status.cek'), ['kode' => $lamaran->kode, 'no_hp' => $lamaran->no_hp])
            ->assertOk()->assertSee('Lolos Seleksi')->assertDontSee($berkas['alasan_seleksi']);
    }

    public function test_pelamar_tidak_mengonfirmasi_kehadiran_dan_status_absen_masuk_riwayat(): void
    {
        $hrd = $this->hrd();
        $pelamar = Pelamar::create(['nama' => 'Rani', 'email' => 'rani@example.test']);
        $lain = Pelamar::create(['nama' => 'Ali', 'email' => 'ali@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id, 'status' => 'seleksi', 'lolos_berkas_pada' => now()]);
        $jadwal = ['jadwal_interview' => now()->addDay()->format('Y-m-d H:i'), 'lokasi_interview' => 'Kantor Karawang', 'kontak_interview' => '0812345678 (Admin)'];
        Notification::fake([NotifikasiRekrutmen::class]);
        $this->actingAs($hrd)->post(route('hrd.interview.jadwal', $lamaran), $jadwal)->assertSessionHas('success');
        $this->post(route('hrd.interview.kehadiran', $lamaran), ['kehadiran' => 'hadir'])->assertSessionHas('error');
        $this->actingAs($lain, 'pelamar')->post('/pelamar/lamaran/'.$lamaran->id.'/konfirmasi')->assertNotFound();
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))
            ->assertSee($jadwal['lokasi_interview'])->assertDontSee('Konfirmasi Kehadiran');
        $this->assertNull($lamaran->fresh()->konfirmasi_pada);
        $this->assertNull($lamaran->fresh()->kehadiran);
        $this->travel(2)->days();
        $this->actingAs($hrd)->post(route('hrd.interview.kehadiran', $lamaran), ['kehadiran' => 'absen'])->assertSessionHas('success');
        $this->post(route('hrd.interview.store', $lamaran), $this->penilaian())->assertSessionHas('error');
        $this->post(route('hrd.interview.tolak', $lamaran))->assertSessionHas('error');
        $this->assertSame(StatusLamaran::TidakLolosInterview, $lamaran->fresh()->status);
        $this->get(route('hrd.lamaran.index'))->assertDontSee($lamaran->kode);
        $this->get(route('hrd.seleksi.index', ['tab' => 'riwayat']))
            ->assertSee($lamaran->kode)
            ->assertSee('Tidak Lolos Interview');
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))->assertSee('Tidak Lolos Interview');
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 2);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Tidak Lolos Interview'
            && $notification->data['warna'] === 'red');
    }

    public function test_pelamar_yang_diterima_menyetujui_jadwal_dan_membuat_akun_karyawan(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Budi', 'email' => 'budi@example.test', 'password' => 'Awal12345']);
        $lain = Pelamar::create(['nama' => 'Ade', 'email' => 'ade@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'diterima',
            'mulai_kerja' => now()->addWeek(),
        ]);
        $jadwal = now()->addWeeks(2);
        $this->actingAs($this->hrd())->post(route('hrd.lamaran.mulai', $lamaran),
            [...$this->penerimaan(), 'mulai_kerja' => $jadwal->format('Y-m-d H:i')])->assertSessionHas('success');
        $this->actingAs($lain, 'pelamar')->post(route('pelamar.aktivasi', $lamaran), ['bersedia' => 1])->assertNotFound();
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))
            ->assertSee($jadwal->translatedFormat('l, d F Y, H.i').' WIB')
            ->assertDontSee('seragam')
            ->assertSee('id="buat-akun-karyawan-'.$lamaran->id.'"', false);
        $this->post(route('pelamar.aktivasi', $lamaran))->assertSessionHasErrors('bersedia');
        $this->post(route('pelamar.aktivasi', $lamaran), ['bersedia' => 1])->assertSessionHas('success');
        $this->assertTrue(Hash::check('Awal12345', $pelamar->fresh()->user->password));
        $this->get(route('pelamar.riwayat'))->assertSee(Karyawan::sole()->nip);
    }

    public function test_hanya_mantan_karyawan_bisa_bergabung_kembali_dengan_nip_yang_sama(): void
    {
        $pegawai = $this->karyawan();
        $pelamar = Pelamar::create(['nama' => $pegawai->nama, 'email' => $pegawai->user->email]);
        $pelamar->forceFill(['user_id' => $pegawai->user_id])->save();
        $lamaran = $this->lamaran($this->lowongan(), ['nik' => $pegawai->nik, 'pelamar_id' => $pelamar->id,
            'status' => 'diterima', 'mulai_kerja' => now()->addWeek()]);
        $this->post(route('pelamar.login.store'), ['identifier' => $pegawai->nip, 'password' => self::PASSWORD_KARYAWAN])->assertRedirect(route('pelamar.riwayat'));
        $this->post(route('pelamar.aktivasi', $lamaran), ['bersedia' => 1])->assertSessionHas('error');
        $this->assertNull($lamaran->fresh()->aktivasi_pada);
        app(KaryawanService::class)->setAktif($pegawai, false);
        $this->app['auth']->forgetGuards();
        $this->post(route('pelamar.aktivasi', $lamaran), ['bersedia' => 1])->assertSessionHas('success');
        $this->assertSame($pegawai->nip, Karyawan::sole()->nip);
        $this->assertTrue($pegawai->fresh()->aktif);
        $this->assertNull($pegawai->fresh()->tanggal_keluar);
        $this->assertSame($lamaran->id, $pegawai->fresh()->lamaran_id);
        $this->get(route('pelamar.riwayat'))->assertSee($pegawai->nip);
    }

    public function test_paket_driver_cukup_satu_pendukung_valid_dan_paklaring_opsional(): void
    {
        $disk = Storage::fake('local');
        $lowongan = $this->lowongan(['paket_dokumen' => 'trailer']);
        $kolom = array_keys(array_filter($lowongan->paketDokumen()));
        $unggahan = [];
        foreach (array_diff($kolom, ['pendukung']) as $jenis) {
            $unggahan[$jenis] = 'driver/'.$jenis.'.pdf';
            $disk->put($unggahan[$jenis], 'berkas');
        }
        $lamaran = $this->lamaran($lowongan, [...$unggahan, 'cv' => null, 'akte_lahir' => 'driver/akte.pdf']);
        $disk->put('driver/akte.pdf', 'berkas');
        $data = ['alasan_seleksi' => 'Pengalaman trailer sesuai.', 'verifikasi' => array_fill_keys(array_keys($unggahan), 'valid')];
        $this->actingAs($this->hrd())->post(route('hrd.lamaran.proses', $lamaran), $data)->assertSessionHas('error');
        $data['verifikasi']['akte_lahir'] = 'valid';
        $this->post(route('hrd.lamaran.proses', $lamaran), $data)->assertSessionHas('success');
        $this->assertNotNull($lamaran->fresh()->lolos_berkas_pada);
    }

    public function test_pelamar_yang_hadir_tetapi_tidak_lolos_interview_masuk_riwayat(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Dina', 'email' => 'dina@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
            'jadwal_interview' => now()->subHour(),
            'kehadiran' => 'hadir',
        ]);
        Notification::fake([NotifikasiRekrutmen::class]);

        $this->actingAs($this->hrd())->post(route('hrd.interview.tolak', $lamaran))->assertSessionHas('success');

        $lamaran->refresh();
        $this->assertSame(StatusLamaran::TidakLolosInterview, $lamaran->status);
        $this->assertSame('Tidak memenuhi kualifikasi interview.', $lamaran->catatan);
        $this->assertNotNull($lamaran->dinilai_pada);
        $this->get(route('hrd.lamaran.index'))->assertDontSee($lamaran->kode);
        $this->get(route('hrd.seleksi.index', ['tab' => 'riwayat']))
            ->assertSee($lamaran->kode)
            ->assertSee('Tidak Lolos Interview');
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))->assertSee('Tidak Lolos Interview');
        $this->actingAs($this->hrd())->post(route('hrd.interview.tolak', $lamaran))->assertSessionHas('error');
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 1);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Tidak Lolos Interview'
            && $notification->data['warna'] === 'red');
    }

    public function test_checkbox_berkas_disimpan_dan_penolakan_berkas_mengirim_notifikasi(): void
    {
        Storage::fake('local');
        foreach (['x/cv.pdf', 'x/f.png', 'x/k.png'] as $path) {
            Storage::disk('local')->put($path, 'berkas uji');
        }
        $pelamar = Pelamar::create(['nama' => 'Rani', 'email' => 'rani@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), ['pelamar_id' => $pelamar->id]);
        $data = ['verifikasi' => ['cv' => 'valid'], 'alasan_seleksi' => 'Dokumen belum memenuhi kualifikasi.'];
        Notification::fake([NotifikasiRekrutmen::class]);

        $this->actingAs($this->hrd())->postJson(route('hrd.lamaran.berkas', $lamaran), [
            'dokumen' => 'cv',
            'sesuai' => true,
            'alasan_seleksi' => $data['alasan_seleksi'],
        ])->assertOk();
        $this->assertSame('valid', $lamaran->fresh()->verifikasi_berkas['cv']);
        $this->assertSame(StatusLamaran::Diajukan, $lamaran->fresh()->status);
        $this->assertSame($data['alasan_seleksi'], $lamaran->fresh()->alasan_seleksi);
        $this->postJson(route('hrd.lamaran.berkas', $lamaran), [
            'dokumen' => 'cv',
            'sesuai' => false,
            'alasan_seleksi' => $data['alasan_seleksi'],
        ])->assertOk();
        $this->assertSame('belum', $lamaran->fresh()->verifikasi_berkas['cv']);
        $this->postJson(route('hrd.lamaran.berkas', $lamaran), [
            'dokumen' => 'cv',
            'sesuai' => true,
            'alasan_seleksi' => $data['alasan_seleksi'],
        ])->assertOk();

        $this->post(route('hrd.lamaran.tolak-berkas', $lamaran), $data)->assertSessionHas('success');
        $this->assertSame(StatusLamaran::DitolakBerkas, $lamaran->fresh()->status);
        $this->assertSame('valid', $lamaran->fresh()->verifikasi_berkas['cv']);
        $this->get(route('hrd.seleksi.index', ['tab' => 'riwayat']))
            ->assertSee($lamaran->kode)
            ->assertSee('Tidak Lolos Seleksi Berkas');
        $this->post(route('hrd.lamaran.tolak-berkas', $lamaran), $data)->assertSessionHas('error');
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 1);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Tidak Lolos Seleksi Berkas' && in_array('mail', $channels, true));

        $this->post(route('hrd.lamaran.proses', $lamaran), $this->berkasValid())->assertSessionHas('error');
        $this->assertSame(StatusLamaran::DitolakBerkas, $lamaran->fresh()->status);
    }

    public function test_jadwal_undangan_tidak_mengirim_email_duplikat_dan_hasil_interview_mengubah_status(): void
    {
        $hrd = $this->hrd();
        $pelamar = Pelamar::create(['nama' => 'Sari', 'email' => 'sari@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
        ]);
        $jadwal = [
            'jadwal_interview' => now()->addDay()->startOfMinute()->format('Y-m-d\TH:i'),
            'lokasi_interview' => 'Kantor Karawang',
            'kontak_interview' => 'Admin HRD',
        ];
        Notification::fake([NotifikasiRekrutmen::class]);

        $this->actingAs($hrd)->post(route('hrd.interview.jadwal', $lamaran), $jadwal)->assertSessionHas('success');
        $this->get(route('hrd.lamaran.show', $lamaran))
            ->assertSee('Waktu ACC Admin')
            ->assertSee($jadwal['lokasi_interview'])
            ->assertDontSee('Kirim Undangan');
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 1);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Lolos Seleksi Berkas - Undangan Interview'
            && $notification->data['jadwal'] === now()->addDay()->startOfMinute()->translatedFormat('l, d F Y, H.i').' WIB'
            && $notification->data['alamat'] === 'Kantor Karawang'
            && in_array('mail', $channels, true));

        $this->actingAs($hrd)->post(route('hrd.interview.jadwal', $lamaran), $jadwal)
            ->assertSessionHas('error', 'Jadwal interview sudah ditutup.');
        $this->assertNull($lamaran->fresh()->konfirmasi_pada);
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 1);
        $this->travel(2)->days();
        $this->actingAs($hrd)->post(route('hrd.interview.kehadiran', $lamaran), ['kehadiran' => 'hadir'])->assertSessionHas('success');
        $this->post(route('hrd.interview.store', $lamaran), $this->penilaian())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::LolosInterview, $lamaran->fresh()->status);
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 2);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Lolos Interview'
            && $notification->data['warna'] === 'green');
    }

    public function test_lolos_interview_langsung_ke_penerimaan_dengan_notifikasi_hijau(): void
    {
        $hrd = $this->hrd();
        $pelamar = Pelamar::create(['nama' => 'Sari', 'email' => 'sari@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
        ]);
        Notification::fake([NotifikasiRekrutmen::class]);

        $jadwal = [
            'jadwal_interview' => now()->addHour()->startOfMinute()->format('Y-m-d\TH:i'),
            'lokasi_interview' => 'Kantor Karawang',
            'kontak_interview' => 'Admin HRD',
        ];
        $this->actingAs($hrd)->post(route('hrd.interview.jadwal', $lamaran), $jadwal)->assertSessionHas('success');

        $this->get(route('hrd.interview.index'))
            ->assertOk()
            ->assertSee($lamaran->nama)
            ->assertSee($lamaran->kode)
            ->assertSee($lamaran->lowongan->judul)
            ->assertDontSee('data-kirim-info hidden', false);
        $this->get(route('hrd.lamaran.show', [$lamaran, 'tab' => 'interview']))
            ->assertSee('Kembali ke Interview')
            ->assertSee('Waktu ACC Admin')
            ->assertSee('Hadir')
            ->assertSee('Tidak Hadir')
            ->assertDontSee('Pelamar memenuhi syarat atau lolos interview');

        $this->travel(2)->hours();
        $this->post(route('hrd.interview.kehadiran', $lamaran), ['kehadiran' => 'hadir'])->assertSessionHas('success');
        $this->get(route('hrd.lamaran.show', $lamaran))->assertSee('Tidak Lolos Interview')->assertSee('Pelamar memenuhi syarat atau lolos interview');
        $this->post(route('hrd.interview.store', $lamaran), $this->penilaian())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::LolosInterview, $lamaran->fresh()->status);
        $this->get(route('hrd.interview.index', ['tahap' => 'pemberkasan']))
            ->assertOk()
            ->assertSee($lamaran->nama)
            ->assertDontSee('Pemberkasan')
            ->assertDontSee('Tidak Hadir');
        $this->actingAs($pelamar, 'pelamar')->post(route('status.cek'), ['kode' => $lamaran->kode, 'no_hp' => $lamaran->no_hp])
            ->assertOk()
            ->assertSee('Menunggu Penerimaan')
            ->assertDontSee('Pemberkasan');

        $this->actingAs($hrd)->post(route('hrd.lamaran.terima', $lamaran), $this->penerimaan())->assertSessionHas('success');
        $this->assertSame(StatusLamaran::Diterima, $lamaran->fresh()->status);
        $this->assertSame('green', $lamaran->fresh()->warnaPublik());
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.riwayat'))
            ->assertSee('Lolos Seleksi')
            ->assertSee('Menunggu Pembuatan Akun Karyawan');
        $this->actingAs($hrd);
        $this->post(route('hrd.lamaran.terima', $lamaran), $this->penerimaan())->assertSessionHas('error');
        Notification::assertSentToTimes($pelamar, NotifikasiRekrutmen::class, 3);
        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => $notification->judul === 'Lamaran Diterima'
            && $notification->data['warna'] === 'green'
            && $notification->data['status'] === 'Lolos Seleksi · Menunggu Pembuatan Akun Karyawan'
            && $notification->pesan === 'Selamat, Anda diterima di PT MTU. Silakan masuk ke akun pelamar untuk meninjau jadwal kerja. Apabila Anda bersedia bergabung, centang persetujuan pada halaman tersebut sebelum membuat akun karyawan.'
            && in_array('mail', $channels, true));
    }

    public function test_email_rekrutmen_menampilkan_brand_dan_warna_status_dengan_bahasa_formal(): void
    {
        $pelamar = new Pelamar;
        $pelamar->nama = 'Sari';

        foreach ([
            ['warna' => 'green', 'status' => 'Lolos Interview', 'latar' => '#dcfce7'],
            ['warna' => 'red', 'status' => 'Tidak Lolos Interview', 'latar' => '#fee2e2'],
        ] as $hasil) {
            $notifikasi = new NotifikasiRekrutmen(
                $hasil['status'],
                'Pemberitahuan hasil seleksi lamaran Anda.',
                ['status' => $hasil['status'], 'warna' => $hasil['warna']],
            );
            $email = $notifikasi->toMail($pelamar);
            $html = (string) $email->render();

            $this->assertSame('Hormat kami, HRD PT MTU', $email->salutation);
            $this->assertStringContainsString('Yth. Sari,', $html);
            $this->assertStringContainsString('PT MTU', $html);
            $this->assertStringNotContainsString('Portal PT', $html);
            $this->assertStringContainsString($hasil['status'], $html);
            $this->assertStringContainsString($hasil['latar'], $html);
            $this->assertStringContainsString('background-color: #303139', $html);
        }
    }

    public function test_email_penerimaan_mengarah_ke_form_akun_dan_memuat_persetujuan_jadwal(): void
    {
        $pelamar = new Pelamar;
        $pelamar->nama = 'Sari';
        $pesan = 'Selamat, Anda diterima di PT MTU. Silakan masuk ke akun pelamar untuk meninjau jadwal kerja. Apabila Anda bersedia bergabung, centang persetujuan pada halaman tersebut sebelum membuat akun karyawan.';
        $notifikasi = new NotifikasiRekrutmen('Lamaran Diterima', $pesan, [
            'lamaran_id' => 123,
            'status' => 'Lolos Seleksi · Menunggu Pembuatan Akun Karyawan',
            'warna' => 'green',
            'jadwal_kerja' => 'Senin, 7 Desember 2026, 08.00 WIB',
            'lokasi_kerja' => 'Kantor Karawang',
            'narahubung_kerja' => 'HRD',
        ]);
        $email = $notifikasi->toMail($pelamar);
        $html = (string) $email->render();
        $text = view($email->view[1], $email->data())->render();

        $this->assertSame('Buat Akun Karyawan', $email->actionText);
        $this->assertSame(route('pelamar.riwayat').'#buat-akun-karyawan-123', $email->actionUrl);
        $this->assertStringContainsString('centang persetujuan', $html);
        $this->assertStringContainsString('Jadwal mulai kerja (WIB)', $html);
        $this->assertStringContainsString('Kantor Karawang', $html);
        $this->assertStringContainsString('PT MTU', $text);
        $this->assertStringContainsString('Hormat kami, HRD PT MTU', $text);
        $this->get(route('pelamar.riwayat'))->assertRedirect(route('pelamar.login'));
    }

    public function test_status_tidak_lolos_pemberkasan_lama_tetap_terlihat_di_riwayat(): void
    {
        $hrd = $this->hrd();
        $lamaran = $this->lamaran($this->lowongan(), [
            'status' => 'gagal_pemberkasan',
            'diputuskan_pada' => now(),
            'lolos_berkas_pada' => now(),
            'dinilai_pada' => now(),
        ]);

        $response = $this->actingAs($hrd)->get(route('hrd.seleksi.index', ['tab' => 'riwayat']));
        $response->assertOk()->assertSee($lamaran->kode)->assertSee('Tidak Lolos Pemberkasan');
        $this->assertSame('red', $lamaran->fresh()->warnaPublik());
        $this->get(route('hrd.seleksi.index', ['tab' => 'interview']))->assertDontSee($lamaran->kode);
    }

    public function test_undangan_menggunakan_email_akun_pelamar_dan_notifikasi_hijau(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Sari', 'email' => 'akun-sari@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'email' => 'email-lamaran@example.test',
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
        ]);
        $jadwal = [
            'jadwal_interview' => now()->addDay()->startOfMinute()->format('Y-m-d\TH:i'),
            'lokasi_interview' => 'Kantor Karawang',
            'kontak_interview' => 'Admin HRD',
        ];
        Notification::fake([NotifikasiRekrutmen::class]);

        $this->actingAs($this->hrd())->post(route('hrd.interview.jadwal', $lamaran), $jadwal)
            ->assertSessionHas('success');

        Notification::assertSentTo($pelamar, NotifikasiRekrutmen::class, fn ($notification, $channels) => in_array('mail', $channels, true)
            && $notification->data['warna'] === 'green'
            && $notification->data['alamat'] === 'Kantor Karawang');
    }

    public function test_mailer_log_tidak_dilaporkan_terkirim_dan_notifikasi_akun_tetap_tersimpan(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Nisa', 'email' => 'nisa@example.test']);
        $lamaran = $this->lamaran($this->lowongan(), [
            'pelamar_id' => $pelamar->id,
            'status' => 'seleksi',
            'lolos_berkas_pada' => now(),
        ]);
        $jadwal = [
            'jadwal_interview' => now()->addDay()->startOfMinute()->format('Y-m-d\TH:i'),
            'lokasi_interview' => 'Kantor Karawang',
            'kontak_interview' => 'Admin HRD',
        ];
        config(['mail.default' => 'log']);

        $response = $this->actingAs($this->hrd())->post(route('hrd.interview.jadwal', $lamaran), $jadwal);

        $response->assertSessionHas('error', 'Status lamaran tersimpan dan notifikasi akun dibuat, tetapi email tidak terkirim. Konfigurasi MAIL_MAILER untuk SMTP terlebih dahulu.')
            ->assertSessionMissing('success');
        $this->assertSame(StatusLamaran::Seleksi, $lamaran->fresh()->status);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('green', $pelamar->notifications()->sole()->data['warna']);
    }

    public function test_notifikasi_disimpan_dan_hanya_pemilik_dapat_menandainya_dibaca(): void
    {
        $pelamar = Pelamar::create(['nama' => 'Dina', 'email' => 'dina@example.test']);
        $lain = Pelamar::create(['nama' => 'Orang lain', 'email' => 'lain@example.test']);
        $pelamar->notify(new NotifikasiRekrutmen('Lolos Interview', 'Selamat, Anda lolos interview.', ['lamaran_id' => 99]));
        $notifikasi = $pelamar->notifications()->sole();

        $this->assertDatabaseHas('notifications', [
            'id' => $notifikasi->id,
            'notifiable_id' => $pelamar->id,
            'notifiable_type' => $pelamar->getMorphClass(),
            'read_at' => null,
        ]);
        $this->actingAs($lain, 'pelamar')->post(route('pelamar.notifikasi.baca', $notifikasi->id))->assertNotFound();
        $this->actingAs($pelamar, 'pelamar')->get(route('pelamar.notifikasi'))->assertOk()->assertSee('Lolos Interview');
        $this->post(route('pelamar.notifikasi.baca', $notifikasi->id))->assertSessionHas('success');
        $this->assertNotNull($notifikasi->fresh()->read_at);
    }

    public function test_berkas_pelamar_hanya_bisa_diunduh_hrd(): void
    {
        Storage::fake('local');
        $lamaran = $this->lamaran($this->lowongan(), ['cv' => 'lamaran/LMR-TEST/cv.pdf']);
        Storage::disk('local')->put('lamaran/LMR-TEST/cv.pdf', '%PDF-1.4 isi');

        $this->get(route('hrd.lamaran.dokumen', [$lamaran, 'cv']))->assertRedirect('/login');
        $this->actingAs($this->karyawan()->user)->get(route('hrd.lamaran.dokumen', [$lamaran, 'cv']))->assertForbidden();

        $this->actingAs($this->hrd())->get(route('hrd.lamaran.dokumen', [$lamaran, 'cv']))->assertOk();
        $this->actingAs($this->hrd())->get(route('hrd.lamaran.dokumen', [$lamaran, 'ijazah']))->assertNotFound(); // kosong
        $this->actingAs($this->hrd())->get(route('hrd.lamaran.dokumen', [$lamaran, 'password']))->assertNotFound(); // bukan jenis berkas
    }

    public function test_lowongan_berlamaran_tidak_bisa_dihapus_dan_kuota_tidak_boleh_di_bawah_terisi(): void
    {
        $hrd = $this->hrd();
        $lowongan = $this->lowongan(['kuota' => 3]);
        $this->lamaran($lowongan, ['status' => 'diterima']);
        $this->lamaran($lowongan, ['status' => 'diterima']);

        $this->actingAs($hrd)->delete(route('hrd.lowongan.destroy', $lowongan))->assertSessionHas('error');
        $this->assertModelExists($lowongan);

        $this->actingAs($hrd)->put(route('hrd.lowongan.update', $lowongan), [
            'judul' => $lowongan->judul, 'jabatan_id' => $lowongan->jabatan_id, 'lokasi' => 'Karawang', 'kuota' => 1,
            'tanggal_buka' => today()->toDateString(), 'tanggal_tutup' => today()->addDay()->toDateString(), 'status' => 'dibuka',
        ])->assertSessionHasErrors('kuota');
    }

    public function test_halaman_hrd_dapat_dirender(): void
    {
        $admin = $this->admin();
        $hrd = $this->hrd();
        $lowongan = $this->lowongan();
        $lamaran = $this->lamaran($lowongan, ['status' => 'seleksi']);
        $karyawan = $this->karyawan();

        // Halaman yang diizinkan untuk HRD (Dashboard, Lowongan, Seleksi, Karyawan View Only, Publik)
        foreach ([
            route('hrd.dashboard'), route('hrd.lowongan.index'), route('hrd.lowongan.create'), route('hrd.lowongan.show', $lowongan),
            route('hrd.lowongan.edit', $lowongan), route('hrd.seleksi.index'), route('hrd.lamaran.index'), route('hrd.lamaran.show', $lamaran),
            route('hrd.karyawan.index'), route('hrd.karyawan.show', $karyawan),
            route('lowongan.index'), route('lowongan.show', $lowongan), route('status.form'),
        ] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }
        $this->actingAs($hrd)->get(route('hrd.lamaran.index'))
            ->assertOk()
            ->assertSee('Seleksi')
            ->assertSee('Lamaran Masuk')
            ->assertSee('Interview')
            ->assertSee('Riwayat')
            ->assertDontSee('Pemberkasan')
            ->assertDontSee('Interview &amp; Pemberkasan')
            ->assertSee('Rekrutmen');

        // HRD hanya bisa melihat data karyawan.
        $this->actingAs($hrd)->get(route('hrd.karyawan.edit', $karyawan))->assertForbidden();

        // Halaman Admin (Akses Penuh termasuk Karyawan CRUD, Absensi, Kalender, Jabatan)
        foreach ([
            route('admin.dashboard'), route('admin.lowongan.index'), route('admin.seleksi.index'), route('admin.lamaran.index'),
            route('admin.karyawan.index'), route('admin.karyawan.show', $karyawan),
            route('admin.karyawan.edit', $karyawan), route('admin.absensi.index'), route('admin.absensi.rekap'),
            route('admin.kalender.index'), route('admin.jabatan.index'), route('admin.jabatan.create'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
