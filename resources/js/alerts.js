import Swal from 'sweetalert2';

const dialog = Swal.mixin({
    confirmButtonColor: '#262631',
    cancelButtonText: 'Batal',
    confirmButtonText: 'Tutup',
    focusCancel: true,
    reverseButtons: true,
});

function peringatan(judul, pesan, field) {
    return dialog.fire({
        titleText: judul, text: pesan, icon: 'warning',
        target: field?.closest('dialog[open]') ?? document.body,
    });
}

document.addEventListener('peringatan-form', (event) => {
    peringatan('Periksa berkas', event.detail, event.target);
});

const kolomInvalid = new Set();
document.addEventListener('invalid', (event) => {
    const field = event.target;
    if (!field.form) return;
    event.preventDefault();
    field.setAttribute('aria-invalid', 'true');
    const pertama = kolomInvalid.size === 0;
    kolomInvalid.add(field);
    if (!pertama) return;
    setTimeout(async () => {
        const jumlah = kolomInvalid.size;
        kolomInvalid.clear();
        const label = field.labels?.[0]?.innerText.trim() || field.name || 'Kolom';
        const judul = jumlah > 1 ? `Periksa ${jumlah} isian formulir` : 'Periksa isian formulir';
        await peringatan(judul, label + ' — ' + field.validationMessage, field);
        field.focus();
    });
}, true);

document.addEventListener('input', ({ target }) => {
    if (target.validity?.valid) target.removeAttribute('aria-invalid');
});

const disetujui = new WeakSet();
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (event.defaultPrevented) return;
    const tombol = event.submitter;
    const pesan = tombol?.dataset.konfirmasi || form.dataset.konfirmasi;
    if (!pesan || disetujui.delete(form)) return;
    event.preventDefault();
    const hasil = await dialog.fire({
        titleText: pesan, icon: 'question', showCancelButton: true,
        confirmButtonText: 'Ya, lanjutkan', target: form.closest('dialog[open]') ?? document.body,
    });
    if (hasil.isConfirmed && form.reportValidity()) {
        disetujui.add(form);
        form.requestSubmit(tombol ?? undefined);
    }
});

document.addEventListener('change', async ({ target }) => {
    if (!target.matches('[data-confirm-uncheck]') || target.checked) return;
    target.checked = true;
    const hasil = await dialog.fire({
        titleText: 'Akhiri status kerja karyawan ini?', text: target.dataset.confirmUncheck,
        icon: 'warning', confirmButtonText: 'Ya, akhiri status kerja', showCancelButton: true,
    });
    if (hasil.isConfirmed) target.checked = false;
});
