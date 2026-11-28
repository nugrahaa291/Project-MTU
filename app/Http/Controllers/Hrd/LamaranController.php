<?php

namespace App\Http\Controllers\Hrd;

use App\Enums\StatusLamaran;
use App\Exceptions\RekrutmenException;
use App\Http\Controllers\Controller;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Services\RekrutmenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LamaranController extends Controller
{
    public function __construct(private RekrutmenService $rekrutmen) {}

    public function index(Request $request): View
    {
        $lamaran = Lamaran::with('lowongan')
            ->where(function ($q) {
                $q->where('status', '!=', StatusLamaran::Diterima->value)
                    ->orWhere(fn ($pending) => $pending->whereNotNull('mulai_kerja')->whereNull('aktivasi_pada'))
                    ->orWhere(function ($sub) {
                        $sub->where('status', StatusLamaran::Diterima->value)
                            ->where(function ($tgl) {
                                $batas = now()->subDays(3);
                                $tgl->where('diputuskan_pada', '>=', $batas)
                                    ->orWhere(function ($fallback) use ($batas) {
                                        $fallback->whereNull('diputuskan_pada')
                                            ->where('updated_at', '>=', $batas);
                                    });
                            });
                    });
            })
            ->when($request->filled('lowongan_id'), fn ($q) => $q->where('lowongan_id', $request->lowongan_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $kata = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('nama', 'like', $kata)->orWhere('nik', 'like', $kata)->orWhere('kode', 'like', $kata));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('hrd.lamaran.index', [
            'lamaran' => $lamaran,
            'daftarLowongan' => Lowongan::orderByDesc('id')->get(['id', 'judul']),
        ]);
    }

    public function show(Lamaran $lamaran): View
    {
        $lamaran->load(['lowongan.jabatan', 'karyawan', 'pemeriksa', 'penilai', 'pengambilKeputusan']);
        $lamaran->lowongan->loadCount([
            'lamaran as diterima_count' => fn ($q) => $q->where('status', StatusLamaran::Diterima->value),
        ]);

        return view('hrd.lamaran.show', compact('lamaran'));
    }

    /** Mengunduh/menampilkan berkas pelamar dari disk privat - hanya untuk HRD yang login. */
    public function dokumen(Lamaran $lamaran, string $jenis): StreamedResponse
    {
        abort_unless(array_key_exists($jenis, Lamaran::DOKUMEN), 404);

        $path = $lamaran->{$jenis};
        abort_if(blank($path) || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function proses(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $lanjut = $request->routeIs('*.lamaran.proses');
        $data = $request->validate([
            'verifikasi' => ['sometimes', 'array:'.implode(',', array_keys($lamaran->berkasTampil()))],
            'verifikasi.*' => ['required', Rule::in(['belum', 'perbaikan', 'valid'])],
            'alasan_seleksi' => [$lanjut ? 'required' : 'nullable', 'string', 'max:1000'],
        ], ['alasan_seleksi.required' => 'Isi alasan kelayakan berdasarkan kualifikasi pelamar.']);

        return $this->jalankan(function () use ($request, $lamaran, $data, $lanjut) {
            $this->rekrutmen->periksa($lamaran, $data['verifikasi'] ?? [], $data['alasan_seleksi'] ?? null, $request->user()->id, $lanjut);

            return back()->with('success', $lanjut ? 'Pelamar lolos berkas dan masuk daftar interview.' : 'Pemeriksaan berkas disimpan.');
        });
    }

    public function interview(Request $request): View
    {
        $tahap = $request->query('tahap') === 'dinilai' ? 'dinilai' : 'menunggu';
        $lamaran = Lamaran::with('lowongan')
            ->when($tahap === 'dinilai',
                fn ($q) => $q->whereNotNull('dinilai_pada')->latest('dinilai_pada'),
                fn ($q) => $q->where('status', StatusLamaran::Seleksi)->whereNotNull('lolos_berkas_pada')
                    ->whereNull('dinilai_pada')->oldest('lolos_berkas_pada'))
            ->orderBy('id')->paginate(15)->withQueryString();

        return view('hrd.lamaran.interview', compact('lamaran', 'tahap'));
    }

    public function jadwal(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_interview' => ['required', 'date', 'after:now'],
            'lokasi_interview' => ['required', 'string', 'max:255'],
            'kontak_interview' => ['required', 'string', 'max:150'],
        ]);
        $data['jadwal_interview'] = Carbon::parse($data['jadwal_interview'])->toDateTimeString();
        $jumlah = Lamaran::whereKey($lamaran->id)->where('status', StatusLamaran::Seleksi)
            ->whereNotNull('lolos_berkas_pada')->whereNull('dinilai_pada')->whereNull('kehadiran')
            ->update([...$data, 'konfirmasi_pada' => null]);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Undangan interview disimpan.' : 'Jadwal sudah ditutup.');
    }

    public function kehadiran(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate(['kehadiran' => ['required', Rule::in(['hadir', 'absen'])]]);
        $jumlah = Lamaran::whereKey($lamaran->id)->where('status', StatusLamaran::Seleksi)
            ->where('jadwal_interview', '<=', now())->whereNull('dinilai_pada')->whereNull('kehadiran')
            ->update($data);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Kehadiran dicatat.' : 'Kehadiran belum dapat dicatat atau sudah disimpan.');
    }

    public function simpanInterview(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate([
            'tanggal_interview' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($lamaran->jadwal_interview ?? $lamaran->created_at)->toDateString(), 'before_or_equal:today'],
            'pewawancara' => ['required', 'string', 'max:150'],
            'hasil_interview' => ['required', 'string', 'max:2000'],
            'rekomendasi_interview' => ['required', Rule::in(['lanjut', 'tidak_lanjut'])],
        ]);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->catatInterview($lamaran, $data, $request->user()->id);

            return back()->with('success', 'Hasil interview disimpan. Keputusan akhir dapat diisi.');
        });
    }

    public function tolak(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $request->mergeIfMissing(['alasan_penolakan' => $request->input('catatan')]);
        $data = $request->validate(['alasan_penolakan' => ['required', 'string', 'max:1000']], [
            'alasan_penolakan.required' => 'Isi alasan penolakan sebelum menyimpan keputusan.',
        ]);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->tolak($lamaran, $data['alasan_penolakan'], $request->user()->id);

            return back()->with('success', 'Lamaran ditolak.');
        });
    }

    public function terima(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $this->dataMulaiKerja($request, true);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->terima($lamaran, $data, $request->user()->id);

            return back()->with('success', 'Pelamar lolos seleksi dan menunggu aktivasi.');
        });
    }

    public function ubahJadwalMasuk(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $this->dataMulaiKerja($request, false);
        $jumlah = Lamaran::whereKey($lamaran->id)->where('status', StatusLamaran::Diterima)
            ->whereNotNull('mulai_kerja')->whereNull('aktivasi_pada')->update($data);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Informasi mulai kerja diperbarui.' : 'Jadwal sudah ditutup.');
    }

    private function dataMulaiKerja(Request $request, bool $keputusan): array
    {
        $rules = [
            'mulai_kerja' => ['required', 'date', 'after:now'],
            'lokasi_kerja' => ['required', 'string', 'max:255'],
            'kontak_kerja' => ['required', 'string', 'max:150'],
            'lokasi_seragam' => ['nullable', 'string', 'max:255'],
        ];
        if ($keputusan) {
            $rules['catatan'] = ['required', 'string', 'max:1000'];
        }
        $data = $request->validate($rules);
        if (! empty($data['lokasi_seragam']) && now()->greaterThan(Carbon::parse($data['mulai_kerja'])->subDay()->setTime(15, 0))) {
            throw ValidationException::withMessages(['mulai_kerja' => 'Batas pengambilan seragam H-1 pukul 15.00 WIB harus masih tersedia.']);
        }

        $data['mulai_kerja'] = Carbon::parse($data['mulai_kerja'])->toDateTimeString();

        return $data;
    }

    /** Menangkap kesalahan aturan bisnis lalu menampilkannya sebagai pesan, bukan halaman error. */
    private function jalankan(callable $aksi): RedirectResponse
    {
        try {
            return $aksi();
        } catch (RekrutmenException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
