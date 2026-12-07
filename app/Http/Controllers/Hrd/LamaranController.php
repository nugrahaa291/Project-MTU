<?php

namespace App\Http\Controllers\Hrd;

use App\Enums\StatusLamaran;
use App\Exceptions\RekrutmenException;
use App\Http\Controllers\Controller;
use App\Models\Lamaran;
use App\Models\Lowongan;
use App\Notifications\NotifikasiRekrutmen;
use App\Services\RekrutmenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class LamaranController extends Controller
{
    public function __construct(private RekrutmenService $rekrutmen) {}

    public function index(Request $request): View
    {
        $tab = match ($request->query('status')) {
            StatusLamaran::Seleksi->value => 'interview',
            StatusLamaran::LolosInterview->value, StatusLamaran::LolosPemberkasan->value => 'interview',
            StatusLamaran::Diterima->value, StatusLamaran::Ditutup->value, StatusLamaran::Ditolak->value,
            StatusLamaran::DitolakBerkas->value, StatusLamaran::TidakLolosInterview->value,
            StatusLamaran::TidakLolosPemberkasan->value => 'riwayat',
            default => 'lamaran',
        };

        return $this->tampilkanSeleksi($request, $tab, true);
    }

    public function seleksi(Request $request): View
    {
        $tab = $request->query('tab', 'lamaran');
        if (! in_array($tab, ['lamaran', 'interview', 'riwayat'], true)) {
            $tab = 'lamaran';
        }

        return $this->tampilkanSeleksi($request, $tab, true);
    }

    private function tampilkanSeleksi(Request $request, string $tab, bool $filterStatus = false): View
    {
        $query = Lamaran::with('lowongan');

        match ($tab) {
            'lamaran' => $query->where(function ($q) {
                $q->where('status', StatusLamaran::Diajukan)
                    ->orWhere(function ($seleksi) {
                        $seleksi->where('status', StatusLamaran::Seleksi)
                            ->whereNull('lolos_berkas_pada');
                    });
            }),
            'interview' => $query->tahapInterview(),
            'riwayat' => $query->whereIn('status', [
                StatusLamaran::Ditolak,
                StatusLamaran::DitolakBerkas,
                StatusLamaran::TidakLolosInterview,
                StatusLamaran::TidakLolosPemberkasan,
                StatusLamaran::Diterima,
                StatusLamaran::Ditutup,
            ]),
        };

        $statusTersedia = match ($tab) {
            'lamaran' => [StatusLamaran::Diajukan, StatusLamaran::Seleksi],
            'interview' => [StatusLamaran::Seleksi, StatusLamaran::LolosInterview, StatusLamaran::LolosPemberkasan],
            'riwayat' => [
                StatusLamaran::Ditolak,
                StatusLamaran::DitolakBerkas,
                StatusLamaran::TidakLolosInterview,
                StatusLamaran::TidakLolosPemberkasan,
                StatusLamaran::Diterima,
                StatusLamaran::Ditutup,
            ],
        };
        $statusDiminta = $request->query('status');
        if ($filterStatus && is_string($statusDiminta) && in_array($statusDiminta, array_map(
            static fn (StatusLamaran $status): string => $status->value,
            $statusTersedia,
        ), true)) {
            $query->where('status', $statusDiminta);
        }

        if ($tab === 'lamaran') {
            $query
                ->when($request->filled('lowongan_id'), fn ($q) => $q->where('lowongan_id', $request->lowongan_id))
                ->when($request->filled('q'), function ($q) use ($request) {
                    $kata = '%'.$request->q.'%';
                    $q->where(fn ($w) => $w->where('nama', 'like', $kata)->orWhere('nik', 'like', $kata)->orWhere('kode', 'like', $kata));
                })
                ->latest();
        } elseif ($tab === 'interview') {
            $query->oldest('lolos_berkas_pada');
        } else {
            $query->latest('updated_at');
        }

        $data = [
            'lamaran' => $query->orderBy('id')->paginate(15)->withQueryString(),
            'tab' => $tab,
        ];
        if ($tab === 'lamaran') {
            $data['daftarLowongan'] = Lowongan::orderByDesc('id')->get(['id', 'judul']);
        }

        return view('hrd.lamaran.seleksi', $data);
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
        $data = $request->validate([
            'verifikasi' => ['sometimes', 'array:'.implode(',', array_keys($lamaran->berkasTampil()))],
            'verifikasi.*' => ['required', Rule::in(['valid'])],
            'alasan_seleksi' => ['required', 'string', 'max:1000'],
        ], ['alasan_seleksi.required' => 'Isi alasan kelayakan berdasarkan kualifikasi pelamar.']);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->periksa($lamaran, $data['verifikasi'] ?? [], $data['alasan_seleksi'], $request->user()->id);

            return back()->with('success', 'Pemeriksaan berkas selesai. Pelamar masuk daftar interview.');
        });
    }

    public function autosimpanPemeriksaan(Request $request, Lamaran $lamaran): JsonResponse
    {
        $data = $request->validate([
            'dokumen' => ['sometimes', 'required', Rule::in(array_keys($lamaran->berkasTampil()))],
            'sesuai' => ['required_with:dokumen', 'boolean'],
            'alasan_seleksi' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        if (! array_key_exists('dokumen', $data) && ! array_key_exists('alasan_seleksi', $data)) {
            return response()->json(['message' => 'Tidak ada perubahan pemeriksaan untuk disimpan.'], 422);
        }

        try {
            $this->rekrutmen->autosimpanPemeriksaan(
                $lamaran,
                $data['dokumen'] ?? null,
                array_key_exists('dokumen', $data) ? $request->boolean('sesuai') : null,
                $data['alasan_seleksi'] ?? null,
                array_key_exists('alasan_seleksi', $data),
                $request->user()->id,
            );
        } catch (RekrutmenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['message' => 'Pemeriksaan tersimpan.']);
    }

    public function tolakBerkas(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate([
            'verifikasi' => ['sometimes', 'array:'.implode(',', array_keys($lamaran->berkasTampil()))],
            'verifikasi.*' => ['required', Rule::in(['valid'])],
            'alasan_seleksi' => ['required', 'string', 'max:1000'],
        ], ['alasan_seleksi.required' => 'Isi catatan seleksi sebelum menolak lamaran.']);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->tolakBerkas($lamaran, $data['verifikasi'] ?? [], $data['alasan_seleksi'], $request->user()->id);
            $gagalEmail = $this->kirimNotifikasi($lamaran->fresh(), 'Tidak Lolos Seleksi Berkas', 'Mohon maaf, Anda belum memenuhi kualifikasi yang dipersyaratkan untuk posisi ini.');
            if ($gagalEmail) {
                return back()->with('error', $gagalEmail);
            }

            return back()->with('success', 'Lamaran tidak lolos seleksi berkas.');
        });
    }

    public function interview(Request $request): View
    {
        $tab = match ($request->query('tahap')) {
            'dinilai', 'pemberkasan' => 'interview',
            default => 'interview',
        };

        return $this->tampilkanSeleksi($request, $tab, true);
    }

    public function jadwal(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_interview' => ['required', 'date', 'after:now'],
            'lokasi_interview' => ['required', 'string', 'max:255'],
            'kontak_interview' => ['required', 'string', 'max:150'],
        ]);
        $data['jadwal_interview'] = Carbon::parse($data['jadwal_interview'])->toDateTimeString();
        $berubah = DB::transaction(function () use ($lamaran, $data) {
            $terkunci = Lamaran::whereKey($lamaran->id)->lockForUpdate()->firstOrFail();
            if ($terkunci->status !== StatusLamaran::Seleksi || ! $terkunci->lolos_berkas_pada
                || $terkunci->dinilai_pada || $terkunci->kehadiran
                || $terkunci->jadwal_interview || $terkunci->undangan_interview_pada) {
                return null;
            }

            $terkunci->update([...$data, 'undangan_interview_pada' => now()]);

            return true;
        });
        if ($berubah === true) {
            $lamaran->refresh();
            $gagalEmail = $this->kirimNotifikasi($lamaran, 'Lolos Seleksi Berkas - Undangan Interview', 'Selamat, Anda dinyatakan lolos seleksi berkas. Silakan hadir pada jadwal interview berikut.', [
                'posisi' => $lamaran->lowongan->namaKontekstual(),
                'jadwal' => $lamaran->jadwal_interview->translatedFormat('l, d F Y, H.i').' WIB',
                'alamat' => $lamaran->lokasi_interview,
                'narahubung' => $lamaran->kontak_interview,
            ]);
            if ($gagalEmail) {
                return back()->with('error', $gagalEmail);
            }
        }

        return $berubah
            ? back()->with('success', 'Undangan interview dikirim.')
            : back()->with('error', 'Jadwal interview sudah ditutup.');
    }

    public function kehadiran(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $request->validate(['kehadiran' => ['required', Rule::in(['hadir', 'absen'])]]);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->catatKehadiran($lamaran, $data['kehadiran'], $request->user()->id);
            if ($data['kehadiran'] === 'absen') {
                $lamaran->refresh();
                $gagalEmail = $this->kirimNotifikasi(
                    $lamaran,
                    'Tidak Lolos Interview',
                    'Mohon maaf, lamaran Anda tidak dapat dilanjutkan karena Anda tidak hadir pada jadwal interview yang telah ditetapkan.',
                );
                if ($gagalEmail) {
                    return back()->with('error', $gagalEmail);
                }

                return back()->with('success', 'Pelamar tidak hadir dan dipindahkan ke riwayat lamaran.');
            }

            return back()->with('success', 'Kehadiran dicatat. Tentukan kelulusan interview setelah pemeriksaan.');
        });
    }

    public function simpanInterview(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $request->validate(['lolos_interview' => ['required', 'accepted']]);

        return $this->jalankan(function () use ($request, $lamaran) {
            $this->rekrutmen->catatInterview($lamaran, true, $request->user()->id);
            $lamaran->refresh();
            $gagalEmail = $this->kirimNotifikasi(
                $lamaran,
                'Lolos Interview',
                'Selamat, Anda dinyatakan lolos interview dan dapat melanjutkan ke tahap penerimaan.',
            );
            if ($gagalEmail) {
                return back()->with('error', $gagalEmail);
            }

            return back()->with('success', 'Pelamar lolos interview dan dapat dilanjutkan ke proses penerimaan.');
        });
    }

    public function tolakInterview(Request $request, Lamaran $lamaran): RedirectResponse
    {
        return $this->jalankan(function () use ($request, $lamaran) {
            $this->rekrutmen->catatInterview($lamaran, false, $request->user()->id);
            $lamaran->refresh();
            $gagalEmail = $this->kirimNotifikasi(
                $lamaran,
                'Tidak Lolos Interview',
                'Mohon maaf, Anda belum dinyatakan lolos interview.',
            );
            if ($gagalEmail) {
                return back()->with('error', $gagalEmail);
            }

            return back()->with('success', 'Pelamar tidak lolos interview dan dipindahkan ke riwayat lamaran.');
        });
    }

    public function terima(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $this->dataMulaiKerja($request, keputusan: true);

        return $this->jalankan(function () use ($request, $lamaran, $data) {
            $this->rekrutmen->terima($lamaran, $data, $request->user()->id);
            $lamaran->refresh();
            $gagalEmail = $this->kirimNotifikasi($lamaran, 'Lamaran Diterima', 'Selamat, Anda diterima di PT MTU. Silakan masuk ke akun pelamar untuk meninjau jadwal kerja. Apabila Anda bersedia bergabung, centang persetujuan pada halaman tersebut sebelum membuat akun karyawan.', [
                'jadwal_kerja' => $lamaran->mulai_kerja->translatedFormat('l, d F Y, H.i').' WIB',
                'lokasi_kerja' => $lamaran->lokasi_kerja,
                'narahubung_kerja' => $lamaran->kontak_kerja,
            ]);
            if ($gagalEmail) {
                return back()->with('error', $gagalEmail);
            }

            return back()->with('success', 'Pelamar lolos seleksi dan menunggu pembuatan akun karyawan.');
        });
    }

    public function ubahJadwalMasuk(Request $request, Lamaran $lamaran): RedirectResponse
    {
        $data = $this->dataMulaiKerja($request);
        $jumlah = Lamaran::whereKey($lamaran->id)->where('status', StatusLamaran::Diterima)
            ->whereNotNull('mulai_kerja')->whereNull('aktivasi_pada')->update($data);

        return back()->with($jumlah ? 'success' : 'error', $jumlah ? 'Informasi mulai kerja diperbarui.' : 'Jadwal sudah ditutup.');
    }

    private function dataMulaiKerja(Request $request, bool $keputusan = false): array
    {
        $data = $request->validate([
            'mulai_kerja' => ['required', 'date', 'after:now'],
            'lokasi_kerja' => ['required', 'string', 'max:255'],
            'kontak_kerja' => ['required', 'string', 'max:150'],
            ...($keputusan ? ['catatan' => ['required', 'string', 'max:1000']] : []),
        ]);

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

    private function kirimNotifikasi(Lamaran $lamaran, string $judul, string $pesan, array $data = []): ?string
    {
        $penerima = $lamaran->pelamar ?? Notification::route('mail', $lamaran->email);
        $status = $lamaran->status;
        $warna = match (true) {
            in_array($status, [
                StatusLamaran::Ditolak,
                StatusLamaran::DitolakBerkas,
                StatusLamaran::TidakLolosInterview,
                StatusLamaran::TidakLolosPemberkasan,
            ], true) => 'red',
            in_array($status, [
                StatusLamaran::LolosInterview,
                StatusLamaran::LolosPemberkasan,
                StatusLamaran::Diterima,
            ], true)
                || str_contains($judul, 'Undangan Interview')
                || str_contains($judul, 'Lolos Seleksi Berkas') => 'green',
            default => 'amber',
        };
        $isi = [
            'lamaran_id' => $lamaran->id,
            'kode' => $lamaran->kode,
            'status' => $lamaran->statusPublik(),
            'warna' => $warna,
            ...$data,
        ];
        $notifikasi = fn (?array $channels = null): NotifikasiRekrutmen => new NotifikasiRekrutmen($judul, $pesan, $isi, $channels);

        $usesTestMailer = app()->environment('testing') && config('mail.default') === 'array';
        if ($this->mailerTidakMengirim() && ! $usesTestMailer) {
            if ($lamaran->pelamar) {
                $lamaran->pelamar->notify($notifikasi(['database']));
            }
            Log::warning('Recruitment email was not sent because the configured mailer does not deliver email.', [
                'lamaran_id' => $lamaran->id,
                'mailer' => config('mail.default'),
            ]);

            return 'Status lamaran tersimpan dan notifikasi akun dibuat, tetapi email tidak terkirim. Konfigurasi MAIL_MAILER untuk SMTP terlebih dahulu.';
        }

        try {
            $penerima->notify($notifikasi());
        } catch (TransportExceptionInterface $exception) {
            $kodeSmtp = (int) $exception->getCode();
            Log::error('Recruitment notification email delivery failed.', [
                'smtp_code' => $kodeSmtp,
                'smtp_host' => config('mail.mailers.smtp.host'),
                'lamaran_id' => $lamaran->id,
                'mailer' => config('mail.default'),
                'exception' => $exception::class,
            ]);

            return match ($kodeSmtp) {
                530, 534, 535 => 'Status lamaran tersimpan. Server email menolak autentikasi. Periksa akun dan kredensial SMTP hosting.',
                550, 553 => 'Status lamaran tersimpan. Server email menolak alamat pengirim atau penerima.',
                default => 'Status lamaran tersimpan, tetapi email gagal dikirim. Periksa koneksi SMTP hosting dan log Laravel.',
            };
        }

        return null;
    }

    private function mailerTidakMengirim(): bool
    {
        $mailer = config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return true;
        }

        $fallbackMailers = config('mail.mailers.'.$mailer.'.mailers', []);

        return is_array($fallbackMailers) && (bool) array_intersect(['log', 'array'], $fallbackMailers);
    }
}
