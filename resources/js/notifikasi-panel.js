const panel = document.querySelector('[data-notifikasi-panel]');
if (panel) pasangNotifikasi(panel);

function pasangNotifikasi(panel) {
    const tombol = panel.querySelector('[data-lonceng]');
    const menu = panel.querySelector('section');
    const suara = panel.querySelector('[data-suara]');
    const daftar = panel.querySelector('[data-daftar]');
    const pesan = panel.querySelector('[data-pesan]');
    const titik = panel.querySelector('[data-titik]');
    const key = 'mtu.notifikasi.' + panel.dataset.akun;
    let audio;
    let timer;
    let memuat = false;
    suara.checked = localStorage.getItem(key + '.suara') !== 'off';
    suara.onchange = () => localStorage.setItem(key + '.suara', suara.checked ? 'on' : 'off');

    function siapkanAudio() {
        if (!window.AudioContext || !suara.checked) return;
        audio ??= new AudioContext();
        if (audio.state === 'suspended') audio.resume().catch(() => {});
    }
    document.addEventListener('pointerdown', siapkanAudio);
    document.addEventListener('keydown', siapkanAudio);

    function bunyi() {
        if (!suara.checked || audio?.state !== 'running') return;
        const nada = audio.createOscillator();
        const volume = audio.createGain();
        nada.connect(volume).connect(audio.destination);
        nada.frequency.value = 660;
        volume.gain.setValueAtTime(0.07, audio.currentTime);
        volume.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + 0.18);
        nada.start();
        nada.stop(audio.currentTime + 0.2);
    }

    function tautan(item) {
        const form = panel.querySelector('template').content.firstElementChild.cloneNode(true);
        form.action = item.buka;
        form.querySelector('button').textContent = item.judul;
        return form;
    }

    async function refresh() {
        if (memuat || document.hidden) return;
        memuat = true;
        try {
            const response = await fetch(panel.dataset.notifikasiPanel, {headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error();
            const items = await response.json();
            const ids = items.map(item => item.id);
            const riwayat = JSON.parse(localStorage.getItem(key) || 'null');
            const baru = riwayat && items.find(item => !riwayat.includes(item.id));
            localStorage.setItem(key, JSON.stringify([...new Set([...ids, ...(riwayat || [])])].slice(0, 300)));
            titik.hidden = !items.length;
            tombol.setAttribute('aria-label', items.length ? 'Notifikasi belum dibaca' : 'Notifikasi');
            daftar.replaceChildren(...items.map(tautan));
            if (!items.length) daftar.textContent = 'Semua notifikasi sudah dibaca.';
            if (baru) {
                pesan.replaceChildren(tautan(baru));
                pesan.hidden = false;
                clearTimeout(timer);
                timer = setTimeout(() => { pesan.hidden = true; }, 7000);
                bunyi();
            }
        } catch {
            daftar.textContent = 'Notifikasi belum bisa dimuat. Buka kembali untuk mencoba lagi.';
        } finally {
            memuat = false;
        }
    }

    function tampil(buka) {
        menu.hidden = !buka;
        tombol.setAttribute('aria-expanded', String(buka));
        if (buka) refresh();
    }
    tombol.onclick = () => tampil(menu.hidden);
    document.addEventListener('click', event => {
        if (!panel.contains(event.target)) tampil(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !menu.hidden) {
            tampil(false);
            tombol.focus();
        }
    });
    refresh();
    setInterval(refresh, 15000);
    document.addEventListener('visibilitychange', refresh);
}
