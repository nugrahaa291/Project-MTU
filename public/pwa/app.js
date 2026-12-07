// Aplikasi absensi (PWA). Vanilla JS tanpa library: tidak ada skrip pihak ketiga yang bisa mengakses token.
// Alur: login (NIP + Password) -> Beranda -> Absen (Order) atau Izin.
import { buatApi } from './api.js';
import {
    bangunFormIzin, bangunFormOrder, buatKunci, bulanSekarang, formatJam, formatJamLengkap, formatKoordinat,
    formatTanggalPanjang, formatTanggalPendek, geserBulan, hitungOffset, namaBulan, namaPerangkat, pesanGeolokasi,
    pesanPassword, ringkasKegiatan, ukuranTerskala, validasiLampiran, warnaStatus,
} from './lib.js';

const KUNCI_TOKEN = 'pt.token';
const KUNCI_PERANGKAT = 'pt.perangkat';
const CATATAN_IZIN_LAIN = 'Izin ini hanya dapat disetujui jika Admin sudah menemukan karyawan pengganti. Jika tidak ada pengganti, izin akan ditolak.';

/* ------------------------------------------------------------------ util */
const simpan = {
    ambil: (k) => { try { return localStorage.getItem(k); } catch { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* mode privat */ } },
    hapus: (k) => { try { localStorage.removeItem(k); } catch { /* abaikan */ } },
};

/** Pembuat elemen. Teks selalu lewat text node (aman dari XSS), tidak pernah innerHTML. */
function h(tag, props = {}, ...anak) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(props || {})) {
        if (v === null || v === undefined || v === false) continue;
        if (k === 'class') el.className = v;
        else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
        else el.setAttribute(k, v === true ? '' : v);
    }
    for (const a of anak.flat()) {
        if (a === null || a === undefined || a === false) continue;
        el.append(a);
    }
    return el;
}

function toast(pesan, jenis = '') {
    const wadah = document.getElementById('toast');
    const el = h('div', { class: `toast ${jenis}` }, pesan);
    wadah.append(el);
    setTimeout(() => el.remove(), 5000);
}

function idPerangkat() {
    let id = simpan.ambil(KUNCI_PERANGKAT);
    if (!id) {
        id = Math.random().toString(36).slice(2, 8);
        simpan.set(KUNCI_PERANGKAT, id);
    }
    return id;
}

/* ----------------------------------------------------------------- state */
const S = {
    layar: 'login', // login | ganti | utama
    tab: 'beranda', // beranda | riwayat | akun
    profil: null,
    ringkasan: null,
    offset: 0, // selisih jam server - jam perangkat
    bulan: null,
    riwayat: null,
    online: navigator.onLine,
    pasang: null,
    notice: '',
    mengirim: false,
};

const api = buatApi({
    ambilToken: () => simpan.ambil(KUNCI_TOKEN),
    saatTidakSah: () => keluarLokal('Sesi Anda berakhir. Silakan masuk kembali.'),
});

const $app = document.getElementById('app');

/* --------------------------------------------------------------- data */
async function muatRingkasan() {
    S.ringkasan = await api.ringkasan();
    S.offset = hitungOffset(S.ringkasan.waktu_server, Date.now());
}

let riwayatRequest = 0;
async function muatRiwayat() {
    const request = ++riwayatRequest;
    S.bulan ||= bulanSekarang(new Date(Date.now() + S.offset), S.ringkasan?.zona_waktu);
    S.riwayat = null;
    render();
    try {
        const bulan = S.bulan;
        const hasil = await api.riwayat(bulan);
        if (request !== riwayatRequest) return;
        S.riwayat = hasil;
    } catch (e) {
        if (request !== riwayatRequest) return;
        S.riwayat = { error: e.message };
    }
    if (S.layar === 'utama' && S.tab === 'riwayat') render();
}

function keluarLokal(pesan = '') {
    izinRequest++;
    riwayatRequest++;
    S.izinPage = null;
    tutupSheet(true);
    simpan.hapus(KUNCI_TOKEN);
    Object.assign(S, { layar: 'login', tab: 'beranda', profil: null, ringkasan: null, riwayat: null, bulan: null, notice: pesan, mengirim: false });
    render();
}

async function masukKeUtama() {
    S.layar = 'utama';
    S.tab = 'beranda';
    try {
        await muatRingkasan();
    } catch (e) {
        if (e.kode === 'wajib_ganti_password') return (S.layar = 'ganti'), render();
        if (e.kode === 'akun_nonaktif') return keluarLokal(e.message);
        toast(e.message, 'err');
    }
    render();
}

/* ------------------------------------------------------------- layar: login */
function merek() {
    return h('div', { class: 'merek' },
        h('span', { class: 'mgrow mgrow-dark' },
            h('img', { src: '/images/logo-mtu.svg', alt: 'Logo MTU', width: '48', height: '40' }),
            h('span', {}, h('strong', {}, 'M-GROW', h('span', { class: 'mgrow-dot' }, '.')),
                h('small', {}, 'Outsorsching Service'))));
}

function layarLogin() {
    const galat = h('div', { class: 'galat hidden', role: 'alert' });
    const nip = h('input', { type: 'text', id: 'nip', autocomplete: 'username', required: true, autocapitalize: 'characters', spellcheck: 'false' });
    const password = h('input', { type: 'password', id: 'password', autocomplete: 'current-password', required: true });
    const tombol = h('button', { class: 'tombol', type: 'submit' }, 'Masuk');

    const form = h('form', {
        novalidate: true,
        onsubmit: async (ev) => {
            ev.preventDefault();
            galat.classList.add('hidden');
            if (!nip.value.trim() || !password.value) {
                galat.textContent = 'NIP dan password wajib diisi.';
                return galat.classList.remove('hidden');
            }
            tombol.disabled = true;
            tombol.textContent = 'Memeriksa...';
            try {
                const res = await api.login(nip.value.trim(), password.value, namaPerangkat(navigator.userAgent, idPerangkat()));
                simpan.set(KUNCI_TOKEN, res.token);
                S.profil = res.karyawan;
                S.notice = '';
                if (res.must_change_password) {
                    S.layar = 'ganti';
                    return render();
                }
                await masukKeUtama(); // langsung ke halaman Absen
            } catch (e) {
                galat.textContent = e.message;
                galat.classList.remove('hidden');
                tombol.disabled = false;
                tombol.textContent = 'Masuk';
            }
        },
    }, h('label', { for: 'nip' }, 'NIP'), nip, h('label', { for: 'password' }, 'Password'), password, tombol, galat);

    return h('div', { class: 'layar-gelap' },
        merek(),
        h('div', { class: 'kartu' },
            h('h1', {}, 'Masuk'),
            h('p', { class: 'muted' }, 'Masukkan NIP dan password karyawan Anda.'),
            S.notice ? h('div', { class: 'info' }, S.notice) : null,
            form),
    );
}

/* ----------------------------------------------------- layar: daftarkan Password */
function layarGanti() {
    const dariAkun = S.layar === 'ganti-akun';
    const galat = h('div', { class: 'galat hidden', role: 'alert' });
    const lama = h('input', { type: 'password', id: 'lama', autocomplete: 'current-password', required: true });
    const baru = h('input', { type: 'password', id: 'baru', autocomplete: 'new-password', required: true, maxlength: '72' });
    const ulang = h('input', { type: 'password', id: 'ulang', autocomplete: 'new-password', required: true, maxlength: '72' });
    const tombol = h('button', { class: 'tombol', type: 'submit' }, 'Simpan Password');

    const form = h('form', {
        novalidate: true,
        onsubmit: async (ev) => {
            ev.preventDefault();
            galat.classList.add('hidden');
            const salah = pesanPassword(baru.value) || (baru.value !== ulang.value ? 'Konfirmasi Password tidak sama.' : null);
            if (salah) {
                galat.textContent = salah;
                return galat.classList.remove('hidden');
            }
            tombol.disabled = true;
            try {
                await api.gantiPassword({ current_password: lama.value, password: baru.value, password_confirmation: ulang.value });
                toast('Password berhasil didaftarkan.', 'ok');
                await masukKeUtama();
            } catch (e) {
                galat.textContent = e.message;
                galat.classList.remove('hidden');
                tombol.disabled = false;
            }
        },
    },
    h('label', { for: 'lama' }, 'Password saat ini'), lama,
    h('label', { for: 'baru' }, 'Password baru'), baru,
    h('label', { for: 'ulang' }, 'Ulangi Password baru'), ulang,
    tombol, galat);

    return h('div', { class: 'layar-gelap' },
        merek(),
        h('div', { class: 'kartu' },
            h('button', {class:'tombol garis kecil', onclick:() => {
                if (!dariAkun) return keluarLokal();
                S.layar = 'utama'; S.tab = 'akun'; render();
            }}, '‹ Kembali'),
            h('h1', {}, dariAkun ? 'Ganti Password' : 'Buat password'),
            h('p', { class: 'muted' }, 'Gunakan minimal 8 karakter dengan huruf dan angka. Password ini berlaku untuk Absen dan portal Pelamar.'),
            form,
            h('button', { class: 'tombol garis kecil', type: 'button', onclick: () => keluarLokal() }, 'Keluar')),
    );
}

// Ikon garis memakai geometri lokal agar tetap tersedia saat offline.
const bentukIkon = {
    pengaturan: 'M9.5 3l.6-1h3.8l.6 2.3 1.7 1 2.3-.6 1.9 3.3-1.7 1.7v2l1.7 1.7-1.9 3.3-2.3-.6-1.7 1-.6 2.3h-3.8l-.6-2.3-1.7-1-2.3.6-1.9-3.3 1.7-1.7v-2L3.6 8l1.9-3.3 2.3.6 1.7-1z M15 11a3 3 0 1 1-6 0 3 3 0 1 1 6 0z',
    kalender: 'M3 5h18v16H3zM3 10h18M8 3v4m8-4v4M7 14h3m3 0h3',
    beranda: 'M3 10 12 3l9 7v11h-6v-7H9v7H3z',
    riwayat: 'M3 11a9 9 0 1 1 2 7M3 5v6h6m3-4v5l3 2',
    akun: 'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0zM4 21v-2a8 8 0 0 1 16 0v2',
    order: 'M2 5h12v12H2zM14 9h4l4 5v3h-8M8 18a2 2 0 1 1-4 0 2 2 0 1 1 4 0m12 0a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
    izin: 'M4 5h16v16H4zm0 5h16M8 3v4m8-4v4',
    sakit: 'M12 5v14m-7-7h14',
    lainnya: 'M4 4h16v13H9l-5 4zM8 9h8m-8 4h5',
    absen: 'M3 8V4h5m8 0h5v4m0 8v4h-5m-8 0H3v-4m4-4 3 3 6-6',
};
function ikon(nama) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', 'ikon');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', bentukIkon[nama]);
    svg.append(path);
    return svg;
}

/* ----------------------------------------------------------- layar: utama */
let permintaanLibur = 0;
async function muatLibur(bulan, segarkan = false) {
    const urutan = ++permintaanLibur;
    S.bulanLibur = bulan;
    if (!segarkan) {
        S.libur = null;
        render();
    }
    try {
        const data = await api.kalenderLibur(bulan);
        if (urutan !== permintaanLibur || S.tab !== 'libur') return;
        S.libur = data;
    } catch (error) {
        if (urutan !== permintaanLibur || S.tab !== 'libur') return;
        S.libur = { error: error.message };
    }
    render();
}

function kalenderLibur() {
    const bulan = S.bulanLibur;
    const panel = h('section', {class:'kartu'}, h('h2', {}, 'Jadwal Libur'),
        h('div', {class:'bulan-bar'},
            h('button', {class:'tombol garis kecil', 'aria-label':'Bulan sebelumnya', onclick:() => muatLibur(geserBulan(bulan,-1))}, '‹'),
            h('strong', {}, namaBulan(bulan)),
            h('button', {class:'tombol garis kecil', 'aria-label':'Bulan berikutnya', onclick:() => muatLibur(geserBulan(bulan,1))}, '›')));
    if (!S.libur || S.libur.error) {
        panel.append(h('p', {role:'status'}, S.libur?.error || 'Memuat jadwal…'));
        if (S.libur?.error) panel.append(h('button', {class:'tombol garis', onclick:() => muatLibur(bulan)}, 'Coba lagi'));
    } else {
        const tanggalLibur = new Map();
        for (const libur of S.libur.data) {
            const labels = tanggalLibur.get(libur.tanggal) || [];
            labels.push(libur.status);
            tanggalLibur.set(libur.tanggal, labels);
        }
        const [tahun, nomorBulan] = bulan.split('-').map(Number);
        const pertama = new Date(Date.UTC(tahun, nomorBulan-1, 1));
        const jumlahHari = new Date(Date.UTC(tahun, nomorBulan, 0)).getUTCDate();
        const grid = h('div', {class:'kalender-libur'}, ['Sen','Sel','Rab','Kam','Jum','Sab','Min'].map(d => h('strong', {}, d)));
        for (let i=0; i<(pertama.getUTCDay()+6)%7; i++) grid.append(h('span', {'aria-hidden':'true'}));
        for (let hari=1; hari<=jumlahHari; hari++) {
            const tanggal = bulan + '-' + String(hari).padStart(2,'0');
            const labels = tanggalLibur.get(tanggal);
            grid.append(h('div', {class:labels ? 'hari-libur' : 'hari', 'data-kategori':labels?.join(' '), 'aria-current':tanggal === S.ringkasan?.tanggal ? 'date' : null},
                hari, ...(labels || []).map(label => h('small', {}, label))));
        }
        panel.append(grid, h('div', {class:'legenda-libur'}, ['Libur','Sakit','Lain-lain'].map(label =>
            h('span', {'data-kategori':label}, label))));
        if (!tanggalLibur.size) panel.append(h('p', {class:'muted'}, 'Belum ada jadwal libur bulan ini.'));
    }
    return h('div', {}, kembaliBeranda(), panel);
}

function tabBeranda() {
    const r = S.ringkasan;
    const sekarang = new Date(Date.now() + S.offset);

    return h('div', {},
        h('div', { class: 'kartu kartu-jam' },
            h('div', { class: 'tgl' }, formatTanggalPanjang(sekarang, r?.zona_waktu)),
            h('div', { class: 'jam', id: 'jam' }, formatJamLengkap(sekarang, r?.zona_waktu)),
            h('div', { class: 'muted' }, 'Waktu')),
        h('section', { class: 'kartu jadwal-order' }, h('h2', {}, 'Jadwal Order Saya'),
            r?.order_driver?.length ? r.order_driver.map(t => h('article', { class: 'rincian-order' },
                h('div', {}, h('small', {}, t.kode_order + ' · ' + formatTanggalPendek(t.berangkat.slice(0, 10))),
                    h('div', {}, h('strong', {}, t.berangkat.slice(11, 16) + ' WIB'), ' • ' + t.tujuan)),
                h('div', {}, h('small', {}, 'Pemberi instruksi: ' + t.pemberi_instruksi), h('div', {}, t.instruksi))))
                : h('p', { class: 'muted' }, r ? 'Belum ada jadwal order.' : 'Jadwal belum dimuat.')),
        h('div', { class: 'aksi-beranda' },
            h('button', { class: 'tombol garis', type: 'button', id: 'aktivitas-hari-ini', onclick: () => { S.tab = 'hari'; render(); } }, ikon('riwayat'), h('span', {}, 'Aktivitas Hari Ini')),
            h('button', { class: 'tombol garis', type: 'button', id: 'pilih-izin', disabled: !S.online || !r, onclick: () => { S.tab = 'izin'; S.filterIzin = filterAwal(); muatIzin(); } }, ikon('izin'), h('span', {}, 'Izin')),
            h('button', {class:'tombol garis', id:'cek-libur', disabled:!S.online || !r, onclick:() => {
                S.tab = 'libur';
                muatLibur(r.tanggal.slice(0,7));
            }}, ikon('kalender'), h('span', {}, 'Jadwal Libur')),
            h('button', { class: 'tombol besar tombol-absen', id: 'tombol-absen', type: 'button', disabled: !S.online || !r, onclick: bukaMenuOrder }, 'Absen')),
        (r?.pemeriksaan_order ?? []).map(kartuPemeriksaan),

    );
}

function kartuPemeriksaan(order) {
    const bukti = order.bukti.map(b => ({...b, jenis:'order', tujuan:order.tujuan, tanggal:(b.tanggal || order.berangkat).slice(0,10)}));
    const akhir = bukti.find(b => b.status === 'ditolak') || bukti.find(b => b.status === 'klarifikasi') ||
        bukti.find(b => b.tahap_order === 'selesai') || bukti[0];
    return akhir && barisAktivitas({...akhir, bukti}, order);
}

function jawabKlarifikasi(order, bukti) {
    bukaSheet('Klarifikasi bukti ' + bukti.tahap_order);
    const galat = kotakGalat();
    const pesan = h('textarea', { id: 'jawaban-order', maxlength: 1000 });
    const file = h('input', { id: 'lampiran-order', type: 'file', accept: 'image/jpeg,image/png,application/pdf' });
    const tombol = h('button', { class: 'tombol', type: 'button' }, 'Kirim jawaban');
    tombol.onclick = () => kirim({ tombol, galat, jalankan: () => {
        const form = new FormData();
        form.append('jawaban', pesan.value.trim());
        form.append('revisi', String(order.revisi));
        if (file.files[0]) form.append('lampiran', file.files[0]);
        return api.klarifikasi(order.id, bukti.tahap_order, form);
    } });
    isiSheet(h('p', {}, bukti.alasan_penolakan), h('label', { for: pesan.id }, 'Penjelasan Anda'), pesan,
        h('label', { for: file.id }, 'Lampiran tambahan (opsional, JPG/PNG/PDF, maks. 5 MB)'), file, galat, tombol);
}

function kembaliBeranda() {
    return h('button', { class: 'tombol garis kecil', onclick: () => { S.tab = 'beranda'; render(); } }, '‹ Beranda');
}

function kelompokOrder(rows) {
    const groups = new Map();
    const hasil = [];
    for (const row of rows) {
        if (row.jenis !== 'order') { hasil.push(row); continue; }
        const key = row.order_id || 'arsip-' + row.id;
        if (!groups.has(key)) {
            const order = {...row, bukti: [...(row.pasangan || [])]};
            groups.set(key, order);
            hasil.push(order);
        }
        groups.get(key).bukti.push(row);
    }
    for (const order of groups.values()) {
        order.bukti = [...new Map(order.bukti.map(b => [b.id,b])).values()];
        const utama = order.bukti.find(b => b.status === 'ditolak') || order.bukti.find(b => b.status === 'klarifikasi') ||
            order.bukti.find(b => b.status === 'menunggu') || order.bukti.find(b => b.tahap_order === 'selesai') || order;
        order.status = utama.status;
        order.status_label = utama.status_label;
    }
    return hasil;
}

function badgeAktivitas(k) {
    const sah = ['tercatat','disetujui'].includes(k.status);
    return h('span', {class: 'lencana ' + (sah ? 'green' : k.status === 'ditolak' ? 'red' : 'amber')},
        sah ? 'Tercatat' : k.status_label || ({menunggu:'Menunggu Keputusan', klarifikasi:'Perlu klarifikasi', ditolak:'Ditolak'})[k.status]);
}

async function fotoBukti(k) {
    const panel = bukaSheet('Selfie ' + (k.tahap_order || 'order'));
    isiSheet(h('p', {}, 'Memuat foto…'));
    try {
        const blob = await api.fotoOrder(k.id);
        if (sheet !== panel) return;
        const url = URL.createObjectURL(blob);
        panel.bersih.push(() => URL.revokeObjectURL(url));
        isiSheet(h('img', {class:'foto-bukti', src:url, alt:'Selfie bukti order'}));
    } catch (e) { if (sheet === panel) isiSheet(h('p', {}, e.message)); }
}

function barisAktivitas(k, orderAdmin) {
    const isOrder = k.jenis === 'order';
    const detail = h('button', {class:'judul-log', type:'button', onclick:() => detailCatatan(k)},
        h('small', {}, formatTanggalPendek(k.tanggal) + ' ' + k.tanggal.slice(0,4)),
        h('strong', {}, isOrder ? 'Order · ' + k.tujuan : 'Izin ' + (k.kategori_label || k.kategori_izin)));
    const card = h('article', {class:'baris-log item-riwayat'}, detail, badgeAktivitas(k));
    if (isOrder) {
        const waktu = h('div', {class:'jam-order'});
        for (const tahap of ['berangkat','selesai']) {
            const b = k.bukti.find(x => (x.tahap_order || 'berangkat') === tahap);
            waktu.append(h('div', {}, h('small', {}, tahap === 'berangkat' ? 'Berangkat' : 'Selesai'),
                b?.ada_foto ? h('button', {class:'jam-foto', onclick:() => fotoBukti(b)}, formatJam(b.jam)) : h('strong', {}, b ? formatJam(b.jam) : '–')));
        }
        card.append(waktu);
        for (const b of k.bukti) {
            if (orderAdmin && b.status === 'klarifikasi') card.append(b.aksi_terakhir === 'jawaban'
                ? h('p', {}, 'Jawaban sudah dikirim ke Admin.')
                : h('button', {class:'tombol garis', onclick:() => jawabKlarifikasi(orderAdmin,b)}, 'Jawab klarifikasi'));
        }
    } else {
        card.append(h('strong', {class:'jam-izin'}, formatJam(k.jam)));
        if (k.kategori_izin !== 'libur') {
            card.append(h('p', {}, k.alasan || '—'));
            if (k.ada_lampiran) card.append(h('button', {class:'tombol garis', onclick:() => lihatSkd(k)}, 'Lihat SKD'));
            if (k.pengganti) card.append(h('p', {}, 'Driver pengganti: ' + k.pengganti));
            if (k.alasan_penolakan) card.append(h('p', {}, 'Alasan penolakan: ' + k.alasan_penolakan));
        }
    }
    return card;
}

function aktivitasHariIni() {
    const r = S.ringkasan;
    const rows = r?.hari_ini ?? [];
    return h('section', { id: 'kartu-hari-ini' }, kembaliBeranda(), h('h2', {}, 'Aktivitas Hari Ini'), h('div', {class:'kartu'},
        r?.tanggal && h('p', { class: 'muted' }, formatTanggalPendek(r.tanggal)),
        r?.jadwal && h('p', {}, r.jadwal === 'libur' ? 'Libur terjadwal' : 'Hari ini dijadwalkan kerja'),
        (r?.menggantikan ?? []).map(n => h('p', {}, 'Penugasan pengganti untuk ' + n)),
        rows.length ? kelompokOrder(rows).map(k => barisAktivitas(k)) : h('p', { class: 'muted' }, 'Belum ada aktivitas hari ini')));
}

function filterAwal() { return { kategori: '', tanggal: '', page: 1 }; }

async function muatIzin() {
    const filter = { ...S.filterIzin };
    const request = ++izinRequest;
    S.izinPage = null;
    render();
    try {
        const hasil = await api.daftarIzin(filter);
        if (request === izinRequest) S.izinPage = hasil;
    } catch (e) {
        if (request === izinRequest) S.izinPage = { error: e.message };
    }
    if (S.tab === 'izin') render();
}
let izinRequest = 0;

async function lihatSkd(k) {
    const tab = window.open('about:blank', '_blank');
    if (!tab) return toast('Izinkan pop-up untuk melihat SKD.', 'err');
    tab.opener = null;
    try {
        const blob = await api.skd(k.id);
        if (!['application/pdf', 'image/jpeg', 'image/png'].includes(blob.type)) throw new Error('Format SKD tidak didukung.');
        const url = URL.createObjectURL(blob);
        tab.location.replace(url);
        setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch (e) { tab.close(); toast(e.message, 'err'); }
}

function detailCatatan(k) {
    const judul = ringkasKegiatan(k).judul;
    bukaSheet(judul);
    const info = [
        ['Tanggal', formatTanggalPendek(k.tanggal) + ' ' + k.tanggal.slice(0, 4)], ['Waktu', k.jam], ['Masuk', k.jam_masuk], ['Pulang', k.jam_pulang],
        ['Tujuan', k.tujuan], ['Lokasi HP', k.nama_lokasi], ['Koordinat', k.lokasi_aktual && formatKoordinat(k.lokasi_aktual.latitude, k.lokasi_aktual.longitude)],
        ['Jarak kantor', k.jarak_kantor_meter != null && k.jarak_kantor_meter + ' m'],
        ['Alasan', k.alasan], ['Keterangan', k.keterangan], ['Driver pengganti', k.pengganti],
        ['Admin', k.admin || (k.kategori_izin === 'sakit' && 'Belum ada keputusan Admin')],
        ['Waktu keputusan', k.diputuskan_pada && new Date(k.diputuskan_pada).toLocaleString('id-ID', {timeZone:'Asia/Jakarta'})],
        ['Alasan penolakan', k.alasan_penolakan],
    ];
    const skd = h('button', {class:'tombol garis', onclick:() => lihatSkd(k)}, 'Lihat SKD');
    isiSheet(badgeAktivitas(k),
        ...(k.bukti || []).filter(b => b.ada_foto).map(b => h('button', {class:'tombol garis', onclick:() => fotoBukti(b)}, 'Lihat selfie ' + (b.tahap_order || 'berangkat'))),
        h('dl', { class: 'detail-log' }, info.filter(([,v]) => v).map(([label,value]) =>
            h('div', {}, h('dt', {}, label), h('dd', {}, value)))),
        k.kategori_izin === 'sakit' && (k.ada_lampiran ? skd : h('p', { class: 'muted' }, 'SKD tidak dilampirkan.')));
}

function daftarRiwayat(izin) {
    const f = izin ? S.filterIzin : S.filterRiwayat;
    const update = () => izin ? muatIzin() : render();
    const ubah = (key, value) => { f[key] = value; f.page = 1; update(); };
    const kategori = izin ? {libur:'Libur', sakit:'Sakit', lainnya:'Lain-lain'} : {order:'Order', izin:'Izin'};
    const select = h('select', { 'aria-label': 'Filter jenis', onchange: e => ubah('kategori', e.target.value) },
        h('option', { value: '' }, izin ? 'Semua Status' : 'Semua jenis'),
        Object.entries(kategori).map(([value,label]) => h('option', { value, selected: value === f.kategori }, label)));
    const bulan = S.bulan;
    const pindah = delta => { S.bulan = geserBulan(bulan, delta); f.page = 1; f.tanggal = ''; muatRiwayat(); };
    const button = (label, action, disabled = false) => h('button', { class: 'tombol garis kecil', onclick: action, disabled }, label);
    const nav = izin ? kembaliBeranda() : h('div', {class:'bulan-bar'}, button('‹', () => pindah(-1)), h('strong', {}, namaBulan(bulan)),
        button('›', () => pindah(1), bulan >= bulanSekarang(new Date(Date.now() + S.offset), S.ringkasan?.zona_waktu)));
    const filters = h('div', {class:'filter-log'}, select, h('input', {type:'date', 'aria-label':'Tanggal', value:f.tanggal,
        onchange:e => {
            const value = e.target.value;
            if (!izin && value && value.slice(0,7) !== bulan) {
                S.bulan = value.slice(0,7); f.tanggal = value; f.page = 1; muatRiwayat();
            } else ubah('tanggal', value);
        }}));
    const data = izin ? S.izinPage : S.riwayat;
    const root = h('div', {}, nav, h('h2', {}, izin ? 'Riwayat Izin' : 'Riwayat'), filters);
    if (izin) root.append(h('button', {id:'ajukan-izin', class:'tombol', disabled: !S.online, onclick:alurIzin}, 'Ajukan izin'));
    if (!data || data.error) {
        root.append(h('p', {class:'muted'}, data?.error || 'Memuat riwayat…'));
        if (data?.error) root.append(button('Coba lagi', izin ? muatIzin : muatRiwayat));
        return root;
    }
    let rows = data.data || [];
    if (!izin) {
        rows = rows
            .filter(k => (!f.tanggal || k.tanggal === f.tanggal) && (!f.kategori || k.jenis === f.kategori))
            .sort((a,b) => (b.tanggal + (b.jam || b.jam_masuk || '')).localeCompare(a.tanggal + (a.jam || a.jam_masuk || '')));
        rows = kelompokOrder(rows);
        root.append(h('div', {class:'kartu kartu-jam statistik-log'}, ['izin','order'].map(j =>
            h('div', {}, j === 'izin' ? 'Izin' : 'Order', h('strong', {}, rows.filter(k => k.jenis === j).length)))));
    }
    const pages = izin ? data.meta.last_page : Math.max(1, Math.ceil(rows.length / 7));
    if (!izin) rows = rows.slice((f.page - 1)*7, f.page*7);
    root.append(h('section', {class:'kartu daftar-log', id: izin ? 'kartu-izin' : 'daftar-riwayat'},
        rows.length ? rows.map(k => barisAktivitas(k)) : h('p', {class:'muted'}, 'Tidak ada catatan sesuai filter.')));
    if (pages > 1) root.append(h('div', {class:'bulan-bar'}, button('Sebelumnya', () => { f.page--; update(); }, f.page <= 1),
        h('span', {}, f.page + ' / ' + pages), button('Berikutnya', () => { f.page++; update(); }, f.page >= pages)));
    return root;
}

document.addEventListener('click', (event) => {
    const menu = document.querySelector('.setting-driver[open]');
    if (menu && !menu.contains(event.target)) menu.open = false;
});
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const menu = document.querySelector('.setting-driver[open]');
    if (menu) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});

function tabAkun() {
    const p = S.profil || {};
    const avatar = h('div', {class:'avatar-driver', 'aria-label':'Foto profil'}, ikon('akun'));
    if (p.ada_foto) {
        api.fotoProfil().then(blob => {
            if (!avatar.isConnected) return;
            const reader = new FileReader();
            reader.onload = () => avatar.replaceChildren(h('img', {src:reader.result, alt:'Foto profil driver'}));
            reader.readAsDataURL(blob);
        }).catch(e => { if (avatar.isConnected) toast(e.message, 'err'); });
    }
    const pemicu = h('summary', { 'aria-label': 'Pengaturan akun', title: 'Pengaturan akun' }, ikon('pengaturan'));
    const menu = h('details', { class: 'setting-driver' }, pemicu);
    function pilihan(label, aksi) {
        return h('button', { type: 'button', onclick: () => {
            menu.open = false;
            pemicu.focus();
            aksi();
        } }, label);
    }
    menu.append(h('div', { class: 'menu-pengaturan' },
        pilihan('Ubah Foto', aturFoto),
        pilihan('Ganti Password', () => { S.layar = 'ganti-akun'; render(); }),
        pilihan('Keluar', async () => {
            try { await api.logout(); } catch { /* Sesi lokal juga ditutup saat offline. */ } finally { keluarLokal(); }
        })));
    return h('div', {}, menu, h('section', {class:'kartu identitas-akun'}, avatar,
        h('h2', {}, 'M-Grow'), h('small', {}, 'PT Multi Talent Universal'),
        h('dl', {class:'detail-log'}, [['Nama Driver',p.nama],['NIP',p.nip],['Unit',p.jabatan],['Tahun Bergabung',p.tahun_bergabung]]
            .map(([label,value]) => h('div', {}, h('dt', {}, label), h('dd', {}, value || '—'))))),
        S.pasang && h('button', {class:'tombol garis', onclick:async () => { await S.pasang.prompt(); S.pasang = null; render(); }}, 'Pasang aplikasi'),
        !S.pasang && /iPhone|iPad|iPod/i.test(navigator.userAgent) && !navigator.standalone && h('p', {}, 'Untuk memasang aplikasi, pilih Bagikan lalu Tambah ke Layar Utama.'));
}

function aturFoto() {
    bukaSheet('Ubah Foto');
    const profil = S.profil;
    const input = h('input', {type:'file', accept:'image/jpeg,image/png', 'aria-label':'Foto profil'});
    async function simpan(hapus) {
        if (S.mengirim) return;
        if (!hapus && !input.files.length) return toast('Pilih foto terlebih dahulu.', 'err');
        S.mengirim = true;
        try {
            const form = new FormData();
            if (!hapus) form.append('foto', input.files[0]);
            const hasil = hapus ? await api.hapusFoto() : await api.ubahFoto(form);
            profil.ada_foto = hasil.ada_foto;
            tutupSheet(true);
            render();
        } catch (e) { toast(e.message, 'err'); } finally { S.mengirim = false; }
    }
    isiSheet(h('p', {}, 'Pilih JPG atau PNG, maksimal 2 MB.'), input,
        h('button', {class:'tombol', onclick:() => simpan(false)}, 'Simpan foto'),
        profil.ada_foto && h('button', {class:'tombol garis', onclick:() => simpan(true)}, 'Hapus foto'));
}

function layarUtama() {
    const isi = S.tab === 'beranda' ? tabBeranda() : S.tab === 'libur' ? kalenderLibur() : S.tab === 'hari' ? aktivitasHariIni() : S.tab === 'izin' ? daftarRiwayat(true) : S.tab === 'riwayat' ? daftarRiwayat(false) : tabAkun();
    const tab = (id, ikon, label) => h('button', { class: S.tab === id ? 'aktif' : '', type: 'button', onclick: () => { S.tab = id; if (id === 'riwayat') { S.filterRiwayat = filterAwal(); muatRiwayat(); } else render(); } }, h('span', { class: 'ik' }, ikon), label);

    return h('div', {},
        h('div', { class: `offline ${S.online ? 'hidden' : ''}`, id: 'banner-offline' }, 'Tidak ada koneksi internet. Absen membutuhkan koneksi.'),
        h('div', { class: 'atas' },
            h('div', { class: 'baris' },
                h('div', { class: 'identitas-driver' },
                    h('div', {}, h('strong', { class: 'nama' }, S.profil?.nama || 'Karyawan'),
                        S.profil?.jabatan ? h('span', { class: 'jabatan' }, ' • ' + S.profil.jabatan) : null),
                    h('small', {}, 'NIP ' + (S.profil?.nip || '—'))),
                merek())),
        h('nav', { class: 'nav', 'aria-label': 'Navigasi utama' }, tab('beranda', '⌂', 'Beranda'), tab('riwayat', '☰', 'Riwayat'), tab('akun', ikon('akun'), 'Akun')),
        h('div', { class: 'konten' }, isi),
    );
}

/* ================================================================== sheet */
let sheet = null; // { el, isi, judul, bersih: [fungsi] }

function bukaSheet(judul) {
    tutupSheet(true);
    const h2 = h('h2', { id: 'judul-sheet', tabindex: '-1' }, judul);
    const isi = h('div', { class: 'sheet-isi' });
    const tutup = h('button', { class: 'sheet-tutup', type: 'button', 'aria-label': 'Tutup', onclick: () => tutupSheet() }, '×');
    const el = h('div', { class: 'sheet', id: 'sheet', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'judul-sheet' },
        h('div', { class: 'panel' }, h('div', { class: 'sheet-kepala' }, h2, tutup), isi));
    const pemicu = document.activeElement;
    document.getElementById('app').inert = true;
    document.body.append(el);
    h2.focus();
    el.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') tutupSheet();
        if (e.key !== 'Tab') return;
        const fokus = [...el.querySelectorAll('button:enabled, input:enabled, textarea')].filter(node => node.getClientRects().length);
        const tujuan = e.shiftKey ? fokus.at(-1) : fokus[0];
        if (document.activeElement === (e.shiftKey ? fokus[0] : fokus.at(-1)) || (e.shiftKey && document.activeElement === h2)) {
            e.preventDefault();
            tujuan?.focus();
        }
    });
    sheet = { el, isi, pemicu, judul: h2, bersih: [] };
    return sheet;
}

/** paksa = penutupan oleh program (setelah sukses). Pengguna tidak bisa menutup saat pengiriman berjalan. */
function tutupSheet(paksa = false) {
    if (!sheet || (S.mengirim && !paksa)) return;
    for (const f of sheet.bersih) { try { f(); } catch { /* abaikan */ } }
    sheet.el.remove();
    document.getElementById('app').inert = false;
    sheet.pemicu?.focus();
    sheet = null;
}

function isiSheet(...nodes) {
    if (!sheet) return;
    sheet.isi.replaceChildren(...nodes.flat().filter(Boolean));
    sheet.judul.focus();
}

/** Satu penekanan Kirim: tombol dikunci selama proses; kunci tetap sama bila perlu kirim ulang. */
async function kirim({ tombol, galat, jalankan }) {
    if (S.mengirim) return;
    S.mengirim = true;
    galat.classList.add('hidden');
    tombol.disabled = true;
    tombol.replaceChildren(h('span', { class: 'pemuat' }));
    try {
        const res = await jalankan();
        S.mengirim = false;
        tutupSheet(true);
        toast(res.message, res.duplikat ? '' : 'ok');
        try { await muatRingkasan(); } catch { /* ditangani saatTidakSah */ }
        if (S.tab === 'izin') await muatIzin(); else render();
    } catch (e) {
        S.mengirim = false;
        if (e.kode === 'wajib_ganti_password') { tutupSheet(true); S.layar = 'ganti'; return render(); }
        if (e.kode === 'akun_nonaktif') return keluarLokal(e.message);
        if (!sheet) return;
        galat.textContent = e.message;
        galat.classList.remove('hidden');
        tombol.disabled = false;
        tombol.textContent = 'Coba Kirim Lagi';
    }
}

const kotakGalat = () => h('div', { class: 'galat hidden', role: 'alert' });

/* ------------------------------------------------------------ pilih jenis */
function pilihan(id, simbol, judul, isi, aksi) {
    return h('button', { class: 'pilihan', id, type: 'button', onclick: aksi },
        ikon(simbol), h('span', {}, h('strong', {}, judul), h('span', { class: 'muted' }, isi)));
}

function bukaMenuOrder() {
    bukaSheet('Order');
    isiSheet(h('div', { class: 'pilihan-daftar' },
        pilihan('pilih-order', 'order', 'Berangkat', 'Kirim bukti sebelum berangkat.', () => alurOrder('berangkat')),
        pilihan('pilih-selesai', 'order', 'Selesai order', 'Kirim bukti setelah tiba di tujuan.', () => alurOrder('selesai'))));
}

/* ------------------------------------------------------------------ order */
/** Lokasi terkini dari GPS HP. Menolak dengan {pesan, kode} agar kamera tetap terkunci. */
function ambilPosisi({ umurMaks = 0, batas = 20000 } = {}) {
    return new Promise((resolve, reject) => {
        if (!('geolocation' in navigator)) return reject({ pesan: 'Browser ini tidak mendukung lokasi.', kode: 0 });
        navigator.geolocation.getCurrentPosition(
            (p) => resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude, akurasi: p.coords.accuracy }),
            (e) => reject({ pesan: pesanGeolokasi(e.code), kode: e.code }),
            { enableHighAccuracy: true, maximumAge: umurMaks, timeout: batas },
        );
    });
}

async function alurOrder(tahap) {
    try {
        await muatRingkasan();
    } catch {
        return toast('Jadwal belum bisa dimuat. Periksa koneksi lalu coba lagi.', 'err');
    }
    if (S.layar !== 'utama') return;
    const selesai = tahap === 'selesai';
    const judul = selesai ? 'Selesai order' : 'Berangkat';
    const s = bukaSheet(judul);
    const o = { kunci: buatKunci(), tujuan: '', posisi: null, janjiPosisi: null, posisiSelfie: null, galatPosisiSelfie: null, stream: null, blob: null, url: null, percobaan: 0 };

    const matikanKamera = () => { o.stream?.getTracks().forEach((t) => t.stop()); o.stream = null; };
    s.bersih.push(() => { matikanKamera(); if (o.url) URL.revokeObjectURL(o.url); o.percobaan = -1; });

    const langkah = (aktif) => h('ol', { class: 'langkah', 'aria-label': 'Tahap Order' },
        ['Tujuan', 'Lokasi', 'Selfie', 'Kirim'].map((nama, i) =>
            h('li', { 'aria-current': i === aktif ? 'step' : null }, nama)));

    /* Tahap 1: tujuan pengantaran */
    function tahapTujuan() {
        o.percobaan++;
        s.judul.textContent = judul;
        const galat = kotakGalat();
        const tugas = selesai
            ? (S.ringkasan.pemeriksaan_order ?? []).filter(t => t.bukti.some(b => b.tahap_order === 'berangkat') && !t.bukti.some(b => b.tahap_order === 'selesai'))
            : (S.ringkasan?.order_driver ?? []).filter(t => t.berangkat.slice(0, 10) === S.ringkasan.tanggal);
        const input = h('select', { id: 'tujuan' }, h('option', { value: '' }, 'Pilih order dari Admin'),
            tugas.map(t => h('option', { value: t.id }, t.berangkat.slice(selesai ? 0 : 11, 16) + ' · ' + t.tujuan + ' · ' + t.instruksi)));
        input.value = o.orderId ?? '';
        const lanjut = h('button', { class: 'tombol', id: 'lanjut-tujuan', type: 'button', disabled: !tugas.length }, 'Lanjut ke lokasi');
        lanjut.onclick = () => {
            const terpilih = tugas.find(t => String(t.id) === input.value);
            if (!terpilih) {
                galat.textContent = 'Pilih order dari Admin terlebih dahulu.';
                return galat.classList.remove('hidden');
            }
            o.orderId = terpilih.id;
            o.tujuan = terpilih.tujuan;
            tahapLokasi();
        };
        isiSheet(langkah(0), h('label', { for: 'tujuan' }, tugas.length ? 'Pilih order' : (selesai ? 'Belum ada order yang bisa diselesaikan' : 'Belum ada order untuk hari ini')), input, h('p', { class: 'petunjuk' }, selesai ? 'Setelah kendaraan berhenti di tujuan, ambil selfie dan kirim lokasi.' : 'Catat sebelum berangkat, saat kendaraan masih berhenti. Lokasi HP diperiksa sebelum kamera dibuka.'), galat,
            h('div', { class: 'aksi' }, h('button', { class: 'tombol garis', type: 'button', onclick: bukaMenuOrder }, 'Kembali'), lanjut));
    }

    /* Tahap 2: lokasi terkini HP. Selama belum terbaca, kamera TERKUNCI. */
    function tahapLokasi() {
        s.judul.textContent = judul + ' · Lokasi HP';
        const nomor = ++o.percobaan;
        o.posisi = null;

        const status = h('div', { class: 'kotak-status cari', id: 'status-lokasi', role: 'status' }, h('span', { class: 'pemuat gelap' }), ' Mencari lokasi terkini HP...');
        const kunci = h('div', { class: 'kamera-terkunci', id: 'kamera-terkunci' }, 'Kamera terkunci sampai lokasi HP terbaca.');
        const aksi = h('div', { class: 'aksi' }, h('button', { class: 'tombol garis', type: 'button', onclick: tahapTujuan }, 'Kembali'));
        isiSheet(langkah(1), h('p', { class: 'muted' }, `Tujuan: ${o.tujuan}`), status, kunci, aksi);

        ambilPosisi({ umurMaks: 0, batas: 20000 }).then((pos) => {
            if (nomor !== o.percobaan || !sheet) return;
            o.posisi = pos;
            status.className = 'kotak-status ok';
            status.replaceChildren(`Lokasi terbaca (akurasi ±${Math.round(pos.akurasi)} m). Membuka kamera...`);
            setTimeout(() => { if (nomor === o.percobaan && sheet) tahapKamera(); }, 400);
        }).catch((err) => {
            if (nomor !== o.percobaan || !sheet) return;
            status.className = 'kotak-status gagal';
            status.replaceChildren(err?.pesan || 'Lokasi tidak dapat dibaca.');
            aksi.replaceChildren(
                h('button', { class: 'tombol garis', type: 'button', onclick: tahapTujuan }, 'Kembali'),
                h('button', { class: 'tombol', id: 'coba-lagi-lokasi', type: 'button', onclick: tahapLokasi }, 'Coba Lagi'));
        });
    }

    /* Tahap 3: kamera selfie (kamera yang sudah ada) */
    async function tahapKamera() {
        s.judul.textContent = judul + ' · Selfie';
        o.blob = null;
        if (o.url) { URL.revokeObjectURL(o.url); o.url = null; }
        const area = h('div', { class: 'pratinjau' });
        const galat = kotakGalat();
        const aksi = h('div', { class: 'aksi' });
        isiSheet(langkah(2), area, galat, aksi);

        const batal = h('button', { class: 'tombol garis', type: 'button', onclick: () => { matikanKamera(); tahapTujuan(); } }, 'Kembali');
        const tampilGalat = (t) => { galat.textContent = t; galat.classList.remove('hidden'); };

        const jadikanBlob = async (sumber, lebar, tinggi) => {
            const { lebar: w, tinggi: t } = ukuranTerskala(lebar, tinggi, 1024);
            const kanvas = document.createElement('canvas');
            kanvas.width = w; kanvas.height = t;
            const ctx = kanvas.getContext('2d');
            ctx.drawImage(sumber, 0, 0, w, t);
            const jpeg = () => new Promise(resolve => kanvas.toBlob(resolve, 'image/jpeg', 0.82));
            const asli = await jpeg();
            const px = Math.max(14, Math.round(w / 32));
            ctx.fillStyle = '#191923dc';
            ctx.fillRect(0, t - px * 4, w, px * 4);
            ctx.fillStyle = '#fff';
            ctx.font = 'bold ' + px + 'px sans-serif';
            ctx.fillText('M-Grow', px / 2, t - px * 2.7);
            ctx.font = Math.round(px * .75) + 'px sans-serif';
            ctx.fillText(new Date(Date.now() + S.offset).toLocaleString('id-ID', {timeZone:'Asia/Jakarta'}), px / 2, t - px * 1.6);
            ctx.fillText(formatKoordinat(o.posisi.latitude, o.posisi.longitude), px / 2, t - px * .5);
            return { asli, preview: await jpeg() };
        };

        // Posisi diambil SAAT selfie diambil, bukan hanya saat kamera dibuka
        const terimaFoto = (blob) => {
            if (sheet !== s || !area.isConnected) return;
            if (!blob.asli || !blob.preview) return tampilGalat('Gagal memproses foto. Coba lagi.');
            o.blob = blob.asli;
            o.url = URL.createObjectURL(blob.preview);
            tahapHasil();
        };

        const modeCadangan = (alasan) => {
            tampilGalat(alasan);
            const input = h('input', { type: 'file', accept: 'image/*', capture: 'user', class: 'hidden', id: 'foto-cadangan' });
            input.addEventListener('change', async () => {
                const file = input.files?.[0];
                if (!file) return;
                o.janjiPosisi = ambilPosisi({ umurMaks: 15000, batas: 15000 });
                try {
                    const bmp = await createImageBitmap(file);
                    terimaFoto(await jadikanBlob(bmp, bmp.width, bmp.height));
                } catch { tampilGalat('Foto tidak dapat dibaca. Coba ambil ulang.'); }
            });
            area.replaceChildren(h('div', { class: 'muted' }, 'Kamera siap dibuka.'));
            aksi.replaceChildren(batal, h('button', { class: 'tombol', type: 'button', onclick: () => input.click() }, 'Buka Kamera'), input);
        };

        aksi.replaceChildren(batal);
        if (!navigator.mediaDevices?.getUserMedia) return modeCadangan('Kamera langsung tidak tersedia di browser ini. Gunakan tombol di bawah.');
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
            if (sheet !== s || !area.isConnected) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }
            o.stream = stream;
        } catch {
            if (sheet !== s || !area.isConnected) return;
            return modeCadangan('Izin kamera ditolak. Izinkan kamera untuk situs ini, atau gunakan tombol di bawah.');
        }
        if (sheet !== s) return matikanKamera();

        const video = h('video', { playsinline: true, muted: true, autoplay: true });
        video.srcObject = o.stream;
        area.replaceChildren(video);
        try { await video.play(); } catch { /* beberapa browser memulai otomatis */ }

        const ambil = h('button', { class: 'tombol', id: 'ambil-foto', type: 'button' }, 'Ambil Foto');
        ambil.onclick = async () => {
            if (!video.videoWidth) return tampilGalat('Kamera belum siap. Tunggu sebentar lalu coba lagi.');
            o.janjiPosisi = ambilPosisi({ umurMaks: 15000, batas: 15000 }); // lokasi saat selfie
            const blob = await jadikanBlob(video, video.videoWidth, video.videoHeight);
            matikanKamera();
            terimaFoto(blob);
        };
        aksi.replaceChildren(batal, ambil);
    }

    /* Tahap 4: pratinjau + kirim */
    function tahapHasil() {
        s.judul.textContent = judul + ' · Periksa dan kirim';
        o.posisiSelfie = null;
        o.galatPosisiSelfie = null;

        const galat = kotakGalat();
        const info = h('div', { class: 'info-order', id: 'info-order', role: 'status' });
        const kirimBtn = h('button', { class: 'tombol', id: 'kirim-order', type: 'button', disabled: true }, 'Kirim bukti ' + tahap);
        const ulangi = h('button', { class: 'tombol garis', id: 'ulangi-foto', type: 'button', onclick: tahapKamera }, 'Ulangi Foto');
        const cobaLokasi = h('button', { class: 'tombol garis hidden', id: 'coba-lagi-selfie', type: 'button' }, 'Coba Lagi Lokasi');

        const gambarInfo = () => {
            const p = o.posisiSelfie;
            info.replaceChildren(
                h('div', {}, h('span', { class: 'muted' }, 'Tujuan: '), h('strong', {}, o.tujuan)),
                h('div', {}, h('span', { class: 'muted' }, 'Lokasi HP saat selfie: '),
                    p ? h('strong', {}, `${formatKoordinat(p.latitude, p.longitude)} (±${Math.round(p.akurasi)} m)`)
                        : h('span', { class: o.galatPosisiSelfie ? 'merah' : 'muted' }, o.galatPosisiSelfie || 'Membaca lokasi...')),
                h('div', { class: 'muted kecil' }, 'Watermark foto memuat lokasi, waktu server, dan logo.'));
        };

        const bacaLokasi = () => {
            o.galatPosisiSelfie = null;
            cobaLokasi.classList.add('hidden');
            kirimBtn.disabled = true;
            gambarInfo();
            const nomor = ++o.percobaan;
            const janji = o.janjiPosisi || ambilPosisi({ umurMaks: 15000, batas: 15000 });
            o.janjiPosisi = null;
            janji.then((pos) => {
                if (nomor !== o.percobaan || !sheet) return;
                o.posisiSelfie = pos;
                kirimBtn.disabled = S.mengirim;
                gambarInfo();
            }).catch((err) => {
                if (nomor !== o.percobaan || !sheet) return;
                o.galatPosisiSelfie = err?.pesan || 'Lokasi saat selfie tidak terbaca.';
                cobaLokasi.classList.remove('hidden');
                gambarInfo();
            });
        };
        cobaLokasi.onclick = () => { o.janjiPosisi = null; bacaLokasi(); };

        kirimBtn.onclick = () => kirim({
            tombol: kirimBtn,
            galat,
            jalankan: () => api.order(bangunFormOrder({
                tahap, kunci: o.kunci, orderId: o.orderId, tujuan: o.tujuan, foto: o.blob,
                latitude: o.posisiSelfie.latitude, longitude: o.posisiSelfie.longitude, akurasi: o.posisiSelfie.akurasi,
            })),
        });

        isiSheet(langkah(3), h('div', { class: 'pratinjau' }, h('img', { src: o.url, alt: 'Pratinjau selfie' })), info, galat,
            h('div', { class: 'aksi' }, ulangi, cobaLokasi, kirimBtn));
        bacaLokasi();
    }

    tahapTujuan();
}

/* ------------------------------------------------------------------- izin */
function alurIzin() {
    const wajibSkd = S.ringkasan?.wajib_skd !== false;
    const s = bukaSheet('Izin');
    const kunci = buatKunci();

    function tahapPilih() {
        s.judul.textContent = 'Izin';
        isiSheet(
            h('div', { class: 'pilihan-daftar' },
                pilihan('izin-libur', 'izin', 'Libur', 'Pilih tanggal di luar libur terjadwal.', () => tahapDetail('libur')),
                pilihan('izin-sakit', 'sakit', 'Sakit', wajibSkd ? 'Wajib unggah Surat Keterangan Dokter (SKD).' : 'Surat dokter opsional.', () => tahapDetail('sakit')),
                pilihan('izin-lain', 'lainnya', 'Lain-lain', 'Keperluan mendadak, mis. musibah. Wajib mengisi alasan.', () => tahapDetail('lainnya'))),
            h('div', { class: 'aksi' }, h('button', { class: 'tombol garis', type: 'button', onclick: () => tutupSheet() }, 'Kembali')),
        );
    }

    function tahapDetail(kategori) {
        const galat = kotakGalat();
        const kirimBtn = h('button', { class: 'tombol', id: 'kirim-izin', type: 'button', disabled: true }, 'Kirim');
        const kembali = h('button', { class: 'tombol garis', type: 'button', onclick: tahapPilih }, 'Kembali');
        let isi;
        let ambilNilai;

        if (kategori === 'sakit') {
            s.judul.textContent = 'Izin: Sakit';
            const input = h('input', { type: 'file', id: 'skd', accept: 'image/jpeg,image/png,application/pdf', class: 'hidden' });
            const nama = h('span', { id: 'nama-skd' }, 'Pilih foto/PDF SKD');
            const alasan = h('textarea', {id:'keterangan-sakit', placeholder:'Isi deskripsi anda', required:true, maxlength:1000});
            const validasi = () => {
                const file = input.files?.[0];
                kirimBtn.disabled = !alasan.value.trim() || (file ? !!validasiLampiran(file) : wajibSkd);
            };
            alasan.oninput = validasi;
            const pilih = h('button', { class: 'tombol garis', id: 'pilih-skd', type: 'button', onclick: () => input.click() }, nama);
            const hapus = h('button', {type:'button', hidden:true, class:'hapus-skd', 'aria-label':'Hapus pilihan SKD', onclick:() => {
                input.value = ''; hapus.hidden = true; nama.textContent = 'Pilih foto/PDF SKD'; galat.classList.add('hidden'); validasi();
            }}, '×');
            input.addEventListener('change', () => {
                const berkas = input.files?.[0];
                hapus.hidden = !berkas;
                const salah = validasiLampiran(berkas);
                galat.classList.add('hidden');
                if (salah) {
                    nama.textContent = berkas?.name || 'Pilih foto/PDF SKD';
                    galat.textContent = salah;
                    galat.classList.remove('hidden');
                    kirimBtn.disabled = true;
                    return;
                }
                nama.textContent = berkas.name;
                validasi();
            });
            isi = [h('p', { class: 'muted' }, (wajibSkd ? 'SKD wajib.' : 'SKD opsional.') + ' Format JPG, PNG, atau PDF, maksimal 5 MB.'), h('div', {class:'pilihan-skd'}, pilih, hapus), input, h('label', {for:alasan.id}, 'Keterangan sakit (wajib)'), alasan];
            ambilNilai = () => ({ kategori, kunci, alasan:alasan.value.trim(), lampiran: input.files?.[0] });
        } else {
            s.judul.textContent = kategori === 'libur' ? 'Libur' : 'Izin: Lain-lain';
            const tanggal = h('input', { type: 'date', id: 'tanggal-libur', min: S.ringkasan.tanggal, value: S.ringkasan.tanggal });
            const alasan = h('textarea', { id: 'alasan', rows: '4', maxlength: '1000', placeholder: 'Isi deskripsi anda' });
            const hitung = h('small', { class: 'hitung', id: 'jumlah-alasan' }, '0 / 1000 karakter');
            alasan.setAttribute('aria-describedby', 'jumlah-alasan catatan-izin');
            alasan.addEventListener('input', () => {
                hitung.textContent = `${alasan.value.length} / 1000 karakter`;
                kirimBtn.disabled = alasan.value.trim().length < 5;
            });
            isi = [
                ...(kategori === 'libur' ? [h('label', { for: 'tanggal-libur' }, 'Tanggal libur'), tanggal] : []),
                h('label', { for: 'alasan' }, 'Keterangan (wajib)'), alasan, hitung,
                h('div', { class: 'info', id: 'catatan-izin' }, kategori === 'libur' ? 'Libur langsung tercatat.' : S.ringkasan?.wajib_pengganti === false ? 'Admin akan meninjau pengajuan Anda.' : CATATAN_IZIN_LAIN),
            ];
            ambilNilai = () => ({ kategori, kunci, alasan: alasan.value.trim(), tanggal: kategori === 'libur' ? tanggal.value : null });
        }

        kirimBtn.onclick = () => kirim({ tombol: kirimBtn, galat, jalankan: () => api.izin(bangunFormIzin(ambilNilai())) });
        isiSheet(isi, galat, h('div', { class: 'aksi' }, kembali, kirimBtn));
    }

    tahapPilih();
}

/* --------------------------------------------------------------- render */
function render() {
    const peta = { login: layarLogin, ganti: layarGanti, 'ganti-akun': layarGanti, utama: layarUtama };
    $app.replaceChildren((peta[S.layar] || layarLogin)());
}

setInterval(() => {
    const el = document.getElementById('jam');
    if (el) el.textContent = formatJamLengkap(new Date(Date.now() + S.offset), S.ringkasan?.zona_waktu);
}, 1000);

window.addEventListener('online', () => { S.online = true; if (S.layar === 'utama') render(); });
window.addEventListener('offline', () => { S.online = false; if (S.layar === 'utama') render(); });
window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); S.pasang = e; if (S.layar === 'utama' && S.tab === 'akun') render(); });

// Perbarui status saat panel driver terbuka tanpa mengganggu dialog atau filter.
let menyegarkan = false;
async function segarkanAktivitas() {
    if (document.visibilityState !== 'visible' || S.layar !== 'utama' || !S.online || sheet ||
        S.mengirim || menyegarkan || S.tab === 'akun' || document.activeElement?.matches('input, select')) return;
    const tab = S.tab;
    const token = simpan.ambil(KUNCI_TOKEN);
    const permintaan = [riwayatRequest, izinRequest];
    menyegarkan = true;
    try {
        if (tab === 'libur') { await muatLibur(S.bulanLibur, true); return; }
        const data = tab === 'riwayat' ? await api.riwayat(S.bulan) :
            tab === 'izin' ? await api.daftarIzin(S.filterIzin) : await api.ringkasan();
        if (tab !== S.tab || token !== simpan.ambil(KUNCI_TOKEN) || sheet ||
            permintaan[0] !== riwayatRequest || permintaan[1] !== izinRequest) return;
        if (tab === 'riwayat') S.riwayat = data;
        else if (tab === 'izin') S.izinPage = data;
        else {
            S.ringkasan = data;
            S.offset = hitungOffset(data.waktu_server, Date.now());
        }
        render();
    } catch { /* Ulangi pada penyegaran berikutnya. */ }
    finally { menyegarkan = false; }
}
document.addEventListener('visibilitychange', segarkanAktivitas);
setInterval(segarkanAktivitas, 30000);

/* ---------------------------------------------------------------- mulai */
async function mulai() {
    if (!simpan.ambil(KUNCI_TOKEN)) return render();
    try {
        const me = await api.me();
        S.profil = me.karyawan;
        if (me.must_change_password) {
            S.layar = 'ganti';
            return render();
        }
        await masukKeUtama();
    } catch (e) {
        if (e.status === 0) {
            // Offline saat membuka: tampilkan kerangka dengan pesan, jangan menghapus sesi
            S.layar = 'utama';
            S.online = false;
            render();
            return toast(e.message, 'err');
        }
        render(); // 401 sudah ditangani saatTidakSah; lainnya tampilkan login
    }
}

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/absen/sw.js', { scope: '/absen' }).catch(() => { /* PWA tetap jalan tanpa SW */ });
}

mulai();
