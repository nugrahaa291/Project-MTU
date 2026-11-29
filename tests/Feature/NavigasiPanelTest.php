<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanData;
use Tests\TestCase;

class NavigasiPanelTest extends TestCase
{
    use RefreshDatabase, SiapkanData;

    public function test_menu_dan_tab_mengarah_ke_halaman_sesuai_peran(): void
    {
        foreach (['admin' => $this->admin(), 'hrd' => $this->hrd()] as $peran => $user) {
            $this->actingAs($user);
            $dashboard = route("$peran.dashboard");
            $kunjungi = [$dashboard];
            $dikunjungi = [];
            while ($url = array_pop($kunjungi)) {
                if (isset($dikunjungi[$url])) {
                    continue;
                }
                $dikunjungi[$url] = true;
                $html = $this->get($url)->assertOk()->getContent();
                $dom = new DOMDocument;
                $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
                $xpath = new DOMXPath($dom);
                $menu = $xpath->query('//aside[@id="sidebar"]//nav/a[not(@target)]');
                $this->assertCount($peran === 'admin' ? 6 : 3, $menu);
                $this->assertCount(1, $xpath->query('//aside//a[@aria-current="page"]'));
                $tabs = $xpath->query('//main/nav[@data-panel-tabs]/a');
                if ($tabs->length) {
                    $this->assertCount(1, $xpath->query('//main/nav[@data-panel-tabs]/a[@aria-current="page"]'));
                }
                foreach ([$menu, $tabs, $xpath->query('//a[@data-arsip-absensi]')] as $links) {
                    foreach ($links as $link) {
                        $tujuan = $link->getAttribute('href');
                        $this->assertStringStartsWith($dashboard, $tujuan);
                        $kunjungi[] = $tujuan;
                    }
                }
            }
            $this->assertCount($peran === 'admin' ? 15 : 5, $dikunjungi);
        }
    }
}
