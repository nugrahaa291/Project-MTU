<h3 class="mb-2 font-bold">Syarat Dokumen</h3>
<ul class="space-y-2 text-sm">
    @foreach ($lowongan->daftarDokumen() as $dokumen)
        <li class="flex items-start gap-2">
            <x-ikon nama="check" class="h-5 w-5 shrink-0 text-brand" />
            <span>{{ $dokumen['label'] }} <span class="text-gray-500">({{ $dokumen['wajib'] ? 'wajib' : 'opsional' }})</span></span>
        </li>
    @endforeach
</ul>
