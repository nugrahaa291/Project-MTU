@if ($lamaran->status === \App\Enums\StatusLamaran::Seleksi && ! $lamaran->dinilai_pada)
    <div class="mt-4 space-y-3 border-t border-line pt-4">
        @if ($lamaran->jadwal_interview)
            @if (! $lamaran->kehadiran)
                <form method="post" action="{{ route($rute.'.interview.kehadiran', $lamaran) }}" class="flex flex-wrap gap-2"
                      data-konfirmasi="Simpan kehadiran pelamar?">
                    @csrf
                    <button class="btn btn-dark" name="kehadiran" value="hadir" @disabled($lamaran->jadwal_interview->isFuture())>Hadir</button>
                    <button class="btn btn-danger" name="kehadiran" value="absen" @disabled($lamaran->jadwal_interview->isFuture())>Tidak Hadir</button>
                </form>
            @elseif ($lamaran->kehadiran === 'hadir')
                <p class="text-sm font-semibold text-green-700">Kehadiran: Hadir</p>
            @endif
            @if (! $lamaran->kehadiran && $lamaran->jadwal_interview->isFuture())
                <p class="text-xs text-gray-500">Kehadiran dapat dicatat setelah jadwal interview tiba.</p>
            @endif

            <form method="post" action="{{ route($rute.'.interview.store', $lamaran) }}" class="space-y-3"
                  data-interview-qualification data-konfirmasi="Kirim informasi bahwa pelamar lolos interview dan lanjut ke proses penerimaan?">
                @csrf
                <label class="flex items-start gap-2 text-sm {{ $lamaran->kehadiran === 'hadir' ? 'cursor-pointer' : 'cursor-not-allowed text-gray-500' }}">
                    <input type="checkbox" name="lolos_interview" value="1" data-lolos-interview
                           class="mt-0.5 rounded border-gray-300 text-brand focus:ring-brand disabled:cursor-not-allowed disabled:bg-gray-200"
                           @disabled($lamaran->kehadiran !== 'hadir')>
                    <span>Pelamar memenuhi syarat atau lolos interview</span>
                </label>
                <button type="submit" class="btn bg-green-600 text-white hover:bg-green-700" data-kirim-info hidden>Kirim Info</button>
            </form>
            @if ($lamaran->kehadiran === 'hadir')
                <form method="post" action="{{ route($rute.'.interview.tolak', $lamaran) }}"
                      data-konfirmasi="Nyatakan pelamar tidak lolos interview dan pindahkan ke riwayat?">
                    @csrf
                    <button class="btn btn-danger">Tidak Lolos Interview</button>
                </form>
            @endif
        @else
            <p class="text-sm text-amber-700">Undangan interview belum dikirim.</p>
        @endif
    </div>
@endif

@if ($lamaran->status === \App\Enums\StatusLamaran::Seleksi && $lamaran->dinilai_pada && $lamaran->rekomendasi_interview === 'tidak_lanjut')
    <form method="post" action="{{ route($rute.'.interview.tolak', $lamaran) }}"
          data-konfirmasi="Simpan keputusan berdasarkan hasil interview yang sudah dicatat?">
        @csrf
        <button class="btn btn-danger">Tidak Lolos Interview</button>
    </form>
@endif
