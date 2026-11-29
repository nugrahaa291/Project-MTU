<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\OrderDriver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderDriverController extends Controller
{
    public function index(Request $request): View
    {
        $tanggal = $request->validate(['tanggal' => ['nullable', 'date_format:Y-m-d']])['tanggal'] ?? now(config('absensi.timezone'))->toDateString();
        $driver = Karyawan::aktif()->whereDate('tanggal_masuk', '<=', $tanggal)->withExists([
            'jadwalLibur as libur' => fn ($q) => $q->whereDate('tanggal', $tanggal),
            'kegiatan as selesai_dilaporkan' => fn ($q) => $q->whereDate('tanggal', $tanggal)->where('tahap_order', 'selesai')->whereIn('status', ['menunggu', 'klarifikasi']),
            'kegiatan as izin' => fn ($q) => $q->whereDate('tanggal', $tanggal)->where('jenis', 'izin')->whereIn('status', ['tercatat', 'disetujui']),
            'kegiatan as izin_menunggu' => fn ($q) => $q->whereDate('tanggal', $tanggal)->where('jenis', 'izin')->where('status', 'menunggu'),
        ])->orderBy('nama')->get();
        $berjalan = OrderDriver::sedangBerjalan()->pluck('karyawan_id')->flip();
        $jadwal = OrderDriver::whereNull('dibatalkan_pada')->whereNull('kegiatan_id')->whereDate('berangkat', $tanggal)->orderBy('berangkat')->get()->groupBy('karyawan_id');
        return view('admin.order-driver', [
            'driver' => $driver, 'tanggal' => $tanggal, 'berjalan' => $berjalan, 'jadwal' => $jadwal,
            'daftar' => OrderDriver::with(['karyawan', 'bukti'])->latest('berangkat')->latest('id')->paginate(25),
        ]);
    }

    public function pemeriksaan(Request $request): View
    {
        $daftar = OrderDriver::with(['karyawan', 'bukti.catatanBukti.petugas'])
            ->when($request->filled('order_id'), fn ($q) => $q->whereKey($request->integer('order_id')))
            ->whereHas('bukti', function ($query) use ($request) {
                if (! $request->filled('order_id') && ! $request->boolean('semua')) {
                    $query->whereIn('status', ['menunggu', 'klarifikasi']);
                }
            })
            ->latest('berangkat')->latest('id')->paginate(15);

        return view('admin.pemeriksaan-order', compact('daftar'));
    }

    public function putuskan(Request $request, OrderDriver $order, \App\Services\PemeriksaanOrder $service): RedirectResponse
    {
        $data = $request->validate([
            'revisi' => ['required', 'integer', 'min:0'],
            'tahap' => ['required', 'in:berangkat,selesai'],
            'aksi' => ['required', 'in:setujui,klarifikasi,tolak'],
            'gabungan' => ['sometimes', 'boolean'],
            'alasan' => ['nullable', 'string', 'max:1000'],
        ]);
        $service->putuskan($order, $request->user(), $data);

        return back()->with('success', 'Keputusan pemeriksaan tersimpan.');
    }

    public function lampiran(\App\Models\CatatanBuktiOrder $catatan)
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($catatan->lampiran && $disk->exists($catatan->lampiran), 404);

        return $disk->response($catatan->lampiran, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function surat(OrderDriver $order)
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($order->surat_jalan && $disk->exists($order->surat_jalan), 404);

        return $disk->download($order->surat_jalan, 'surat-jalan-'.$order->id.'.'.pathinfo($order->surat_jalan, PATHINFO_EXTENSION));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'karyawan_id' => ['required', 'integer', 'exists:karyawan,id'],
            'pemberi_instruksi' => ['required', 'string', 'max:255'],
            'nomor_surat' => ['required', 'string', 'max:100'],
            'surat_jalan' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'instruksi' => ['required', 'string', 'max:255'],
            'tujuan' => ['required', 'string', 'min:3', 'max:255'],
            'berangkat' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        $tanggal = substr($data['berangkat'], 0, 10);
        $data['berangkat'] = str_replace('T', ' ', $data['berangkat']).':00';
        $path = null;
        try {
            DB::transaction(function () use ($request, $data, $tanggal, &$path) {
                $driver = Karyawan::lockForUpdate()->findOrFail($data['karyawan_id']);
                if (! $driver->aktif || $driver->tanggal_masuk->toDateString() > $tanggal ||
                    $data['berangkat'] < now(config('absensi.timezone'))->startOfMinute()->format('Y-m-d H:i:s') ||
                    $driver->jadwalLibur()->whereDate('tanggal', $tanggal)->exists() ||
                    $driver->kegiatan()->whereDate('tanggal', $tanggal)->where('jenis', 'izin')->whereIn('status', ['menunggu', 'tercatat', 'disetujui'])->exists()) {
                    throw ValidationException::withMessages(['berangkat' => 'Periksa waktu keberangkatan, masa kerja, jadwal libur, dan izin driver.']);
                }
                if ($tanggal === now(config('absensi.timezone'))->toDateString() && OrderDriver::sedangBerjalan()->where('karyawan_id', $driver->id)->exists()) {
                    throw ValidationException::withMessages(['berangkat' => 'Driver sedang menjalankan order. Tunggu laporan selesai.']);
                }
                if (OrderDriver::where('karyawan_id', $driver->id)->where('berangkat', $data['berangkat'])->whereNull('dibatalkan_pada')->exists()) {
                    throw ValidationException::withMessages(['berangkat' => 'Driver sudah memiliki order pada jam tersebut.']);
                }
                $path = $request->file('surat_jalan')->store('order/surat-jalan', 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['surat_jalan' => 'Surat gagal disimpan. Silakan unggah kembali.']);
                }
                $data['surat_jalan'] = $path;
                OrderDriver::create([...$data, 'dibuat_oleh' => $request->user()->id]);
            });
        } catch (\Throwable $e) {
            if ($path) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'Order dijadwalkan dan tersedia di akun driver.');
    }

    public function batalkan(OrderDriver $order): RedirectResponse
    {
        $jumlah = OrderDriver::whereKey($order->id)->whereNull('kegiatan_id')->whereNull('dibatalkan_pada')
            ->update(['dibatalkan_pada' => now()]);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Order dibatalkan.' : 'Status order sudah berubah.');
    }
}
