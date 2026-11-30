<?php

namespace App\Http\Controllers\Hrd;

use App\Enums\StatusLowongan;
use App\Http\Controllers\Controller;
use App\Models\Jabatan;
use App\Models\Lowongan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LowonganController extends Controller
{
    public function index(): View
    {
        $lowongan = Lowongan::denganJumlahDiterima()
            ->withCount('lamaran')
            ->with('jabatan')
            ->latest()
            ->paginate(15);

        return view('hrd.lowongan.index', compact('lowongan'));
    }

    public function create(): View
    {
        return view('hrd.lowongan.form', [
            'lowongan' => new Lowongan([
                'kuota' => 1,
                'status' => StatusLowongan::Dibuka,
                'tanggal_buka' => today(),
                'tanggal_tutup' => today()->addDays(30),
            ]),
            'jabatan' => $this->daftarJabatan(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $lowongan = Lowongan::create($this->validasi($request));
        $rute = $request->routeIs('admin.*') ? 'admin.lowongan.show' : 'hrd.lowongan.show';

        return redirect()->route($rute, $lowongan)->with('success', 'Lowongan dibuat.');
    }

    public function show(Lowongan $lowongan): View
    {
        $lowongan->load('jabatan')->loadCount('lamaran');

        return view('hrd.lowongan.show', compact('lowongan'));
    }

    public function edit(Lowongan $lowongan): View
    {
        return view('hrd.lowongan.form', [
            'lowongan' => $lowongan,
            'jabatan' => $this->daftarJabatan($lowongan->jabatan_id),
        ]);
    }

    public function update(Request $request, Lowongan $lowongan): RedirectResponse
    {
        $lowongan->update($this->validasi($request, $lowongan));
        $rute = $request->routeIs('admin.*') ? 'admin.lowongan.show' : 'hrd.lowongan.show';

        return redirect()->route($rute, $lowongan)->with('success', 'Lowongan diperbarui.');
    }

    public function destroy(Lowongan $lowongan): RedirectResponse
    {
        if ($lowongan->lamaran()->exists()) {
            return back()->with('error', 'Lowongan sudah punya lamaran dan tidak bisa dihapus. Ubah statusnya menjadi Ditutup.');
        }

        $lowongan->delete();
        $rute = request()->routeIs('admin.*') ? 'admin.lowongan.index' : 'hrd.lowongan.index';

        return redirect()->route($rute)->with('success', 'Lowongan dihapus.');
    }

    private function daftarJabatan(?int $sertakanId = null)
    {
        return Jabatan::where('aktif', true)->orWhere('id', $sertakanId)->orderBy('nama')->get();
    }

    private function validasi(Request $request, ?Lowongan $lowongan = null): array
    {
        // Kuota tidak boleh lebih kecil dari jumlah yang sudah diterima
        $kuotaMin = $lowongan ? max(1, $lowongan->jumlahDiterima()) : 1;

        $pilihan = array_keys(config('dokumen_lamaran.berkas'));
        $syaratLama = array_keys(array_filter($lowongan?->paketDokumen() ?? []));
        if (in_array('pendukung', $syaratLama, true)) {
            $pilihan[] = 'pendukung';
        }

        $tanggalLama = $lowongan?->tanggal_buka?->toDateString();
        $pertahankanTanggal = $tanggalLama && $tanggalLama < today()->toDateString() && ! $request->filled('tanggal_buka');
        $batasTutup = $pertahankanTanggal ? $tanggalLama : 'tanggal_buka';

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'syarat_dokumen' => ['required', 'array', 'list', 'min:1'],
            'syarat_dokumen.*' => ['string', Rule::in($pilihan), 'distinct'],
            'jabatan_id' => ['required', 'exists:jabatan,id'],
            'lokasi' => ['required', 'string', 'max:100'],
            'kuota' => ['required', 'integer', "min:{$kuotaMin}", 'max:500'],
            'tanggal_buka' => [$pertahankanTanggal ? 'nullable' : 'required', 'date_format:Y-m-d', Rule::when($request->input('tanggal_buka') !== $tanggalLama, 'after_or_equal:today')],
            'tanggal_tutup' => ['required', 'date', "after_or_equal:{$batasTutup}"],
            'status' => ['required', Rule::enum(StatusLowongan::class)],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'persyaratan' => ['nullable', 'string', 'max:5000'],
        ], [
            'syarat_dokumen.required' => 'Centang minimal satu dokumen wajib.',
            'judul.required' => 'Isi nama posisi terlebih dahulu.',
            'kuota.min' => 'Kuota tidak boleh kurang dari jumlah pelamar yang sudah diterima.',
        ]);

        if ($pertahankanTanggal) {
            $data['tanggal_buka'] = $tanggalLama;
        }

        $syarat = $data['syarat_dokumen'];
        unset($data['syarat_dokumen']);
        sort($syarat);
        sort($syaratLama);
        if ($syarat !== $syaratLama) {
            if ($lowongan && $lowongan->lamaran()->exists()) {
                throw ValidationException::withMessages(['syarat_dokumen' => 'Syarat dokumen sudah digunakan pelamar. Buat lowongan baru untuk menggantinya.']);
            }
            $data['paket_dokumen'] = 'pilihan';
            $data['berkas_tambahan'] = array_values(array_intersect($pilihan, $syarat));
        }

        return $data;
    }
}
