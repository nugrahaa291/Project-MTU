<?php

namespace Tests\Feature;

use App\Enums\JenisKegiatan;
use App\Enums\StatusKegiatan;
use App\Models\Absensi;
use App\Models\Karyawan;
use App\Models\KegiatanAbsensi;
use App\Support\WatermarkFoto;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SiapkanData;
use Tests\Support\WatermarkPalsu;
use Tests\TestCase;

/** Alur absensi baru: Standby / Order / Izin lewat API. */
class KegiatanAbsensiTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    private WatermarkPalsu $watermark;

    /** Balasan geocoder yang dapat diganti di tiap tes (Http::fake yang kedua tidak menimpa yang pertama). */
    private \Closure $balasGeocoder;

    // Sabtu, 14 November 2026, 10:32:05 WIB
    private const WAKTU = '2026-11-14 10:32:05';

    // Titik uji ~ Karawang; titik kantor di config ada di -6.3215, 107.3376 (>2 km dari titik ini)
    private const LOKASI = ['latitude' => -6.3019925, 'longitude' => 107.3054416, 'akurasi' => 12];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();

        $this->watermark = new WatermarkPalsu;
        $this->app->instance(WatermarkFoto::class, $this->watermark);

        $this->balasGeocoder = fn () => Http::response([
            'address' => ['road' => 'Jalan Tuparev', 'suburb' => 'Nagasari', 'city_district' => 'Karawang Barat', 'state' => 'Jawa Barat'],
        ]);
        Http::fake(['*nominatim*' => fn ($request) => ($this->balasGeocoder)($request)]);

        $this->travelTo(CarbonImmutable::parse(self::WAKTU, 'Asia/Jakarta'));
    }

    private Karyawan $driverUji;

    private function masukApi(?Karyawan $k = null): array
    {
        $k ??= $this->karyawan();
        $this->driverUji = $k;
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/login', ['nip' => $k->nip, 'password' => self::PASSWORD_KARYAWAN, 'device_name' => 'hp-'.$k->id])
            ->assertOk()->json('token');

        return ['Authorization' => "Bearer $token"];
    }

    private function kunci(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function kirim(string $jenis, array $header, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson("/api/aktivitas/$jenis", $data, $header);
    }

    private function dataOrder(array $o = []): array
    {
        $kunci = $o['kunci'] ?? $this->kunci();
        $tugas = \App\Models\OrderDriver::firstOrCreate(['instruksi' => $kunci], [
            'dibuat_oleh' => $this->admin()->id, 'karyawan_id' => $this->driverUji->id,
            'berangkat' => '2026-11-14 10:00:00', 'pemberi_instruksi' => 'PT Contoh',
            'tujuan' => 'Gudang PT Maju Jaya, Cikarang',
        ]);
        return ['order_id' => $tugas->id, 'kunci' => $kunci, 'tujuan' => 'Gudang PT Maju Jaya, Cikarang', ...self::LOKASI, 'foto' => $this->png('selfie.png'), ...$o];
    }

    /* ------------------------------------------------------------- akses */

    public function test_tanpa_token_ditolak_dan_hrd_tidak_bisa_memakai_api_karyawan(): void
    {
        $this->postJson('/api/aktivitas/izin', ['kunci' => $this->kunci()])->assertUnauthorized();

        Sanctum::actingAs($this->hrd());
        $this->postJson('/api/aktivitas/izin', ['kunci' => $this->kunci()])->assertForbidden();
        $this->assertSame(0, KegiatanAbsensi::count());
    }

    public function test_standby_dihapus_dan_libur_bisa_diajukan(): void
    {
        $header = $this->masukApi();
        $this->kirim('standby', $header, ['kunci' => $this->kunci()])->assertNotFound();
        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'libur', 'tanggal' => '2026-11-16', 'alasan' => 'Acara keluarga'])
            ->assertCreated()->assertJsonPath('kegiatan.tanggal', '2026-11-16')->assertJsonPath('kegiatan.status', 'tercatat');

    }

    public function test_driver_bisa_ditugaskan_lagi_setelah_bukti_selesai_dikirim(): void
    {
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        $awal = $this->dataOrder();
        $kedua = $this->dataOrder();
        $this->kirim('order', $header, $awal)->assertCreated();
        $this->kirim('order', $header, $kedua)->assertConflict();
        $this->kirim('order', $header, [...$awal, 'kunci' => $this->kunci(), 'tahap' => 'selesai'])->assertCreated();
        $this->kirim('order', $header, $kedua)->assertCreated();
    }

    public function test_instruksi_pt_dijadwalkan_admin_dan_hanya_dijalankan_driver_yang_ditugaskan(): void
    {
        $driver = $this->karyawan();
        $admin = $this->admin();
        $data = ['karyawan_id' => $driver->id, 'pemberi_instruksi' => 'PT Contoh / Operasional',
            'instruksi' => 'Surat jalan 17', 'berangkat' => '2026-11-14T11:00', 'tujuan' => 'Gudang Karawang'];
        $this->actingAs($this->hrd())->post(route('admin.order.store'), $data)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.order.index'))->assertOk();
        $this->post(route('admin.order.store'), [...$data, 'instruksi' => ''])->assertSessionHasErrors('instruksi');
        $this->post(route('admin.order.store'), [...$data, 'nomor_surat' => 'SJ-17'])->assertSessionHasErrors('surat_jalan');
        $this->post(route('admin.order.store'), [...$data, 'surat_jalan' => $this->pdf()])->assertSessionHasErrors('nomor_surat');
        $this->assertDatabaseCount('order_driver', 0);
        $data += ['nomor_surat' => 'SJ-17', 'surat_jalan' => $this->pdf()];
        $this->post(route('admin.order.store'), $data)->assertSessionHas('success');
        $this->post(route('admin.order.store'), $data)->assertSessionHasErrors('berangkat');
        $tugas = \App\Models\OrderDriver::sole();
        $this->assertSame('SJ-17', $tugas->nomor_surat);
        Storage::disk('local')->assertExists($tugas->surat_jalan);
        $this->get(route('admin.order.surat', $tugas))->assertDownload('surat-jalan-'.$tugas->id.'.pdf');
        $this->post(route('admin.order.store'), [...$data, 'berangkat' => '2026-11-15T09:00'])->assertSessionHas('success');
        $besok = \App\Models\OrderDriver::latest('id')->first();
        $lain = $this->masukApi();
        $this->getJson('/api/aktivitas/ringkasan', $lain)->assertJsonCount(0, 'order_driver');
        $payload = ['kunci' => $this->kunci(), ...self::LOKASI, 'foto' => $this->png(), 'order_id' => $tugas->id, 'tujuan' => 'Tujuan lain'];
        $this->kirim('order', $lain, $payload)->assertNotFound();
        $header = $this->masukApi($driver);
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertJsonCount(2, 'order_driver')->assertJsonPath('order_driver.0.instruksi', 'Surat jalan 17');
        $this->kirim('order', $header, [...$payload, 'order_id' => $besok->id])->assertConflict();
        $this->kirim('order', $header, $payload)->assertCreated()->assertJsonPath('kegiatan.tujuan', $data['tujuan']);
        $this->kirim('order', $header, [...$payload, 'kunci' => $this->kunci()])->assertConflict();
        $this->actingAs($admin)->post(route('admin.order.batal', $tugas))->assertSessionHas('error');
        $this->post(route('admin.order.batal', $besok))->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertJsonCount(0, 'order_driver');
        $this->assertDatabaseCount('kegiatan_absensi', 1);
    }

    public function test_order_lengkap_tersimpan_dengan_tujuan_dan_lokasi_aktual_terpisah(): void
    {
        $k = $this->karyawan();
        $this->kirim('order', $this->masukApi($k), $this->dataOrder())
            ->assertCreated()->assertJsonPath('kegiatan.jenis', 'order')
            ->assertJsonPath('kegiatan.tujuan', 'Gudang PT Maju Jaya, Cikarang')
            ->assertJsonPath('kegiatan.nama_lokasi', 'Jalan Tuparev, Nagasari, Karawang Barat')
            ->assertJsonPath('kegiatan.jam', '10:32:05');

        $c = KegiatanAbsensi::firstOrFail();
        $this->assertSame($k->id, $c->karyawan_id);
        $this->assertSame('Gudang PT Maju Jaya, Cikarang', $c->tujuan);                 // data 1: tujuan pengantaran
        $this->assertEqualsWithDelta(-6.3019925, $c->lat_aktual, 0.0000001);            // data 2: lokasi aktual HP
        $this->assertEqualsWithDelta(107.3054416, $c->lng_aktual, 0.0000001);
        $this->assertSame(12, $c->akurasi_meter);
        $this->assertSame('Jalan Tuparev, Nagasari, Karawang Barat', $c->nama_lokasi);
        $this->assertSame('10:32:05', $c->waktuWib()->format('H:i:s'));                 // waktu resmi = server
        $this->assertNotNull($c->foto);
        $this->assertStringStartsWith('kegiatan/order/'.$k->id.'/2026-11-14/', $c->foto);
        Storage::disk('local')->assertExists($c->foto);                                 // disimpan di disk privat
    }

    public function test_watermark_memuat_lokasi_aktual_tanggal_dan_jam_wib(): void
    {
        $this->kirim('order', $this->masukApi(), $this->dataOrder())->assertCreated();

        $this->assertCount(1, $this->watermark->panggilan);
        $this->assertSame([
            'waktu' => '10.32.05 WIB',
            'tanggal' => 'Sabtu, 14 November 2026',
            'lokasi' => 'Jalan Tuparev, Nagasari, Karawang Barat',
        ], $this->watermark->panggilan[0]);
    }

    public function test_watermark_memakai_koordinat_bila_nama_lokasi_tidak_tersedia(): void
    {
        $this->balasGeocoder = fn () => Http::response('error', 500);

        $this->kirim('order', $this->masukApi(), $this->dataOrder())->assertCreated()->assertJsonPath('kegiatan.nama_lokasi', null);

        $this->assertSame('-6.301993, 107.305442 (±12 m)', $this->watermark->panggilan[0]['lokasi']);
        $this->assertNull(KegiatanAbsensi::firstOrFail()->nama_lokasi);
    }

    public function test_geocoder_mati_atau_timeout_tidak_menggagalkan_order(): void
    {
        $this->balasGeocoder = fn () => throw new ConnectionException('timeout');

        $this->kirim('order', $this->masukApi(), $this->dataOrder())->assertCreated();
        $this->assertSame('-6.301993, 107.305442 (±12 m)', $this->watermark->panggilan[0]['lokasi']);
    }

    public function test_order_dari_luar_radius_kantor_tetap_bisa_dikirim(): void
    {
        // Titik uji lebih dari 2 km dari kantor (radius kantor 100 m) dan tetap diterima
        $this->kirim('order', $this->masukApi(), $this->dataOrder())->assertCreated();

        $c = KegiatanAbsensi::firstOrFail();
        $this->assertGreaterThan(config('absensi.kantor.radius_meter'), $c->jarak_kantor_meter);
        $this->assertGreaterThan(1000, $c->jarak_kantor_meter); // jarak tercatat sebagai informasi
    }

    public function test_order_tidak_dicatat_bila_tujuan_lokasi_atau_selfie_tidak_lengkap(): void
    {
        $header = $this->masukApi();

        foreach ([
            'tanpa jadwal' => ['order_id' => null, 'galat' => 'order_id'],
            'jadwal tidak valid' => ['order_id' => 'ab', 'galat' => 'order_id'],
            'tanpa latitude' => ['latitude' => null, 'galat' => 'latitude'],
            'tanpa longitude' => ['longitude' => null, 'galat' => 'longitude'],
            'tanpa selfie' => ['foto' => null, 'galat' => 'foto'],
            'latitude di luar jangkauan' => ['latitude' => 123, 'galat' => 'latitude'],
            'selfie berupa PDF' => ['foto' => $this->pdf('selfie.pdf'), 'galat' => 'foto'],
        ] as $nama => $ubah) {
            $galat = $ubah['galat'];
            unset($ubah['galat']);
            $data = array_filter([...$this->dataOrder(), ...$ubah], fn ($v) => $v !== null);

            $this->kirim('order', $header, $data)->assertStatus(422)->assertJsonValidationErrors($galat);
        }

        $this->assertSame(0, KegiatanAbsensi::count(), 'Tidak boleh ada catatan Order yang tidak lengkap');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], $this->watermark->panggilan);
    }

    public function test_order_dengan_akurasi_sangat_buruk_ditolak(): void
    {
        $this->kirim('order', $this->masukApi(), $this->dataOrder(['akurasi' => 5000]))
            ->assertStatus(422)->assertJsonPath('kode', 'akurasi_rendah');

        $this->assertSame(0, KegiatanAbsensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_order_kirim_ulang_dengan_kunci_sama_tidak_menggandakan_catatan_maupun_berkas(): void
    {
        $header = $this->masukApi();
        $kunci = $this->kunci();

        $this->kirim('order', $header, $this->dataOrder(['kunci' => $kunci]))->assertCreated();
        $this->kirim('order', $header, $this->dataOrder(['kunci' => $kunci]))->assertOk()->assertJsonPath('duplikat', true);

        $this->assertSame(1, KegiatanAbsensi::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertCount(1, $this->watermark->panggilan); // kiriman ulang tidak memproses foto lagi
    }

    public function test_dua_permintaan_serentak_dengan_kunci_sama_hanya_membuat_satu_catatan(): void
    {
        $k = $this->karyawan();
        $header = $this->masukApi($k);
        $kunci = $this->kunci();

        // Saat permintaan pertama masih memproses (menunggu geocoder), permintaan lain dengan kunci sama sudah tersimpan
        $this->balasGeocoder = function () use ($k, $kunci) {
            $pemenang = KegiatanAbsensi::create([
                'karyawan_id' => $k->id, 'kunci' => $kunci, 'jenis' => 'order', 'status' => 'tercatat',
                'tanggal' => '2026-11-14', 'dicatat_pada' => now(), 'tujuan' => 'Pemenang balapan',
            ]);

            \App\Models\OrderDriver::where('instruksi', $kunci)->update(['kegiatan_id' => $pemenang->id]);
            return Http::response(['address' => ['road' => 'Jalan X']]);
        };

        $this->kirim('order', $header, $this->dataOrder(['kunci' => $kunci]))->assertOk()->assertJsonPath('duplikat', true);

        $this->assertSame(1, KegiatanAbsensi::count());
        $this->assertSame('Pemenang balapan', KegiatanAbsensi::firstOrFail()->tujuan);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'Berkas dari permintaan yang kalah harus dibersihkan');
    }

    public function test_kegagalan_memproses_gambar_tidak_meninggalkan_catatan(): void
    {
        $header = $this->masukApi();

        $this->watermark->gagal = 'gd';
        $this->kirim('order', $header, $this->dataOrder())->assertStatus(500)->assertJsonPath('kode', 'server_tanpa_gd');

        $this->watermark->gagal = 'foto';
        $this->kirim('order', $header, $this->dataOrder())->assertStatus(422)->assertJsonPath('kode', 'foto_tidak_valid');

        $this->assertSame(0, KegiatanAbsensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_karyawan_yang_tidak_aktif_tidak_bisa_mengirim(): void
    {
        $k = $this->karyawan();
        $header = $this->masukApi($k);
        $k->update(['aktif' => false]); // token masih hidup, tetapi data karyawan sudah nonaktif

        $this->kirim('izin', $header, ['kategori' => 'lainnya', 'alasan' => 'Keperluan', 'kunci' => $this->kunci()])->assertForbidden()->assertJsonPath('kode', 'karyawan_tidak_aktif');
        $this->assertSame(0, KegiatanAbsensi::count());
    }

    /* -------------------------------------------------------------- izin */

    public function test_rekap_harian_menggabungkan_aktivitas_absensi_lama_dan_jadwal(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 07:32:05', 'Asia/Jakarta'));
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        foreach (['2026-11-13', '2026-11-14', '2026-11-15'] as $tgl) {
            $driver->jadwalDriver()->create(['tanggal' => $tgl, 'status_jadwal' => 'kerja', 'sumber' => 'import_pusat']);
        }
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertJsonPath('jadwal', 'kerja');
        $keputusan = [];
        foreach (range(1, 2) as $i) {
            $awal = $this->dataOrder();
            $this->kirim('order', $header, $awal)->assertCreated();
            $this->kirim('order', $header, [...$awal, 'kunci' => $this->kunci(), 'tahap' => 'selesai'])->assertCreated();
            $keputusan[] = route('admin.order.putuskan', $awal['order_id']);
        }
        Absensi::create(['karyawan_id' => $driver->id, 'tanggal' => '2026-11-14', 'status' => 'hadir']);
        \App\Models\Pengaturan::simpan('wajib_skd', '0', 'absensi');
        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'sakit', 'alasan' => 'Demam'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin());
        foreach ($keputusan as $tujuan) {
            $this->post($tujuan, ['revisi' => 2, 'tahap' => 'selesai', 'aksi' => 'setujui', 'gabungan' => 1])->assertSessionHasNoErrors();
        }
        $url = route('admin.absensi.rekap', ['dari' => '2026-11-13', 'sampai' => '2026-11-15']);
        $baris = $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Perlu diperiksa')->viewData('baris')->first();
        $this->assertSame(1, $baris['hadir']);
        $this->assertSame(2, $baris['order']);
        $this->assertSame(1, $baris['periksa']);
        $this->assertSame(0, $baris['sakit']);
        $this->assertSame(1, $baris['tanpa_penugasan']);
        $csv = $this->get($url.'&export=csv')->assertOk()->streamedContent();
        $rows = array_map(fn ($line) => str_getcsv($line, ';', '"', ''), explode("\n", trim($csv)));
        $this->assertSame('2', $rows[5][14]);
    }

    public function test_unit_order_tetap_tersedia_ketika_filter_status_mendahului_tanggal_masuk(): void
    {
        $driver = $this->karyawan(['tanggal_masuk' => '2026-11-10']);
        $halaman = $this->actingAs($this->admin())->get(route('admin.order.index', [
            'tanggal' => '2026-11-01', 'status' => 'libur',
        ]));
        $halaman->assertOk()->assertViewHas('driverTampil', fn ($daftar) => $daftar->isEmpty());
        $dom = new \DOMDocument();
        $dom->loadHTML($halaman->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertEquals($driver->jabatan_id, $xpath->evaluate('string(//select[@name="unit_id"]/option[2]/@value)'));
        $this->assertEquals($driver->id, $xpath->evaluate('string(//select[@name="karyawan_id"]/option[2]/@value)'));
    }

    public function test_order_lintas_hari_dan_persetujuan_gabungan(): void
    {
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        $awal = $this->dataOrder();
        $akhir = [...$awal, 'kunci' => $this->kunci(), 'tahap' => 'selesai'];
        $this->kirim('order', $header, $akhir)->assertConflict();
        $this->kirim('order', $header, $awal)->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-11-15 01:00', 'Asia/Jakarta'));
        $this->kirim('order', $header, $akhir)->assertCreated();
        $this->kirim('order', $header, $akhir)->assertOk()->assertJsonPath('duplikat', true);
        $this->getJson('/api/aktivitas', $header)->assertJsonCount(2, 'data');
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertJsonCount(2, 'pemeriksaan_order.0.bukti');
        $url = route('admin.order.putuskan', $awal['order_id']);
        $data = ['revisi' => 2, 'tahap' => 'selesai', 'aksi' => 'setujui', 'gabungan' => 1];
        $this->actingAs($this->hrd())->post($url, $data)->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.order.pemeriksaan'))->assertOk()->assertSee('Setujui Berangkat & Selesai');
        $this->post($url, [...$data, 'revisi' => 1])->assertSessionHasErrors('aksi');
        $this->post($url, [...$data, 'gabungan' => 0])->assertSessionHasErrors('aksi');
        $this->assertDatabaseCount('catatan_bukti_order', 0);
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('catatan_bukti_order', 2);
        $this->assertSame(2, KegiatanAbsensi::where('status', 'disetujui')->count());
        $this->get(route('admin.order.pemeriksaan'))->assertDontSee($awal['tujuan']);
        $harian = $this->get(route('admin.kegiatan.index', ['dari'=>'2026-11-15', 'sampai'=>'2026-11-15']))->assertOk();
        $this->assertCount(2, $harian->viewData('orderHarian')->get($driver->id)->first()->bukti);
        $rekap = $this->get(route('admin.absensi.rekap', ['dari' => '2026-11-14', 'sampai' => '2026-11-15']))->viewData('baris')->first();
        $this->assertSame(1, $rekap['hadir']);
        $this->assertSame(1, $rekap['order']);
        $this->actingAs($driver->user);
        $this->getJson('/api/aktivitas')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.tahap_order', 'selesai')->assertJsonPath('ringkasan.order', 1);
    }

    public function test_penolakan_dan_klarifikasi_berangkat_mengunci_persetujuan_selesai(): void
    {
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        $awal = $this->dataOrder();
        $this->kirim('order', $header, $awal)->assertCreated();
        $this->kirim('order', $header, [...$awal, 'kunci' => $this->kunci(), 'tahap' => 'selesai'])->assertCreated();
        $order = $awal['order_id'];
        $url = route('admin.order.putuskan', $order);
        $admin = $this->admin();
        $this->actingAs($admin);
        $keputusan = ['revisi' => 2, 'tahap' => 'berangkat', 'aksi' => 'tolak'];
        $this->post($url, $keputusan)->assertSessionHasErrors('alasan');
        $this->post($url, [...$keputusan, 'alasan' => 'Tujuan foto berbeda'])->assertSessionHasNoErrors();
        $selesai = ['tahap' => 'selesai', 'aksi' => 'setujui', 'gabungan' => 1];
        $this->post($url, [...$selesai, 'revisi' => 3])->assertSessionHasErrors('aksi');
        $this->get(route('admin.order.pemeriksaan'))->assertSee('Tinjau Bukti Berangkat')->assertDontSee('Setujui Berangkat & Selesai');
        $this->post($url, [...$keputusan, 'aksi' => 'klarifikasi', 'revisi' => 3, 'alasan' => 'Jelaskan lokasi foto'])->assertSessionHasNoErrors();
        $jawaban = ['revisi' => 4, 'jawaban' => 'Mengikuti instruksi pindah lokasi', 'lampiran' => $this->pdf()];
        $balas = "/api/aktivitas/order/$order/berangkat/klarifikasi";
        $this->actingAs($this->karyawan()->user)->postJson($balas, $jawaban)->assertNotFound();
        $this->actingAs($driver->user)->postJson($balas, $jawaban)->assertOk();
        $this->postJson($balas, [...$jawaban, 'revisi' => 5])->assertConflict();
        $this->getJson('/api/aktivitas/ringkasan')->assertJsonPath('pemeriksaan_order.0.bukti.0.aksi_terakhir', 'jawaban');
        $this->actingAs($admin)->post($url, [...$selesai, 'revisi' => 5])->assertSessionHasErrors('aksi');
        $this->post($url, [...$keputusan, 'aksi' => 'setujui', 'revisi' => 5])->assertSessionHasErrors('alasan');
        $this->post($url, [...$keputusan, 'aksi' => 'setujui', 'revisi' => 5, 'alasan' => 'PT membenarkan perubahan lokasi'])->assertSessionHasNoErrors();
        $this->get(route('admin.order.pemeriksaan'))->assertSee('Setujui Selesai')->assertSee($jawaban['jawaban']);
        $this->post($url, [...$selesai, 'revisi' => 6, 'gabungan' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('catatan_bukti_order', 5);
        $this->assertCount(3, Storage::disk('local')->allFiles());
    }

    public function test_hadir_tetap_satu_saat_bukti_selesai_ditolak(): void
    {
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        $awal = $this->dataOrder();
        $this->kirim('order', $header, $awal)->assertCreated();
        $this->kirim('order', $header, [...$awal, 'kunci' => $this->kunci(), 'tahap' => 'selesai'])->assertCreated();
        $url = route('admin.order.putuskan', $awal['order_id']);
        $rekap = route('admin.absensi.rekap', ['quick' => 'hari_ini']);
        $this->actingAs($this->admin());
        $baris = $this->get($rekap)->viewData('baris')->first();
        $this->assertSame(0, $baris['hadir']);
        $this->assertSame(0, $baris['order']);
        $this->post($url, ['tahap' => 'berangkat', 'aksi' => 'setujui', 'revisi' => 2])->assertSessionHasNoErrors();
        $this->post($url, ['tahap' => 'selesai', 'aksi' => 'tolak', 'alasan' => 'Foto di tujuan tidak jelas', 'revisi' => 3])->assertSessionHasNoErrors();
        $baris = $this->get($rekap)->viewData('baris')->first();
        $this->assertSame(1, $baris['hadir']);
        $this->assertSame(0, $baris['order']);
        $this->assertSame(0, $baris['alpa']);
        $this->actingAs($driver->user)->getJson('/api/aktivitas')->assertJsonCount(2, 'data')->assertJsonPath('data.0.status', 'ditolak');
        $this->getJson('/api/aktivitas/ringkasan')->assertJsonPath('pemeriksaan_order.0.bukti.1.alasan_penolakan', 'Foto di tujuan tidak jelas');
    }

    public function test_libur_dibaca_dari_jadwal(): void
    {
        $this->kirim('izin', $this->masukApi(), ['kunci' => $this->kunci(), 'kategori' => 'libur'])
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal');
        $this->assertDatabaseCount('kegiatan_absensi', 0);
    }

    public function test_izin_sakit_ditolak_tanpa_skd(): void
    {
        $header = $this->masukApi();

        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'sakit'])
            ->assertStatus(422)->assertJsonPath('kode', 'skd_wajib');
        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'sakit', 'alasan' => 'demam'])
            ->assertStatus(422)->assertJsonPath('kode', 'skd_wajib');

        $this->assertSame(0, KegiatanAbsensi::count());
    }

    public function test_foto_profil_bisa_diganti_dan_dihapus_hanya_oleh_pemilik(): void
    {
        $driver = $this->karyawan();
        $header = $this->masukApi($driver);
        $url = '/api/profil/foto';
        $this->postJson($url, ['foto' => $this->png()], $header)->assertOk();
        $awal = $driver->fresh()->foto_profil;
        $this->get($url, $header)->assertOk();
        $this->postJson($url, ['foto' => $this->png()], $header)->assertOk();
        Storage::disk('local')->assertMissing($awal);
        $path = $driver->fresh()->foto_profil;
        $lain = $this->masukApi($this->karyawan());
        $this->get($url, $lain)->assertNotFound();
        $this->deleteJson($url, [], $lain)->assertOk();
        Storage::disk('local')->assertExists($path);
        $this->deleteJson($url, [], $this->masukApi($driver))->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_selfie_order_hanya_dapat_diakses_driver_pemilik(): void
    {
        $header = $this->masukApi();
        $id = $this->kirim('order', $header, $this->dataOrder())->assertCreated()->json('kegiatan.id');
        $url = "/api/aktivitas/order/$id/foto";
        $this->get($url, $header)->assertOk();
        $this->get($url, $this->masukApi($this->karyawan()))->assertNotFound();
    }

    public function test_izin_sakit_dengan_skd_valid_tersimpan_privat(): void
    {
        $k = $this->karyawan();
        $this->kirim('izin', $this->masukApi($k), ['kunci' => $this->kunci(), 'kategori' => 'sakit', 'alasan' => 'Demam', 'lampiran' => $this->pdf('skd.pdf')])
            ->assertCreated()->assertJsonPath('kegiatan.status', 'menunggu')->assertJsonPath('kegiatan.ada_lampiran', true);

        $c = KegiatanAbsensi::firstOrFail();
        $this->assertStringStartsWith('izin/'.$k->id.'/2026-11-14/skd-', $c->lampiran);
        $this->assertStringEndsWith('.pdf', $c->lampiran);          // ekstensi dari ISI berkas, bukan nama kiriman
        Storage::disk('local')->assertExists($c->lampiran);
        $this->assertStringNotContainsString('skd.pdf', $c->lampiran); // nama dari pengguna tidak dipakai

        $this->actingAs($this->admin())->get(route('admin.izin.index'))->assertOk()->assertSee('Lihat SKD');
        $this->post(route('admin.izin.setujui', $c))->assertSessionHas('success');
        $this->assertSame(StatusKegiatan::Disetujui, $c->fresh()->status);

        // SKD berupa foto juga boleh
        $this->kirim('izin', $this->masukApi($k), ['kunci' => $this->kunci(), 'kategori' => 'sakit', 'alasan' => 'Demam', 'lampiran' => $this->png('skd.png')])
            ->assertCreated();
    }

    public function test_lampiran_skd_yang_tidak_sah_ditolak(): void
    {
        $header = $this->masukApi();
        $palsuPdf = UploadedFile::fake()->createWithContent('skd.pdf', 'ini bukan pdf, hanya teks biasa yang cukup panjang untuk lolos ukuran minimal berkas');
        $skrip = UploadedFile::fake()->createWithContent('skd.php', "<?php echo 'x'; // ".str_repeat('a', 200));
        $kosong = UploadedFile::fake()->createWithContent('skd.pdf', '');

        foreach (['PDF palsu (isi teks)' => $palsuPdf, 'skrip PHP' => $skrip, 'berkas kosong' => $kosong] as $nama => $berkas) {
            $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'sakit', 'alasan' => 'Demam', 'lampiran' => $berkas])
                ->assertStatus(422);
        }

        $this->assertSame(0, KegiatanAbsensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_izin_lain_lain_wajib_alasan_dan_menunggu_keputusan(): void
    {
        $header = $this->masukApi();

        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'lainnya'])
            ->assertStatus(422)->assertJsonPath('kode', 'alasan_wajib');
        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'lainnya', 'alasan' => 'ya'])
            ->assertStatus(422)->assertJsonPath('kode', 'alasan_wajib');
        $this->assertSame(0, KegiatanAbsensi::count());

        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'lainnya', 'alasan' => 'Rumah keluarga terkena banjir'])
            ->assertCreated()->assertJsonPath('kegiatan.status', 'menunggu')
            ->assertJsonPath('kegiatan.status_label', 'Menunggu Keputusan');

        $c = KegiatanAbsensi::firstOrFail();
        $this->assertSame(StatusKegiatan::Menunggu, $c->status);
        $this->assertNull($c->pengganti_id);
        $this->assertSame('Rumah keluarga terkena banjir', $c->alasan);
    }

    public function test_kategori_izin_tidak_dikenal_ditolak(): void
    {
        $this->kirim('izin', $this->masukApi(), ['kunci' => $this->kunci(), 'kategori' => 'cuti'])
            ->assertStatus(422)->assertJsonValidationErrors('kategori');
    }

    public function test_karyawan_melihat_hasil_keputusan_di_ringkasan(): void
    {
        $k = $this->karyawan();
        $pengganti = $this->karyawan();
        $header = $this->masukApi($k);
        $admin = $this->admin();

        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'lainnya', 'alasan' => 'Keperluan keluarga mendadak'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertOk()
            ->assertJsonPath('izin_lainnya.0.status', 'menunggu');

        $izin = KegiatanAbsensi::firstOrFail();
        $this->actingAs($admin)->post(route('admin.izin.setujui', $izin), ['pengganti_id' => $pengganti->id])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertOk()
            ->assertJsonPath('izin_lainnya.0.status', 'disetujui')
            ->assertJsonPath('izin_lainnya.0.pengganti', $pengganti->nama);

        // Pengajuan kedua ditolak
        $this->app['auth']->forgetGuards();
        $this->kirim('izin', $header, ['kunci' => $this->kunci(), 'kategori' => 'lainnya', 'alasan' => 'Urusan pribadi lain'])->assertCreated();
        $kedua = KegiatanAbsensi::latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.izin.tolak', $kedua), ['alasan_penolakan' => 'Belum ada pengganti'])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertOk()
            ->assertJsonPath('izin_lainnya.0.status', 'ditolak')
            ->assertJsonPath('izin_lainnya.0.alasan_penolakan', 'Belum ada pengganti');
    }

    /* ----------------------------------------------------- ringkasan/riwayat */

    public function test_riwayat_izin_dan_skd_dibatasi_ke_driver_pemilik(): void
    {
        $saya = $this->karyawan();
        $lain = $this->karyawan();
        foreach ([$saya, $lain] as $pegawai) {
            for ($hari = 1; $hari <= 8; $hari++) {
                $izin = $pegawai->kegiatan()->create([
                    'jenis' => 'izin', 'kategori_izin' => 'sakit', 'status' => 'tercatat',
                    'tanggal' => sprintf('2026-11-%02d', $hari), 'dicatat_pada' => now(),
                    'kunci' => $this->kunci(), 'lampiran' => 'surat/skd.pdf',
                ]);
            }
            if ($pegawai->is($saya)) {
                $milikSaya = $izin->id;
            }
        }
        Storage::disk('local')->put('surat/skd.pdf', 'contoh');
        $header = $this->masukApi($saya);
        $url = '/api/aktivitas/izin';
        $this->getJson($url, $header)->assertOk()->assertJsonCount(7, 'data')
            ->assertJsonPath('meta.total', 8)->assertJsonPath('data.0.id', $milikSaya);
        $this->getJson($url.'?page=2', $header)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'?kategori=sakit&tanggal=2026-11-03', $header)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'?kategori=libur', $header)->assertOk()->assertJsonCount(0, 'data');
        $this->get($url."/{$milikSaya}/skd", $header)->assertOk()->assertDownload();
        $this->get($url."/{$izin->id}/skd", $header)->assertNotFound();
    }

    public function test_ringkasan_dan_riwayat_hanya_milik_karyawan_yang_login(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 07:32:05', 'Asia/Jakarta'));
        $saya = $this->karyawan();
        $lain = $this->karyawan();
        $header = $this->masukApi($saya);

        foreach ([$saya, $lain] as $pegawai) {
            $pegawai->kegiatan()->create(['jenis' => 'order', 'status' => 'tercatat', 'tanggal' => '2026-11-14', 'dicatat_pada' => now(), 'kunci' => $this->kunci()]);
            $pegawai->kegiatan()->create(['jenis' => 'standby', 'status' => 'tercatat', 'tanggal' => '2026-11-14', 'dicatat_pada' => now(), 'kunci' => $this->kunci()]);
        }
        Absensi::create(['karyawan_id' => $saya->id, 'tanggal' => '2026-11-03', 'status' => 'hadir', 'jam_masuk' => '07:50:00']);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas/ringkasan', $header)->assertOk()
            ->assertJsonCount(1, 'hari_ini')->assertJsonPath('tanggal', '2026-11-14');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas?bulan=2026-11', $header)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('ringkasan.order', 1)->assertJsonMissingPath('ringkasan.standby')
            ->assertJsonMissingPath('absensi_lama');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/aktivitas?bulan=bukan-bulan', $header)->assertStatus(422);
    }
}
