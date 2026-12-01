@php
    $id = "izin-{$aksi}-{$g->id}";
    $pilih = $aksi !== 'tolak' && $g->kategori_izin->value === 'lainnya';
    $tombol = match ($aksi) {
        'tolak' => 'Isi alasan penolakan',
        'pengganti' => 'Edit pengganti',
        default => $pilih ? 'Pilih driver pengganti' : 'Setujui libur',
    };
@endphp
<button type="button" class="btn btn-outline btn-sm" aria-haspopup="dialog" onclick="document.getElementById('{{ $id }}').showModal()">{{ $tombol }}</button>
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-judul" class="m-auto w-full max-w-md rounded-xl p-5 text-left shadow-lg backdrop:bg-black/50" onclose="this.querySelector('form').reset()">
    <h3 id="{{ $id }}-judul" class="text-lg font-bold">{{ $tombol }}</h3>
    <p class="mb-4 text-sm">{{ $g->karyawan->nama }} · Izin {{ $g->tanggal->format('d/m/Y') }}</p>
    <form method="post" action="{{ route('admin.izin.'.$aksi, $g) }}">
        @csrf
        @if ($pilih)
            <label class="label">Driver pengganti {{ $wajibPengganti || $aksi === 'pengganti' ? '(wajib)' : '(opsional)' }}
                <select name="pengganti_id" class="input" @required($wajibPengganti || $aksi === 'pengganti')>
                    <option value="">Pilih driver pengganti</option>
                    @foreach ($kandidat as $k)
                        @continue($k->id === $g->karyawan_id || ($aksi === 'pengganti' && $k->id === $g->pengganti_id))
                        @php $izin = in_array($k->id, $sedangIzin[$g->tanggal->toDateString()] ?? [], true); @endphp
                        <option value="{{ $k->id }}" @disabled($izin)>{{ $k->nama }} ({{ $k->nip }}){{ $izin ? ' · sedang izin' : '' }}</option>
                    @endforeach
                </select>
            </label>
        @elseif ($aksi === 'tolak')
            <label class="label">Alasan penolakan
                <textarea name="alasan_penolakan" minlength="3" maxlength="500" class="input" required></textarea>
            </label>
        @endif
        <div class="mt-4 flex justify-end gap-2">
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">{{ match ($aksi) { 'tolak' => 'Batal tolak', 'setujui' => 'Batal setujui', default => 'Batal' } }}</button>
            <button class="btn btn-primary">{{ $aksi === 'pengganti' ? 'Ganti' : ucfirst($aksi) }}</button>
        </div>
    </form>
</dialog>
