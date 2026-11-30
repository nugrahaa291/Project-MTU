<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\KegiatanAbsensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

class NotifikasiPanelTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_notifikasi_lamaran_dibaca_per_petugas_dan_kembali_ke_detail(): void
    {
        $admin = $this->admin();
        $hrd = $this->hrd();
        $lamaran = $this->lamaran($this->lowongan());
        $url = route('panel.notifikasi');
        $adminItem = $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonCount(1)->json('0');
        $hrdItem = $this->actingAs($hrd)->getJson($url)->assertOk()->assertJsonCount(1)->json('0');

        $this->post($adminItem['buka'])->assertNotFound();
        $this->post($hrdItem['buka'])->assertRedirect(route('hrd.lamaran.show', $lamaran));
        $this->getJson($url)->assertExactJson([]);
        $this->actingAs($admin)->getJson($url)->assertJsonCount(1);
    }

    public function test_izin_hanya_muncul_untuk_admin_yang_masih_berhak(): void
    {
        $admin = $this->admin();
        $hrd = $this->hrd();
        $pegawai = $this->karyawan();
        KegiatanAbsensi::create(['karyawan_id' => $pegawai->id, 'kunci' => 'izin-panel',
            'jenis' => 'izin', 'kategori_izin' => 'lainnya', 'tanggal' => today(), 'dicatat_pada' => now(), 'status' => 'menunggu']);
        $url = route('panel.notifikasi');
        $this->actingAs($pegawai->user)->getJson($url)->assertForbidden();
        $this->actingAs($hrd)->getJson($url)->assertExactJson([]);
        $item = $this->actingAs($admin)->getJson($url)->assertJsonCount(1)->json('0');
        $admin->forceFill(['role' => Role::Hrd])->save();
        $this->getJson($url)->assertExactJson([]);
        $this->post($item['buka'])->assertNotFound();
    }
}
