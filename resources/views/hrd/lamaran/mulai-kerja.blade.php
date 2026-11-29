<x-field name="mulai_kerja" type="datetime-local" label="Mulai kerja (WIB)" :value="$lamaran->mulai_kerja?->format('Y-m-d\TH:i')" required />
<x-field name="lokasi_kerja" label="Lokasi kerja" :value="$lamaran->lokasi_kerja ?? $lamaran->lowongan->lokasi" required />
<x-field name="kontak_kerja" label="Narahubung" :value="$lamaran->kontak_kerja ?? $lamaran->kontak_interview" required />
