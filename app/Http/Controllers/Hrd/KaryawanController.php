<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Lamaran;
use App\Services\KaryawanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KaryawanController extends Controller
{
    public function __construct(private KaryawanService $service) {}

    public function index(Request $request): View
    {
        $karyawan = Karyawan::with(['jabatan', 'user'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $kata = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('nama', 'like', $kata)->orWhere('nip', 'like', $kata));
            })
            ->when($request->filled('aktif'), fn ($q) => $q->where('aktif', $request->boolean('aktif')))
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();

        return view('hrd.karyawan.index', compact('karyawan'));
    }

    public function show(Karyawan $karyawan): View
    {
        $karyawan->load(['jabatan', 'user', 'lamaran.lowongan']);
        $absensi = auth()->user()->isAdmin() ? $karyawan->absensi()->latest('tanggal')->limit(10)->get() : null;

        return view('hrd.karyawan.show', compact('karyawan', 'absensi'));
    }

    public function edit(Request $request, Karyawan $karyawan): View
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses ditolak. HRD hanya memiliki izin melihat data karyawan (View Only).');
        }

        return view('hrd.karyawan.edit', [
            'karyawan' => $karyawan->load('user'),
            'jabatan' => Jabatan::where('aktif', true)->orWhere('id', $karyawan->jabatan_id)->orderBy('nama')->get(),
        ]);
    }

    public function update(Request $request, Karyawan $karyawan): RedirectResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses ditolak. HRD tidak memiliki izin mengubah data atau status karyawan.');
        }

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'no_hp' => ['required', 'regex:/^(\+62|62|0)8[0-9]{8,12}$/'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'jabatan_id' => ['required', 'exists:jabatan,id'],
            'nip' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[A-Za-z0-9.\-\/]+$/', Rule::unique('karyawan', 'nip')->ignore($karyawan->id)],
        ], [
            'nip.regex' => 'NIP hanya boleh berisi huruf, angka, titik, strip, atau garis miring.',
            'nip.unique' => 'NIP ini sudah dipakai karyawan lain.',
        ]);
        $data['no_hp'] = Lamaran::normalisasiHp($data['no_hp']);

        $karyawan->update($data);
        $karyawan->user->update(['name' => $data['nama']]);

        // Status aktif ditangani lewat service untuk menyesuaikan akses absensi dan kelayakan melamar
        $aktif = $request->boolean('aktif');
        if ($aktif !== $karyawan->aktif) {
            $this->service->setAktif($karyawan, $aktif);
        }

        $rute = $request->routeIs('admin.*') ? 'admin.karyawan.show' : 'hrd.karyawan.show';

        return redirect()->route($rute, $karyawan)->with('success', 'Data karyawan diperbarui.');
    }

    public function resetPassword(Request $request, Karyawan $karyawan): RedirectResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses ditolak. HRD tidak memiliki izin mereset password karyawan.');
        }

        $password = $this->service->resetPassword($karyawan);
        $rute = $request->routeIs('admin.*') ? 'admin.karyawan.show' : 'hrd.karyawan.show';

        return redirect()->route($rute, $karyawan)
            ->with('success', 'Password direset. Karyawan perlu membuat password baru saat login berikutnya.')
            ->with('password_sementara', $password);
    }
}
