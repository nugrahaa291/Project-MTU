<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\JadwalDriver;
use App\Models\JadwalImportBatch;
use App\Models\JadwalRiwayatPerubahan;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\ProyekKebutuhanDriver;
use App\Services\JadwalDriverService;
use App\Services\JadwalImportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JadwalDriverController extends Controller
{
    /**
     * Halaman utama Jadwal Libur Driver: Langsung menampilkan tabel jadwal dengan filter lengkap.
     */
    public function index(Request $request, \App\Services\DaftarLibur $libur): View
    {
        $filter = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'], 'cari' => ['nullable', 'string', 'max:120'],
            'unit_id' => ['nullable', 'integer'],
        ]);
        $tanggal = $filter['tanggal'] ?? now(config('absensi.timezone'))->toDateString();
        return view('admin.jadwal-driver.index', [
            'tanggal' => $tanggal,
            'baris' => $libur->ambil($tanggal, $tanggal, null, $filter['unit_id'] ?? null, trim($filter['cari'] ?? '')),
            'driver' => Karyawan::aktif()->orderBy('nama')->get(['id','nip','nama']),
            'unit' => \App\Models\Jabatan::orderBy('nama')->get(['id','nama']),
        ]);
    }

    /**
     * Mengunduh template file Excel standar Format 1 (Matriks) atau Format 2 (Tabel Standar).
     */
    public function penggantiTersedia(Request $request): \Illuminate\Http\JsonResponse
    {
        $filter = $request->validate([
            'driver' => ['required','integer'], 'awal' => ['required','date_format:Y-m-d'],
            'akhir' => ['required','date_format:Y-m-d','after_or_equal:awal'],
        ]);
        $rentang = fn ($q) => $q->whereDate('tanggal', '>=', $filter['awal'])->whereDate('tanggal', '<=', $filter['akhir']);
        $ids = Karyawan::aktif()->where('id', '!=', $filter['driver'])
            ->whereDoesntHave('jadwalLibur', $rentang)
            ->whereDoesntHave('kegiatan', fn ($q) => $rentang($q)->izinBerlaku())->pluck('id');
        return response()->json($ids);
    }

    public function exportTemplate(Request $request, JadwalDriverService $service): StreamedResponse
    {
        $format = $request->input('format', 'tabel_standar') === 'tabel_standar' ? 'tabel_standar' : 'matriks';
        $tahun = (int) $request->input('tahun', date('Y'));
        $bulan = (int) $request->input('bulan', date('n'));

        $spreadsheet = $service->buatTemplateSpreadsheet($format, $tahun, $bulan);
        $namaFile = $format === 'matriks'
            ? "Template_Jadwal_Driver_Matriks_MTU_{$tahun}_{$bulan}.xlsx"
            : "Template_Jadwal_Driver_Standar_MTU_{$tahun}_{$bulan}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $namaFile, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Memproses import jadwal driver secara langsung dari file yang dipilih di File Explorer.
     */
    public function directImport(Request $request, JadwalImportService $service): RedirectResponse
    {
        $request->validate([
            'file_jadwal' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2035'],
            'bulan' => ['nullable', 'integer', 'min:1', 'max:12'],
        ], [
            'file_jadwal.required' => 'Pilih file jadwal driver (.xlsx, .xls, .csv) terlebih dahulu.',
            'file_jadwal.mimes' => 'Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).',
            'file_jadwal.max' => 'Ukuran file tidak boleh melebihi 10MB.',
        ]);

        $file = $request->file('file_jadwal');
        $tahunDefault = (int) $request->input('tahun', date('Y'));
        $bulanDefault = (int) $request->input('bulan', date('n'));

        try {
            $barisData = $service->bacaFile($file);
            $preview = $service->validasiDanSiapkanPreview($barisData, $tahunDefault, $bulanDefault);

            if ($masalah = $preview['jadwal_bermasalah'][0] ?? null) {
                return back()->with('error', "Periksa baris {$masalah['baris']}. {$masalah['alasan']} Perbaiki file lalu impor kembali.");
            }
            if (empty($preview['jadwal_valid'])) {
                return back()->with('error', 'File tidak berisi jadwal. Gunakan contoh Excel dari halaman Jadwal Libur.');
            }

            $batch = $service->eksekusiImport(
                $preview['jadwal_valid'],
                $file->getClientOriginalName(),
                $preview['format'],
                $request->user()->id,
                true
            );

            ActivityLog::catat(
                $request->user(),
                'import_jadwal_driver',
                "Mengimpor langsung jadwal driver batch {$batch->nomor_batch} ({$batch->total_baris} baris, {$batch->total_driver} driver)"
            );

            $pesanSukses = "Jadwal driver berhasil diimpor langsung dari berkas '{$file->getClientOriginalName()}'. Batch {$batch->nomor_batch} tersimpan ({$batch->total_libur} jadwal libur, {$batch->total_kerja} jadwal kerja).";

            $pertama = collect($preview['jadwal_valid'])->firstWhere('status_jadwal', 'libur');
            return redirect()->route('admin.jadwal-driver.index', [
                'tanggal' => $pertama['tanggal'] ?? $preview['periode_mulai'],
            ])->with('success', $pesanSukses)->with('sukses', $pesanSukses);

        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses berkas import: ' . $e->getMessage());
        }
    }

    /**
     * Mengarahkan ke halaman jadwal driver utama (karena proses import kini langsung via File Explorer).
     */
    public function importForm(): RedirectResponse
    {
        return redirect()->route('admin.jadwal-driver.index');
    }

    /**
     * Memproses file upload dan menampilkan preview sebelum eksekusi import.
     */
    public function previewImport(Request $request, JadwalImportService $service): View|RedirectResponse
    {
        $request->validate([
            'file_jadwal' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'], // maks 10MB
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2035'],
            'bulan' => ['nullable', 'integer', 'min:1', 'max:12'],
        ], [
            'file_jadwal.required' => 'Pilih file jadwal driver (.xlsx, .xls, .csv) terlebih dahulu.',
            'file_jadwal.mimes' => 'Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).',
            'file_jadwal.max' => 'Ukuran file tidak boleh melebihi 10MB.',
        ]);

        $file = $request->file('file_jadwal');
        $tahunDefault = (int) $request->input('tahun', date('Y'));
        $bulanDefault = (int) $request->input('bulan', date('n'));

        try {
            $barisData = $service->bacaFile($file);
            $preview = $service->validasiDanSiapkanPreview($barisData, $tahunDefault, $bulanDefault);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Gagal membaca berkas Excel/CSV: ' . $e->getMessage());
        }

        // Simpan data preview ke Cache selama 60 menit untuk langkah konfirmasi
        $token = 'import_' . md5(uniqid((string) mt_rand(), true));
        Cache::put($token, [
            'nama_file' => $file->getClientOriginalName(),
            'preview' => $preview,
        ], 3600);

        return view('admin.jadwal-driver.preview', [
            'token' => $token,
            'namaFile' => $file->getClientOriginalName(),
            'preview' => $preview,
            'tahunDefault' => $tahunDefault,
            'bulanDefault' => $bulanDefault,
        ]);
    }

    /**
     * Menyimpan hasil import setelah disetujui Admin pada halaman preview.
     */
    public function storeImport(Request $request, JadwalImportService $service): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'konfirmasi' => ['required', 'in:1'],
            'timpa_jadwal_lama' => ['nullable', 'boolean'],
        ], [
            'konfirmasi.required' => 'Anda harus mencentang konfirmasi persetujuan sebelum menyimpan jadwal.',
        ]);

        $token = $request->input('token');
        $cached = Cache::get($token);

        if (! $cached) {
            return redirect()->route('admin.jadwal-driver.import')
                ->with('error', 'Sesi preview import telah kedaluwarsa. Silakan unggah kembali berkas Anda.');
        }

        $preview = $cached['preview'];
        $namaFile = $cached['nama_file'];
        $timpa = (bool) $request->input('timpa_jadwal_lama', true);

        if (empty($preview['jadwal_valid'])) {
            return back()->with('error', 'Tidak ada data jadwal valid yang dapat disimpan.');
        }

        try {
            $batch = $service->eksekusiImport(
                $preview['jadwal_valid'],
                $namaFile,
                $preview['format'],
                $request->user()->id,
                $timpa
            );

            Cache::forget($token);

            ActivityLog::catat(
                $request->user(),
                'import_jadwal_driver',
                "Mengimpor jadwal driver batch {$batch->nomor_batch} ({$batch->total_baris} baris, {$batch->total_driver} driver)"
            );

            return redirect()->route('admin.jadwal-driver.index', [
                'tahun' => $batch->periode_tahun,
                'bulan' => (int) substr($batch->periode_bulan, 5, 2),
            ])->with('success', "Import berhasil! Batch {$batch->nomor_batch} tersimpan ({$batch->total_libur} jadwal libur, {$batch->total_kerja} jadwal kerja).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses import ke basis data: ' . $e->getMessage());
        }
    }

    /**
     * Mengunduh berkas laporan baris tidak valid / gagal dari sesi preview.
     */
    public function downloadInvalidReport(Request $request): StreamedResponse|RedirectResponse
    {
        $token = $request->input('token');
        $cached = Cache::get($token);

        if (! $cached || empty($cached['preview']['jadwal_bermasalah'])) {
            return back()->with('error', 'Tidak ada data baris bermasalah untuk diunduh.');
        }

        $bermasalah = $cached['preview']['jadwal_bermasalah'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Baris Bermasalah');

        $headers = ['Baris File', 'Nama Driver', 'NIK', 'NIP', 'Proyek', 'Tanggal', 'Penyebab Masalah'];
        $sheet->fromArray($headers, null, 'A1');

        $rowIdx = 2;
        foreach ($bermasalah as $b) {
            $sheet->fromArray([
                $b['baris'] ?? '-',
                $b['nama'] ?? '-',
                $b['nik'] ?? '-',
                $b['nip'] ?? '-',
                $b['proyek'] ?? '-',
                $b['tanggal'] ?? '-',
                $b['alasan'] ?? 'Data tidak valid',
            ], null, 'A' . $rowIdx);
            $rowIdx++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Csv($spreadsheet);
            $writer->setDelimiter(';');
            $writer->save('php://output');
        }, 'Laporan_Baris_Gagal_Import_MTU.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Menyimpan jadwal libur manual untuk kebutuhan mendadak dari cabang.
     */
    public function storeManual(Request $request, JadwalDriverService $service): RedirectResponse
    {
        $data = $request->validate([
            'karyawan_id' => ['required', 'exists:karyawan,id'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'tanggal_tukar' => ['nullable', 'date'],
            'proyek' => ['nullable', 'string', 'max:50'],
            'driver_pengganti_id' => ['nullable', 'exists:karyawan,id', 'different:karyawan_id'],
            'alasan_pengecualian' => ['nullable', 'string', 'max:500'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [
            'driver_pengganti_id.different' => 'Driver tidak bisa menjadi pengganti untuk dirinya sendiri.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        try {
            $hasil = $service->tambahLiburManual($data, $request->user());

            ActivityLog::catat(
                $request->user(),
                'tambah_libur_manual',
                "Menambahkan libur driver mendadak (ID Karyawan: {$data['karyawan_id']}, {$hasil['total_hari']} hari)" . ($hasil['info_tukar'] ? ", menukar libur tetap tanggal {$hasil['info_tukar']}" : '')
            );

            $pesan = $hasil['info_tukar']
                ? "Izin dadakan driver berhasil disimpan. Hari libur tetap pada {$hasil['info_tukar']} telah ditukar menjadi hari kerja (Total jatah libur tetap terjaga)."
                : "Jadwal libur driver berhasil ditambahkan ({$hasil['total_hari']} hari).";

            if (! empty($hasil['peringatan'])) {
                $pesan .= ' Catatan: ' . implode(' ', $hasil['peringatan']);
            }

            return redirect()->route('admin.jadwal-driver.index', ['tanggal' => $data['tanggal_mulai']])->with('success', $pesan)->with('sukses', $pesan);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Menentukan atau mengubah driver pengganti pada jadwal libur tertentu.
     */
    public function tentukanPengganti(Request $request, JadwalDriver $jadwal, JadwalDriverService $service): RedirectResponse
    {
        $request->validate([
            'driver_pengganti_id' => ['nullable', 'exists:karyawan,id', 'different:' . $jadwal->karyawan_id],
            'alasan' => ['required', 'string', 'max:300'],
        ], [
            'driver_pengganti_id.different' => 'Driver pengganti tidak boleh sama dengan driver yang libur.',
            'alasan.required' => 'Wajib mengisi alasan penugasan / perubahan driver pengganti.',
        ]);

        try {
            $service->tentukanPengganti(
                $jadwal,
                $request->filled('driver_pengganti_id') ? (int) $request->input('driver_pengganti_id') : null,
                $request->input('alasan'),
                $request->user()
            );

            ActivityLog::catat(
                $request->user(),
                'tentukan_driver_pengganti',
                "Menetapkan pengganti untuk jadwal libur driver ID {$jadwal->karyawan_id} pada {$jadwal->tanggal->toDateString()}"
            );

            return back()->with('success', 'Driver pengganti berhasil diperbarui dan diverifikasi.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Memperbarui tanggal libur (dan keterangan) pada jadwal driver yang sudah ditetapkan.
     */
    public function update(Request $request, JadwalDriver $jadwal): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $tanggalLama = $jadwal->tanggal->toDateString();
        $tanggalBaru = CarbonImmutable::parse($data['tanggal'])->toDateString();
        $namaDriver = $jadwal->karyawan?->nama ?? 'Driver #'.$jadwal->karyawan_id;

        if ($tanggalBaru !== $tanggalLama) {
            $bentrok = JadwalDriver::where('karyawan_id', $jadwal->karyawan_id)
                ->whereDate('tanggal', $tanggalBaru)
                ->where('id', '!=', $jadwal->id)
                ->exists();

            if ($bentrok) {
                return back()->withInput()->with('error', "Jadwal untuk {$namaDriver} pada tanggal {$tanggalBaru} sudah ada.");
            }
        }

        DB::transaction(function () use ($jadwal, $tanggalBaru, $tanggalLama, $data, $request) {
            $jadwal->update([
                'tanggal' => $tanggalBaru,
                'keterangan' => $data['keterangan'] ?? $jadwal->keterangan,
            ]);

            JadwalRiwayatPerubahan::create([
                'jadwal_id' => $jadwal->id,
                'karyawan_id' => $jadwal->karyawan_id,
                'tanggal' => $tanggalBaru,
                'status_sebelumnya' => $jadwal->status_jadwal,
                'status_baru' => $jadwal->status_jadwal,
                'driver_pengganti_sebelumnya' => $jadwal->driver_pengganti_id,
                'driver_pengganti_baru' => $jadwal->driver_pengganti_id,
                'diubah_oleh' => $request->user()->id,
                'alasan' => "Tanggal libur diubah dari {$tanggalLama} menjadi {$tanggalBaru} oleh Admin",
            ]);
        }, 3);

        ActivityLog::catat(
            $request->user(),
            'ubah_jadwal_driver',
            "Mengubah tanggal libur {$namaDriver} dari {$tanggalLama} menjadi {$tanggalBaru}"
        );

        return back()->with('success', "Tanggal libur {$namaDriver} berhasil diperbarui menjadi {$tanggalBaru}.");
    }

    /**
     * Menghapus jadwal libur tertentu (mengembalikan ke hari kerja).
     */
    public function destroy(Request $request, JadwalDriver $jadwal): RedirectResponse
    {
        $tanggal = $jadwal->tanggal->toDateString();
        $namaDriver = $jadwal->karyawan?->nama ?? 'Driver #'.$jadwal->karyawan_id;

        // Catat audit sebelum hapus
        JadwalRiwayatPerubahan::create([
            'jadwal_id' => $jadwal->id,
            'karyawan_id' => $jadwal->karyawan_id,
            'tanggal' => $tanggal,
            'status_sebelumnya' => $jadwal->status_jadwal,
            'status_baru' => 'dihapus_menjadi_kerja',
            'driver_pengganti_sebelumnya' => $jadwal->driver_pengganti_id,
            'driver_pengganti_baru' => null,
            'diubah_oleh' => $request->user()->id,
            'alasan' => 'Dibatalkan oleh Admin melalui dashboard',
        ]);

        $jadwal->delete();

        ActivityLog::catat(
            $request->user(),
            'hapus_jadwal_driver',
            "Membatalkan jadwal libur {$namaDriver} pada {$tanggal}"
        );

        return back()->with('success', "Jadwal libur {$namaDriver} pada {$tanggal} berhasil dibatalkan.");
    }
}
