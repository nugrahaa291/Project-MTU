// Draf hanya tersedia di tab dan akun pelamar yang sedang digunakan.
const halaman = document.querySelector('[data-pemilik-draf]');
if (halaman) {
    try { siapkanDraf(halaman); } catch { /* Form tetap berfungsi ketika storage dibatasi. */ }
}

function siapkanDraf(halaman) {
    const pemilik = halaman.dataset.pemilikDraf;
    const key = 'mgrow.draf-lamaran';
    if (!pemilik) { sessionStorage.removeItem(key); return; }
    const simpan = JSON.parse(sessionStorage.getItem(key) || '{}');
    const draf = simpan.pemilik === pemilik ? simpan : {pemilik, formulir:{}};
    const form = halaman.querySelector('[data-draf-id]');
    const terbaru = () => Object.keys(draf.formulir).sort((a,b) => draf.formulir[b].waktu - draf.formulir[a].waktu)[0];
    function buang(id) {
        delete draf.formulir[id];
        sessionStorage.setItem(key, JSON.stringify(draf));
    }
    const terkirim = halaman.querySelector('[data-draf-terkirim]');
    if (terkirim) buang(terkirim.dataset.drafTerkirim);
    const banner = halaman.querySelector('[data-banner-draf]');
    if (!form) {
        function tampil() {
            const item = draf.formulir[terbaru()];
            banner.hidden = !item;
            if (item && /^\/lowongan\/[^/]+\/lamar$/.test(item.path)) banner.querySelector('a').href = item.path;
        }
        banner.querySelector('button').onclick = () => { buang(terbaru()); tampil(); };
        tampil();
        return;
    }
    const id = form.dataset.drafId;
    const fields = [...form.elements].filter(el => el.name && el.name !== '_token' &&
        (el.matches('textarea,select,input:not([type=file]):not([type=hidden]):not([type=password])') || el.hasAttribute('data-kustom-nilai')));
    const item = draf.formulir[id];
    if (item && form.dataset.serverErrors === '0') {
        for (const el of fields) {
            if (!(el.name in item.values)) continue;
            el.value = item.values[el.name];
            const root = el.closest('[data-kustom]');
            const teks = root?.querySelector('[data-pilihan-teks],[data-tanggal-teks]');
            if (teks && el.value) {
                const opsi = [...root.querySelectorAll('[data-nilai]')].find(o => o.dataset.nilai === el.value);
                teks.textContent = opsi?.dataset.teks || el.value;
                teks.classList.remove('text-gray-400');
            }
        }
        const pesan = document.createElement('p');
        pesan.textContent = 'Draf dipulihkan. Pilih kembali dokumen yang ingin dikirim.';
        form.before(pesan);
    }
    function catat() {
        draf.formulir[id] = {path:location.pathname, waktu:Date.now(), values:Object.fromEntries(fields.map(el => [el.name,el.value]))};
        try { sessionStorage.setItem(key, JSON.stringify(draf)); } catch { /* Penyimpanan sesi penuh. */ }
    }
    form.addEventListener('input', catat);
    form.addEventListener('change', catat);
    form.addEventListener('lamaran-terkirim', () => buang(id));
}
