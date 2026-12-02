<?php

namespace App\Http\Controllers\Api;

use App\Enums\KategoriIzin;
use App\Http\Controllers\Controller;
use App\Http\Resources\KegiatanResource;
use App\Models\KegiatanAbsensi;
use App\Services\AbsensiService;
use App\Services\KegiatanAbsensiService;
use App\Models\OrderDriver;
use App\Models\CatatanBuktiOrder;
use App\Enums\StatusKegiatan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API alur absensi baru. Identitas karyawan SELALU dari token (akun yang login), tidak pernah dari data kiriman.
 */
class AktivitasController extends Controller
{
    public function __construct(private KegiatanAbsensiService $service, private AbsensiService $waktu)
    {
    }

    /** Data untuk halaman utama: aktivitas hari ini dan status pengajuan izin lain-lain. */
    public function ringkasan(Request $request): JsonResponse
    {
        $karyawan = $request->user()->karyawan;
        $sekarang = $this->waktu->sekarang();

        $hariIni = KegiatanAbsensi::whereIn('jenis', ['order', 'izin'])->where('karyawan_id', $karyawan->id)
            ->whereDate('tanggal', $sekarang->toDateString())
            ->latest('dicatat_pada')->latest('id')->get();

        $this->lengkapiTahapOrder($hariIni, $karyawan->id);
        $izinLainnya = KegiatanAbsensi::with('pengganti')
            ->where('karyawan_id', $karyawan->id)
            ->whereIn('kategori_izin', [KategoriIzin::Lainnya->value, KategoriIzin::Libur->value])
            ->latest('dicatat_pada')->latest('id')->limit(5)->get();

        $menggantikan = $karyawan->penugasanPengganti()->whereDate('tanggal', $sekarang->toDateString())->with('karyawan')->get()->pluck('karyawan.nama')
            ->merge(KegiatanAbsensi::where('pengganti_id', $karyawan->id)->where('status', 'disetujui')
                ->whereDate('tanggal', $sekarang->toDateString())->with('karyawan')->get()->pluck('karyawan.nama'))->unique()->values();
        $jadwal = $karyawan->jadwalDriver()->whereDate('tanggal', $sekarang->toDateString())->value('status_jadwal');

        $orderDriver = OrderDriver::where('karyawan_id', $karyawan->id)
                ->whereNull('dibatalkan_pada')->whereNull('kegiatan_id')->whereDate('berangkat', '>=', $sekarang->toDateString())
                ->orderBy('berangkat')->get(['id', 'berangkat', 'tujuan', 'instruksi', 'pemberi_instruksi']);
        $adaOrderHariIni = $orderDriver->contains(fn ($tugas) => substr($tugas->berangkat, 0, 10) === $sekarang->toDateString());

        return response()->json([
            'tanggal' => $sekarang->toDateString(),
            'waktu_server' => $sekarang->toIso8601String(),
            'pemeriksaan_order' => OrderDriver::where('karyawan_id', $karyawan->id)->whereHas('bukti')
                ->whereDoesntHave('bukti', fn ($q) => $q->where('tahap_order', 'selesai')->where('status', 'disetujui'))
                ->with(['bukti' => fn ($q) => $q->select('id', 'order_driver_id', 'status', 'tahap_order', 'alasan_penolakan', 'dicatat_pada', 'tanggal', 'foto')
                    ->addSelect(['aksi_terakhir' => CatatanBuktiOrder::select('aksi')->whereColumn('kegiatan_id', 'kegiatan_absensi.id')->latest('id')->limit(1)])])
                ->latest('berangkat')->get(['id', 'revisi', 'berangkat', 'tujuan', 'instruksi'])->each(function ($order) {
                    $order->bukti->each(function ($bukti) {
                        $bukti->jam = $bukti->waktuWib()->format('H:i:s');
                        $bukti->ada_foto = filled($bukti->foto);
                        $bukti->makeHidden('foto');
                    });
                }),
            'order_driver' => $orderDriver->map(fn (OrderDriver $order) => [...$order->toArray(), 'kode_order' => $order->kodeOrder()]),
            'jadwal' => $jadwal ?? (($adaOrderHariIni || $menggantikan->isNotEmpty() || $hariIni->contains(fn ($k) => $k->jenis === \App\Enums\JenisKegiatan::Order)) ? 'kerja' : null),
            'menggantikan' => $menggantikan,
            'zona_waktu' => config('absensi.timezone'),
            'wajib_skd' => \App\Models\Pengaturan::ambil('wajib_skd', '1') === '1',
            'wajib_pengganti' => \App\Models\Pengaturan::ambil('wajib_pengganti', '1') === '1',
            'hari_ini' => KegiatanResource::collection($hariIni),
            'izin_lainnya' => KegiatanResource::collection($izinLainnya),
        ]);
    }

    public function kalenderLibur(Request $request, \App\Services\DaftarLibur $libur): JsonResponse
    {
        $data = $request->validate(['bulan' => ['required', 'date_format:Y-m']]);
        $awal = CarbonImmutable::parse($data['bulan'].'-01');
        $baris = $libur->ambil($awal->toDateString(), $awal->endOfMonth()->toDateString(), $request->user()->karyawan->id);
        return response()->json(['data' => $baris->map(fn ($row) => [
            'tanggal' => $row['tanggal'], 'status' => $row['status'],
        ])]);
    }

    public function daftarIzin(Request $request)
    {
        $filter = $request->validate([
            'kategori' => ['nullable', Rule::enum(KategoriIzin::class)],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $izin = $request->user()->karyawan->kegiatan()->where('jenis', 'izin')
            ->with(['pengganti', 'pemutus'])
            ->when($filter['kategori'] ?? null, fn ($q, $v) => $q->where('kategori_izin', $v))
            ->when($filter['tanggal'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', $v))
            ->orderByDesc('tanggal')->orderByDesc('dicatat_pada')->orderByDesc('id')->paginate(7);

        return KegiatanResource::collection($izin);
    }

    public function foto(Request $request, int $id)
    {
        $bukti = $request->user()->karyawan->kegiatan()->where('jenis', 'order')->findOrFail($id);
        $disk = Storage::disk('local');
        abort_unless($bukti->foto && $disk->exists($bukti->foto), 404);

        return $disk->response($bukti->foto, null, ['Cache-Control' => 'private, no-store']);
    }

    public function skd(Request $request, int $id)
    {
        $izin = $request->user()->karyawan->kegiatan()->where('jenis', 'izin')
            ->where('kategori_izin', 'sakit')->findOrFail($id);
        $disk = Storage::disk('local');
        abort_unless($izin->lampiran && $disk->exists($izin->lampiran), 404);

        return $disk->download($izin->lampiran, 'SKD-'. $id .'.'.pathinfo($izin->lampiran, PATHINFO_EXTENSION),
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function order(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->aturanKunci(),
            'tahap' => ['sometimes', 'required', 'in:berangkat,selesai'],
            'order_id' => ['required', 'integer', 'min:1'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'akurasi' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'tujuan.required' => 'Lokasi tujuan pengantaran wajib diisi.',
            'foto.required' => 'Foto selfie wajib diambil.',
            'latitude.required' => 'Lokasi HP belum terbaca.',
            'longitude.required' => 'Lokasi HP belum terbaca.',
        ]);

        [$catatan, $baru] = $this->service->order(
            $request->user()->karyawan,
            $data['kunci'],
            (int) $data['order_id'],
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['akurasi']) ? (float) $data['akurasi'] : null,
            $request->file('foto'),
            $data['tahap'] ?? 'berangkat',
        );

        return $this->balasan($catatan, $baru, 'Bukti dikirim untuk pemeriksaan Admin.');
    }

    public function klarifikasi(Request $request, OrderDriver $order, string $tahap): JsonResponse
    {
        abort_unless($order->karyawan_id === $request->user()->karyawan->id, 404);
        $data = $request->validate([
            'revisi' => ['required', 'integer'], 'jawaban' => ['required', 'string', 'max:1000'],
            'lampiran' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $path = null;
        try {
            DB::transaction(function () use ($order, $tahap, $request, $data, &$path) {
                $order = $order->newQuery()->lockForUpdate()->findOrFail($order->id);
                $bukti = $order->bukti()->where('tahap_order', $tahap)->firstOrFail();
                abort_unless($bukti->status === StatusKegiatan::Klarifikasi && $order->revisi == $data['revisi'], 409, 'Status berubah. Muat kembali pemeriksaan.');
                abort_if($bukti->catatanBukti()->reorder('id', 'desc')->value('aksi') === 'jawaban', 409, 'Jawaban sebelumnya sedang diperiksa.');
                $path = $request->file('lampiran')?->store('order/klarifikasi', 'local');
                if ($path === false) {
                    throw new \RuntimeException('Lampiran gagal disimpan.');
                }
                $bukti->catatanBukti()->create(['user_id' => $request->user()->id, 'aksi' => 'jawaban', 'pesan' => $data['jawaban'], 'lampiran' => $path]);
                $order->increment('revisi');
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return response()->json(['message' => 'Jawaban diterima untuk ditinjau Admin.']);
    }

    public function izin(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->aturanKunci(),
            'tanggal' => ['exclude_unless:kategori,libur', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$this->waktu->sekarang()->toDateString()],
            'kategori' => ['required', Rule::enum(KategoriIzin::class)],
            'alasan' => ['nullable', 'string', 'max:1000'],
            'lampiran' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.(int) config('absensi.izin.maks_lampiran_kb', 5120)],
        ], [
            'lampiran.mimes' => 'SKD harus berupa foto (JPG/PNG) atau PDF.',
            'lampiran.max' => 'Ukuran SKD terlalu besar.',
        ]);

        $kategori = KategoriIzin::from($data['kategori']);

        [$catatan, $baru] = $this->service->izin(
            $request->user()->karyawan,
            $data['kunci'],
            $kategori,
            $data['alasan'] ?? null,
            $request->file('lampiran'),
            $data['tanggal'] ?? null,
        );

        $pesan = $catatan->status === StatusKegiatan::Menunggu
            ? 'Pengajuan izin terkirim. Status: Menunggu Keputusan admin.'
            : 'Izin '.$kategori->label().' tercatat.';

        return $this->balasan($catatan, $baru, $pesan);
    }

    /** Riwayat per bulan: order dan izin milik driver. */
    public function riwayat(Request $request): JsonResponse
    {
        $request->validate(['bulan' => ['nullable', 'date_format:Y-m']]);

        $bulan = $request->input('bulan', $this->waktu->sekarang()->format('Y-m'));
        $awal = CarbonImmutable::createFromFormat('Y-m-d', $bulan.'-01')->startOfMonth();
        $rentang = [$awal->toDateString(), $awal->endOfMonth()->toDateString()];
        $karyawan = $request->user()->karyawan;

        $baru = KegiatanAbsensi::with(['pengganti', 'pemutus'])->whereIn('jenis', ['order', 'izin'])
            ->where('karyawan_id', $karyawan->id)
            ->whereDate('tanggal', '>=', $rentang[0])->whereDate('tanggal', '<=', $rentang[1])
            ->orderByDesc('dicatat_pada')->orderByDesc('id')->get();

        $this->lengkapiTahapOrder($baru, $karyawan->id);

        return response()->json([
            'bulan' => $bulan,
            'ringkasan' => $baru->reject(fn ($bukti) => $bukti->tahap_order === 'berangkat')->groupBy(fn ($k) => $k->jenis->value)->map->count(),
            'data' => KegiatanResource::collection($baru),
        ]);
    }

    private function lengkapiTahapOrder($baris, int $karyawanId): void
    {
        $ids = $baris->pluck('order_driver_id')->filter()->unique();
        if ($ids->isEmpty()) {
            return;
        }
        $bukti = KegiatanAbsensi::where('karyawan_id', $karyawanId)->whereIn('order_driver_id', $ids)
            ->get()->groupBy('order_driver_id');
        foreach ($baris as $row) {
            if ($row->order_driver_id) {
                $row->setRelation('pasangan', $bukti[$row->order_driver_id]->where('id', '!=', $row->id)->values());
            }
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function aturanKunci(): array
    {
        return ['kunci' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/']];
    }

    private function balasan(KegiatanAbsensi $catatan, bool $baru, string $pesan): JsonResponse
    {
        $catatan->loadMissing('pengganti');

        return response()->json([
            'message' => $baru ? $pesan : 'Kiriman ini sudah tercatat sebelumnya (tidak dicatat dua kali).',
            'duplikat' => ! $baru,
            'kegiatan' => new KegiatanResource($catatan),
        ], $baru ? 201 : 200);
    }
}
