<?php

namespace App\Http\Controllers\Hrd;

use App\Enums\StatusKegiatan;
use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\KegiatanAbsensi;
use App\Services\AbsensiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Aktivitas driver dan laporan operasional Admin. */
class KegiatanController extends Controller
{
    public function index(Request $request, AbsensiService $waktu): View|StreamedResponse
    {
        $hariIni = $waktu->sekarang()->toDateString();
        $request->validate([
            'dari' => ['nullable', 'date'], 'sampai' => ['nullable', 'date'],
            'unit_id' => ['nullable', 'integer'],
            'karyawan_id' => ['nullable', 'integer'],
            'jenis' => ['nullable', 'in:order,izin'],
            'status' => ['nullable', 'in:'.implode(',', array_column(StatusKegiatan::cases(), 'value'))],
        ]);
        $dari = $request->input('dari', $hariIni);
        $sampai = $request->input('sampai', $hariIni);

        $query = KegiatanAbsensi::with(['karyawan.jabatan', 'pengganti'])
            ->whereIn('jenis', ['order', 'izin'])
            ->when($request->filled('unit_id'), fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('jabatan_id', $request->integer('unit_id'))))
            ->whereDate('tanggal', '>=', $dari)->whereDate('tanggal', '<=', $sampai)
            ->when($request->filled('karyawan_id'), fn ($q) => $q->where('karyawan_id', $request->karyawan_id))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('dicatat_pada')->orderByDesc('id');
        if ($request->query('export') === 'xlsx') {
            return response()->streamDownload(function () use ($query) {
                $book = new Spreadsheet();
                $sheet = $book->getActiveSheet();
                $sheet->fromArray(['Waktu', 'NIP', 'Driver', 'Unit', 'Jenis', 'Tahap / kategori', 'Tujuan / alasan', 'Status']);
                $row = 2;
                foreach ($query->lazy(500) as $g) {
                    $values = [$g->waktuWib()->format('d/m/Y H:i:s'), $g->karyawan->nip, $g->karyawan->nama,
                        $g->karyawan->jabatan?->nama, $g->jenis->label(), $g->tahap_order ?? $g->kategori_izin?->label(),
                        $g->tujuan ?? $g->alasan, $g->status->label()];
                    foreach ($values as $column => $value) {
                        $sheet->setCellValueExplicit([$column + 1, $row], (string) $value, DataType::TYPE_STRING);
                    }
                    $row++;
                }
                foreach (range('A', 'H') as $column) {
                    $sheet->getColumnDimension($column)->setAutoSize(true);
                }
                (new Xlsx($book))->save('php://output');
            }, "Aktivitas_Driver_{$dari}_{$sampai}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return view('hrd.kegiatan.index', [
            'totalAktivitas' => (clone $query)->count(),
            'orderSelesai' => (clone $query)->where('jenis', 'order')->where('tahap_order', 'selesai')->where('status', 'disetujui')->count(),
            'izinSah' => (clone $query)->izinBerlaku()->count(),
            'kegiatan' => $query->paginate(25)->withQueryString(),
            'karyawan' => Karyawan::with('jabatan:id,nama')->orderBy('nama')->get(['id', 'nama', 'jabatan_id']),
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    /** Selfie ber-watermark (disk privat) - hanya bisa dilihat admin yang login. */
    public function foto(KegiatanAbsensi $kegiatan): StreamedResponse
    {
        return $this->kirimBerkas($kegiatan->foto);
    }

    /** Surat Keterangan Dokter (disk privat) - hanya bisa dilihat admin yang login. */
    public function lampiran(KegiatanAbsensi $kegiatan): StreamedResponse
    {
        return $this->kirimBerkas($kegiatan->lampiran);
    }

    private function kirimBerkas(?string $path): StreamedResponse
    {
        abort_if(blank($path) || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
