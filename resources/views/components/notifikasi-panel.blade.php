<div class="relative" data-notifikasi-panel="{{ route('panel.notifikasi') }}" data-akun="{{ $user->id }}-{{ $user->role->value }}">
    <button type="button" class="btn btn-primary btn-panel-icon size-10 relative p-0" data-lonceng aria-label="Notifikasi" aria-expanded="false" aria-controls="daftar-notifikasi">
        <x-ikon nama="bell" class="size-5" />
        <span hidden data-titik class="absolute right-2 top-1 size-2.5 rounded-full bg-(--mtu-light) ring-2 ring-white"></span>
    </button>
    <section id="daftar-notifikasi" hidden class="fixed inset-x-3 z-30 mt-2 max-h-[65dvh] overflow-auto rounded-xl border border-line bg-white p-4 shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:w-80">
        <div class="mb-2 flex items-center justify-between gap-2">
            <h2 class="font-bold">Notifikasi</h2>
            <label class="flex items-center gap-2"><input type="checkbox" data-suara> Suara</label>
        </div>
        <div data-daftar>Memuat notifikasi…</div>
    </section>
    <div data-pesan hidden role="status" class="fixed right-3 bottom-4 z-20 max-w-xs rounded-xl border border-line bg-white p-3 shadow-lg"></div>
    <template><form method="post">@csrf<button class="w-full rounded-md px-2 py-2 text-left font-medium hover:bg-gray-50"></button></form></template>
</div>
