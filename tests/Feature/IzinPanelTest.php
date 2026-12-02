<?php

namespace Tests\Feature;

use App\Enums\StatusKegiatan;
use App\Exceptions\AbsensiException;
use App\Models\KegiatanAbsensi;
use App\Services\KegiatanAbsensiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

/** Panel admin untuk absensi alur baru: pembatasan akses dan keputusan izin Lain-lain. */
class IzinPanelTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private function izin(\App\Models\Karyawan $k, array $o = []): KegiatanAbsensi
    {
        static $n = 0;
        $n++;

        return KegiatanAbsensi::create([
            'karyawan_id' => $k->id, 'kunci' => 'kunci-izin-uji-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
            'jenis' => 'izin', 'kategori_izin' => 'lainnya', 'status' => 'menunggu',
            'tanggal' => '2026-11-14', 'dicatat_pada' => now(), 'alasan' => 'Keluarga sakit mendadak',
            ...$o,
        ]);
    }

    /* ----------------------------------------------------------- akses */

    public function test_panel_hanya_untuk_admin(): void
    {
        $pemohon = $this->karyawan();
        $izin = $this->izin($pemohon);
        $karyawan = $this->karyawan();
        $url = [
            ['get', route('admin.izin.index')], ['get', route('admin.kegiatan.index')],
            ['post', route('admin.izin.setujui', $izin)], ['post', route('admin.izin.tolak', $izin)],
            ['get', route('admin.kegiatan.foto', $izin)], ['get', route('admin.kegiatan.lampiran', $izin)],
        ];

        foreach ($url as [$metode, $alamat]) {
            $this->app['auth']->forgetGuards();
            $this->{$metode}($alamat)->assertRedirect('/login');                       // tamu
            $this->actingAs($this->hrd())->{$metode}($alamat)->assertForbidden();
            $this->actingAs($karyawan->user)->{$metode}($alamat)->assertForbidden();   // karyawan
        }

        $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status);
    }

    public function test_service_menolak_pemutus_yang_bukan_admin_walau_route_terlewati(): void
    {
        $izin = $this->izin($this->karyawan());
        $pengganti = $this->karyawan();
        $bukanAdmin = $this->hrd();

        try {
            app(KegiatanAbsensiService::class)->setujui($izin, $pengganti, $bukanAdmin);
            $this->fail('Seharusnya ditolak');
        } catch (AbsensiException $e) {
            $this->assertSame('bukan_admin', $e->kode);
        }
        $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status);
    }

    /* ------------------------------------------------------- keputusan */

    public function test_izin_tidak_bisa_disetujui_tanpa_pengganti(): void
    {
        $izin = $this->izin($this->karyawan());

        $this->actingAs($this->admin())->post(route('admin.izin.setujui', $izin), [])->assertSessionHas('error');
        $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status);
        $this->assertNull($izin->fresh()->pengganti_id);

        $this->actingAs($this->admin())->post(route('admin.izin.setujui', $izin), ['pengganti_id' => 99999])->assertSessionHasErrors('pengganti_id');
        $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status);
    }

    public function test_izin_disetujui_setelah_memilih_pengganti(): void
    {
        $admin = $this->admin();
        $pemohon = $this->karyawan();
        $pengganti = $this->karyawan();
        $izin = $this->izin($pemohon);

        $this->actingAs($admin)->post(route('admin.izin.setujui', $izin), ['pengganti_id' => $pengganti->id])->assertSessionHas('success');

        $izin->refresh();
        $this->assertSame(StatusKegiatan::Disetujui, $izin->status);
        $this->assertSame($pengganti->id, $izin->pengganti_id);
        $this->assertSame($admin->id, $izin->diputuskan_oleh);
        $this->assertNotNull($izin->diputuskan_pada);
    }

    public function test_kebijakan_opsional_dan_bentrok_pengganti(): void
    {
        $admin = $this->admin();
        $pengganti = $this->karyawan();
        $izin = $this->izin($this->karyawan());
        $url = route('admin.izin.setujui', $izin);
        $libur = $pengganti->jadwalDriver()->create(['tanggal' => $izin->tanggal, 'status_jadwal' => 'libur', 'sumber' => 'manual_cabang']);
        $this->actingAs($admin)->post($url, ['pengganti_id' => $pengganti->id])->assertSessionHas('error');
        $libur->delete();
        $this->post($url, ['pengganti_id' => $pengganti->id])->assertSessionHas('success');
        $kedua = $this->izin($this->karyawan());
        $url = route('admin.izin.setujui', $kedua);
        $this->post($url, ['pengganti_id' => $pengganti->id])->assertSessionHas('error');
        \App\Models\Pengaturan::simpan('wajib_pengganti', '0', 'absensi');
        $this->post($url)->assertSessionHas('success');
        $this->assertNull($kedua->fresh()->pengganti_id);
        $cadangan = $this->karyawan();
        $this->post(route('admin.izin.pengganti', $kedua), ['pengganti_id' => $cadangan->id])->assertSessionHas('success');
        $this->assertSame($cadangan->id, $kedua->fresh()->pengganti_id);
        $this->actingAs($this->admin())->get(route('admin.jadwal-driver.index', ['tanggal' => $izin->tanggal->toDateString()]))
            ->assertOk()->assertViewHas('baris', fn ($baris) => $baris->contains(fn ($row) =>
                $row['nip'] === $izin->karyawan->nip && $row['pengganti'] === $pengganti->nama));
    }

    public function test_pengganti_tidak_valid_ditolak(): void
    {
        $admin = $this->admin();
        $pemohon = $this->karyawan();
        $nonaktif = $this->karyawan();
        $nonaktif->update(['aktif' => false]);
        $sedangIzin = $this->karyawan();
        $this->izin($sedangIzin, ['kategori_izin' => 'libur', 'status' => 'tercatat']); // izin di tanggal yang sama
        $izin = $this->izin($pemohon);

        foreach ([$pemohon->id => 'diri sendiri', $nonaktif->id => 'tidak aktif', $sedangIzin->id => 'sedang izin'] as $id => $alasan) {
            $this->actingAs($admin)->post(route('admin.izin.setujui', $izin), ['pengganti_id' => $id])
                ->assertSessionHas('error');
            $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status, "Pengganti $alasan tidak boleh diterima");
        }
    }

    public function test_izin_ditolak_dengan_alasan_dan_alasan_wajib(): void
    {
        $admin = $this->admin();
        $izin = $this->izin($this->karyawan());

        $this->actingAs($admin)->post(route('admin.izin.tolak', $izin), ['alasan_penolakan' => ''])->assertSessionHas('error');
        $this->assertSame(StatusKegiatan::Menunggu, $izin->fresh()->status);

        $this->actingAs($admin)->post(route('admin.izin.tolak', $izin), ['alasan_penolakan' => 'Tidak ada karyawan pengganti'])->assertSessionHas('success');

        $izin->refresh();
        $this->assertSame(StatusKegiatan::Ditolak, $izin->status);
        $this->assertSame('Tidak ada karyawan pengganti', $izin->alasan_penolakan);
        $this->assertNull($izin->pengganti_id);
        $this->assertSame($admin->id, $izin->diputuskan_oleh);
    }

    public function test_keputusan_bersifat_final(): void
    {
        $admin = $this->admin();
        $pengganti = $this->karyawan();
        $izin = $this->izin($this->karyawan());

        $this->actingAs($admin)->post(route('admin.izin.tolak', $izin), ['alasan_penolakan' => 'Tidak ada pengganti']);
        $this->actingAs($admin)->post(route('admin.izin.setujui', $izin), ['pengganti_id' => $pengganti->id])->assertSessionHas('error');
        $this->assertSame(StatusKegiatan::Ditolak, $izin->fresh()->status);

        $lain = $this->izin($this->karyawan());
        $this->actingAs($admin)->post(route('admin.izin.setujui', $lain), ['pengganti_id' => $pengganti->id]);
        $this->actingAs($admin)->post(route('admin.izin.tolak', $lain), ['alasan_penolakan' => 'Berubah pikiran'])->assertSessionHas('error');
        $this->assertSame(StatusKegiatan::Disetujui, $lain->fresh()->status);
    }

    public function test_hanya_izin_lain_lain_yang_menunggu_yang_bisa_diputuskan(): void
    {
        $admin = $this->admin();
        $pengganti = $this->karyawan();
        $libur = $this->izin($this->karyawan(), ['kategori_izin' => 'libur', 'status' => 'tercatat']);
        $standby = KegiatanAbsensi::create([
            'karyawan_id' => $this->karyawan()->id, 'kunci' => 'kunci-standby-uji-001', 'jenis' => 'standby',
            'status' => 'tercatat', 'tanggal' => '2026-11-14', 'dicatat_pada' => now(),
        ]);

        foreach ([$libur, $standby] as $catatan) {
            $this->actingAs($admin)->post(route('admin.izin.setujui', $catatan), ['pengganti_id' => $pengganti->id])->assertSessionHas('error');
            $this->actingAs($admin)->post(route('admin.izin.tolak', $catatan), ['alasan_penolakan' => 'tes'])->assertSessionHas('error');
            $this->assertSame(StatusKegiatan::Tercatat, $catatan->fresh()->status);
        }
    }

    /* --------------------------------------------------------- tampilan */

    public function test_halaman_admin_tampil_dan_berkas_hanya_untuk_admin(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $k = $this->karyawan();
        $this->izin($k);
        $order = KegiatanAbsensi::create([
            'karyawan_id' => $k->id, 'kunci' => 'kunci-order-uji-0001', 'jenis' => 'order', 'status' => 'tercatat',
            'tanggal' => '2026-11-14', 'dicatat_pada' => now(), 'tujuan' => 'Gudang X', 'lat_aktual' => -6.3, 'lng_aktual' => 107.3,
            'akurasi_meter' => 10, 'nama_lokasi' => 'Jalan Uji', 'jarak_kantor_meter' => 2300, 'foto' => 'kegiatan/order/1/uji.jpg',
        ]);
        Storage::disk('local')->put('kegiatan/order/1/uji.jpg', 'jpeg-uji');

        $this->actingAs($admin)->get(route('admin.izin.index'))->assertOk()->assertSee('Keluarga sakit mendadak')->assertSee('Driver pengganti');
        $this->actingAs($admin)->get(route('admin.kegiatan.index', ['dari' => '2026-11-14', 'sampai' => '2026-11-14']))
            ->assertOk()->assertSee('Gudang X')->assertSee('Jalan Uji')->assertSee('Selfie');
        $download = $this->get(route('admin.kegiatan.index', [
            'dari' => '2026-11-14', 'sampai' => '2026-11-14', 'jenis' => 'order',
            'unit_id' => $k->jabatan_id, 'karyawan_id' => $k->id, 'export' => 'xlsx',
        ]))->assertDownload('Aktivitas_Driver_2026-11-14_2026-11-14.xlsx');
        $file = tempnam(sys_get_temp_dir(), 'aktivitas-');
        try {
            file_put_contents($file, $download->streamedContent());
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
            $this->assertSame(2, $sheet->getHighestRow());
            $this->assertSame('Gudang X', $sheet->getCell('G2')->getValue());
        } finally {
            unlink($file);
        }
        $this->actingAs($admin)->get(route('admin.kegiatan.foto', $order))->assertOk();
        $this->actingAs($admin)->get(route('admin.kegiatan.lampiran', $order))->assertNotFound(); // tidak ada SKD
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Izin menunggu keputusan');
    }
}
