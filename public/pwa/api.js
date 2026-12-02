// Klien tipis untuk API absensi (Laravel Sanctum, token Bearer).
export class ApiError extends Error {
    constructor(status, data) {
        const pertama = data?.errors ? Object.values(data.errors).flat()[0] : null;
        super(pertama || data?.message || `Terjadi kesalahan (${status}).`);
        this.status = status;
        this.kode = data?.kode ?? null;
        this.errors = data?.errors ?? null;
    }
}

export function buatApi({ fetchFn = (...a) => fetch(...a), ambilToken, saatTidakSah, base = '/api' }) {
    async function minta(method, path, { json, form, file } = {}) {
        const headers = { Accept: 'application/json' };
        const token = ambilToken();
        if (token) headers.Authorization = `Bearer ${token}`;

        let body;
        if (json) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(json);
        } else if (form) {
            body = form; // Content-Type (multipart + boundary) diatur browser sendiri
        }

        let res;
        try {
            res = await fetchFn(base + path, { method, headers, body });
        } catch {
            throw new ApiError(0, { message: 'Tidak dapat terhubung ke server. Periksa koneksi internet.', kode: 'jaringan' });
        }

        if (file && res.ok) return res.blob();
        let data = null;
        try {
            data = await res.json();
        } catch {
            /* balasan bukan JSON */
        }

        if (!res.ok) {
            // Token kedaluwarsa/dicabut. Login yang salah (belum punya token) tidak ikut memicu ini.
            if (res.status === 401 && token) saatTidakSah?.();
            throw new ApiError(res.status, data);
        }
        return data;
    }

    return {
        // Karyawan login dengan NIP + Password
        login: (nip, password, deviceName) => minta('POST', '/login', { json: { nip, password, device_name: deviceName } }),
        logout: () => minta('POST', '/logout'),
        me: () => minta('GET', '/me'),
        gantiPassword: (payload) => minta('PUT', '/password', { json: payload }),
        ringkasan: () => minta('GET', '/aktivitas/ringkasan'),
        order: (form) => minta('POST', '/aktivitas/order', { form }),
        klarifikasi: (id, tahap, form) => minta('POST', `/aktivitas/order/${id}/${tahap}/klarifikasi`, { form }),
        izin: (form) => minta('POST', '/aktivitas/izin', { form }),
        kalenderLibur: bulan => minta('GET', `/aktivitas/libur?bulan=${encodeURIComponent(bulan)}`),
        daftarIzin: (filter) => minta('GET', `/aktivitas/izin?${new URLSearchParams(filter)}`),
        fotoOrder: id => minta('GET', `/aktivitas/order/${id}/foto`, {file:true}),
        fotoProfil: () => minta('GET', '/profil/foto', {file:true}),
        ubahFoto: form => minta('POST', '/profil/foto', {form}),
        hapusFoto: () => minta('DELETE', '/profil/foto'),
        skd: (id) => minta('GET', `/aktivitas/izin/${id}/skd`, { file: true }),
        riwayat: (bulan) => minta('GET', `/aktivitas?bulan=${encodeURIComponent(bulan)}`),
    };
}
