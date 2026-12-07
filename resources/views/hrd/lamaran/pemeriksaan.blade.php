<section class="card space-y-3 p-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-bold">{{ $bisaPeriksa ? 'Pemeriksaan kualifikasi dan berkas' : 'Berkas dan catatan pemeriksaan' }}</h3>
        @if ($bisaPeriksa)
            <label class="flex items-center gap-2 text-sm"><input form="form-periksa-berkas" type="checkbox" data-semua-berkas> Centang semua berkas</label>
        @endif
    </div>
    @if ($lamaran->lowongan->persyaratan)
        <div><p class="label">Persyaratan {{ $lamaran->lowongan->judul }}</p><p class="whitespace-pre-line text-sm">{{ $lamaran->lowongan->persyaratan }}</p></div>
    @endif
    @php
        $paket = $lamaran->lowongan->paketDokumen();
        $pilihan = config('dokumen_lamaran.pendukung.pilihan');
        $verifikasiLama = old('verifikasi', $lamaran->verifikasi_berkas ?? []);
        $wajibLengkap = true;
        foreach ($lamaran->lowongan->daftarDokumen() as $dokumenWajib) {
            if (! $dokumenWajib['wajib']) {
                continue;
            }
            $dokumenPilihan = isset($dokumenWajib['pilihan']) ? array_keys($dokumenWajib['pilihan']) : [$dokumenWajib['kunci']];
            if (! in_array('valid', array_intersect_key($verifikasiLama, array_flip($dokumenPilihan)), true)) {
                $wajibLengkap = false;
                break;
            }
        }
    @endphp
    @if ($paket['pendukung'] ?? false)
        <p class="text-sm">Satu berkas pendukung wajib valid ({{ implode(' / ', array_map(fn ($k) => \App\Models\Lamaran::DOKUMEN[$k], $pilihan)) }}).</p>
    @endif
    @if ($lamaran->lolos_berkas_pada)
        <p class="rounded-md border border-green-200 bg-green-50 p-3 font-semibold text-green-800">
            Pemeriksaan Berkas Lamaran Sudah Selesai
        </p>
    @endif
    <form id="form-periksa-berkas" method="POST" action="{{ route($rute.'.lamaran.proses', $lamaran) }}" class="space-y-3" data-berkas-selection
          @if ($bisaPeriksa) data-autosave-pemeriksaan data-autosave-url="{{ route($rute.'.lamaran.berkas', $lamaran) }}" @endif>
        @csrf
        @foreach ($lamaran->berkasTampil() as $kolom => $label)
            <div class="grid items-center gap-2 border-b border-line pb-2 text-sm xl:grid-cols-2">
                <div>
                    @if ($lamaran->{$kolom})
                        <a href="{{ route($rute.'.lamaran.dokumen', [$lamaran, $kolom]) }}" target="_blank" rel="noopener" class="font-semibold text-brand-dark underline">{{ $label }} &nearr;</a>
                    @else
                        <span>{{ $label }} · Belum diunggah</span>
                    @endif
                    <span class="block text-xs text-gray-500">{{ ($paket[$kolom] ?? false) ? 'Wajib' : (isset($paket['pendukung']) && in_array($kolom, $pilihan, true) ? 'Pilihan berkas pendukung' : 'Opsional') }}</span>
                </div>
                @if ($bisaPeriksa)
                    @php
                        $dokumenPilihan = isset($paket['pendukung']) && in_array($kolom, $pilihan, true);
                        $wajib = (bool) ($paket[$kolom] ?? false);
                        $sudahSesuai = ($verifikasiLama[$kolom] ?? null) === 'valid';
                    @endphp
                    <label class="flex items-center gap-2">
                        <input type="checkbox" class="rounded border-gray-300 text-brand focus:ring-brand"
                               name="verifikasi[{{ $kolom }}]" value="valid" data-berkas-key="{{ $kolom }}"
                               @checked($sudahSesuai) @disabled(! $lamaran->{$kolom})
                               data-berkas-check
                               @if ($wajib) data-berkas-wajib @endif
                               @if ($dokumenPilihan) data-berkas-pilihan="pendukung" @endif>
                        <span class="text-sm" data-berkas-status>{{ $sudahSesuai ? 'Sudah diperiksa dan sesuai' : 'Berkas sesuai' }}</span>
                    </label>
                @else
                    <span>{{ ! $lamaran->verifikasi_berkas ? 'Tidak ada catatan verifikasi' : (($lamaran->verifikasi_berkas[$kolom] ?? 'belum') === 'valid' ? 'Sudah diperiksa dan sesuai' : 'Belum sesuai') }}</span>
                @endif
            </div>
        @endforeach
        @if ($bisaPeriksa)
            @if ($status === \App\Enums\StatusLamaran::Seleksi)
                <p class="text-sm text-gray-600">Lengkapi pemeriksaan lamaran lama ini agar dapat masuk daftar interview.</p>
            @endif
            <x-field name="alasan_seleksi" label="Catatan seleksi berkas" as="textarea" :value="$lamaran->alasan_seleksi" maxlength="1000" hint="Catat hasil pemeriksaan berkas dan kesesuaian kualifikasi." required />
            <p data-autosave-status role="status" aria-live="polite" class="text-sm text-gray-500">Perubahan disimpan otomatis.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn btn-danger" formaction="{{ route($rute.'.lamaran.tolak-berkas', $lamaran) }}"
                        data-konfirmasi="Tolak lamaran ini karena kualifikasi tidak sesuai? Status tidak dapat dipulihkan.">
                    Kualifikasi Tidak Sesuai
                </button>
                <button type="submit" class="btn btn-dark" data-lanjut-interview @disabled(! $wajibLengkap)>Lanjut Interview</button>
            </div>
        @elseif ($lamaran->alasan_seleksi || $lamaran->lolos_berkas_pada)
            <p class="label">Catatan kualifikasi dan berkas</p>
            <p class="whitespace-pre-line text-sm">{{ $lamaran->alasan_seleksi }}</p>
            <p class="text-xs text-gray-500">{{ $lamaran->pemeriksa?->name }} {{ $lamaran->lolos_berkas_pada?->format('d/m/Y H:i') }}</p>
        @endif
    </form>
</section>
