<x-field name="mulai_kerja" type="datetime-local" label="Mulai kerja (WIB)" :value="$lamaran->mulai_kerja?->format('Y-m-d\TH:i')" required />
<x-field name="lokasi_kerja" label="Lokasi kerja" :value="$lamaran->lokasi_kerja ?? $lamaran->lowongan->lokasi" required />
<x-field name="kontak_kerja" label="Narahubung" :value="$lamaran->kontak_kerja ?? $lamaran->kontak_interview" required />
<x-field name="lokasi_seragam" :value="$lamaran->lokasi_seragam" label="Tempat pengambilan seragam (opsional)" hint="Pengambilan tersedia H-3 hingga H-1 pukul 15.00 WIB." />
