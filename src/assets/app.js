// Area unggah lampiran: seret-lepas berkas dan pratinjau nama/ukuran.
// Peringatan di sini hanya informasi; validasi yang menentukan tetap di server.
const BATAS_LAMPIRAN = 2 * 1024 * 1024;
const TIPE_LAMPIRAN = ['image/png', 'image/jpeg', 'application/pdf'];

function formatUkuran(byte) {
    if (byte < 1024) return `${byte} B`;
    if (byte < 1024 * 1024) return `${(byte / 1024).toFixed(1)} KB`;
    return `${(byte / 1024 / 1024).toFixed(2)} MB`;
}

document.querySelectorAll('[data-dropzone]').forEach((zona) => {
    const input = zona.querySelector('input[type="file"]');
    const kartu = zona.parentElement.querySelector('[data-berkas]');
    const nama = kartu.querySelector('[data-berkas-nama]');
    const ukuran = kartu.querySelector('[data-berkas-ukuran]');
    const peringatan = kartu.querySelector('[data-berkas-peringatan]');

    function tampilkan() {
        const berkas = input.files[0];
        kartu.hidden = !berkas;
        zona.hidden = Boolean(berkas);
        if (!berkas) return;

        nama.textContent = berkas.name;
        ukuran.textContent = formatUkuran(berkas.size);

        let pesan = '';
        if (!TIPE_LAMPIRAN.includes(berkas.type)) {
            pesan = 'Tipe berkas tidak didukung, hanya PNG, JPG, atau PDF.';
        } else if (berkas.size > BATAS_LAMPIRAN) {
            pesan = 'Ukuran berkas melebihi 2 MB.';
        }
        peringatan.textContent = pesan;
        peringatan.hidden = pesan === '';
        kartu.classList.toggle('is-invalid', pesan !== '');
    }

    input.addEventListener('change', tampilkan);

    kartu.querySelector('[data-berkas-hapus]').addEventListener('click', () => {
        input.value = '';
        tampilkan();
        input.focus();
    });

    ['dragenter', 'dragover'].forEach((jenis) => zona.addEventListener(jenis, (event) => {
        event.preventDefault();
        zona.classList.add('is-dragover');
    }));

    ['dragleave', 'drop'].forEach((jenis) => zona.addEventListener(jenis, () => {
        zona.classList.remove('is-dragover');
    }));

    zona.addEventListener('drop', (event) => {
        event.preventDefault();
        if (event.dataTransfer.files.length === 0) return;
        input.files = event.dataTransfer.files;
        tampilkan();
    });
});
