// Menjalankan skenario lembar uji di server dan menyimpan tangkapan layar bukti per ID uji
// ke docs/bukti. Tampilan browser diambil dari BUKTI_URL; output terminal berasal dari
// perintah asli yang dijalankan di server lewat SSH. Database dan bucket di server di-reset
// di awal (akun Portainer tetap), dan stack utama dihentikan sebentar saat D-15.
const { chromium, request } = require('playwright');
const { spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const SSH_HOST = process.env.BUKTI_SSH || 'vps-2010';
const DIR = process.env.BUKTI_DIR || '/opt/siasis';
const BASE = process.env.BUKTI_URL || 'https://siasis.iyetest.my.id';
const PORTAINER = process.env.BUKTI_PORTAINER_URL || 'https://portainer-siasis.iyetest.my.id';
const P_USER = 'admin';
const P_PASS = process.env.PORTAINER_PASSWORD;
const OUT = path.resolve(__dirname, '../../docs/bukti');
const BERKAS = path.join(__dirname, 'berkas');
const PERTANYAAN = 'Apa itu healthcheck?';
const HANYA = process.argv[2] ? new RegExp(process.argv[2]) : null;

let commit = '';
let prompt = '';
let origin = '';
let renderPage;

function ssh(cmd, input) {
    const r = spawnSync('ssh', ['-o', 'BatchMode=yes', SSH_HOST, `cd ${DIR} && ${cmd}`], {
        encoding: 'utf8', maxBuffer: 50e6, input,
    });
    return { out: ((r.stdout || '') + (r.stderr || '')).replace(/\s+$/, ''), code: r.status };
}

// Panel terminal: setiap perintah benar-benar dijalankan, ditampilkan apa adanya
function term(cmds, judul = `Terminal ${SSH_HOST}`) {
    const baris = [];
    for (const c of [].concat(cmds)) {
        const { cmd, shown } = typeof c === 'string' ? { cmd: c, shown: c } : c;
        const r = ssh(`${cmd} 2>&1`);
        baris.push({ prompt: `${prompt}:${DIR}#`, cmd: shown, out: r.out });
    }
    return { type: 'term', judul, baris };
}

function sqlTeks(query) {
    return ssh(`docker compose exec -T db sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -t 2>/dev/null'`, query).out;
}

function sql(query) {
    return {
        type: 'term',
        judul: 'docker compose exec db mysql -u app_user -p siasis',
        baris: [{ prompt: 'mysql>', cmd: query, out: sqlTeks(query) }],
    };
}

const catatan = (teks) => ({ type: 'note', teks });

async function shot(page, label) {
    const b64 = (await page.screenshot({ fullPage: true })).toString('base64');
    return { type: 'img', label: `${label} — ${decodeURI(page.url())}`, b64 };
}

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

function htmlPanel(p) {
    if (p.type === 'img') {
        return `<figure><figcaption>${esc(p.label)}</figcaption><img src="data:image/png;base64,${p.b64}"></figure>`;
    }
    if (p.type === 'note') {
        return `<div class="note">${esc(p.teks)}</div>`;
    }
    if (p.type === 'cols') {
        return `<div class="cols">${p.isi.map((x) => `<div>${htmlPanel(x)}</div>`).join('')}</div>`;
    }
    const isi = p.baris.map((b) => `<span class="pr">${esc(b.prompt)}</span> <span class="cmd">${esc(b.cmd)}</span>\n${esc(b.out)}`).join('\n');
    return `<div class="term"><div class="tbar">${esc(p.judul)}</div><pre>${isi}</pre></div>`;
}

async function simpan(id, judul, panel) {
    if (HANYA && !HANYA.test(id)) return;
    const waktu = new Date().toLocaleString('sv-SE').replace('T', ' ');
    const zona = -new Date().getTimezoneOffset() / 60;
    const html = `<!doctype html><html><head><meta charset="utf-8"><style>
        body{margin:0;padding:24px;font:15px/1.45 system-ui,Segoe UI,sans-serif;background:#f3f4f6;color:#111827;width:1232px}
        header{background:#1e3a8a;color:#fff;padding:14px 18px;border-radius:8px;margin-bottom:16px}
        header h1{margin:0;font-size:22px} header p{margin:4px 0 0;font-size:13px;opacity:.9}
        figure{margin:0 0 16px;background:#fff;border:1px solid #d1d5db;border-radius:8px;overflow:hidden}
        figcaption{padding:8px 12px;background:#e5e7eb;font-size:13px;font-family:Consolas,monospace;word-break:break-all}
        figure img{display:block;max-width:100%;margin:0 auto}
        .term{margin:0 0 16px;border-radius:8px;overflow:hidden;background:#0d1117;border:1px solid #30363d}
        .tbar{background:#21262d;color:#c9d1d9;padding:6px 12px;font:12px Consolas,monospace}
        pre{margin:0;padding:12px;color:#e6edf3;font:13px/1.4 Consolas,monospace;white-space:pre-wrap;word-break:break-all}
        .pr{color:#3fb950;font-weight:bold} .cmd{color:#f0f6fc;font-weight:bold}
        .note{margin:0 0 16px;padding:10px 14px;background:#fef9c3;border:1px solid #facc15;border-radius:8px;font-size:14px}
        .cols{display:grid;grid-template-columns:1fr 1fr;gap:12px} .cols h3{margin:0 0 6px}
    </style></head><body><header><h1>${esc(id)} — ${esc(judul)}</h1>
    <p>Host: ${esc(prompt.split('@')[1])} (${esc(BASE)}) · Waktu: ${waktu} (UTC${zona >= 0 ? '+' : ''}${zona}) · Commit: ${esc(commit)}</p></header>
    ${panel.map(htmlPanel).join('\n')}</body></html>`;
    await renderPage.setContent(html, { waitUntil: 'load' });
    await renderPage.screenshot({ path: `${OUT}/${id}.png`, fullPage: true });
    console.log(`  tersimpan ${id}.png`);
}

async function daftar(page, sesiId, { nama, nim, pertanyaan = PERTANYAAN, berkas, tanpaValidasiBrowser, paksaSesiPenuh }) {
    await page.goto(`${BASE}/`);
    if (paksaSesiPenuh) {
        await page.evaluate((v) => document.querySelector(`#sesi_id option[value="${v}"]`).disabled = false, String(sesiId));
    }
    await page.selectOption('#sesi_id', String(sesiId));
    await page.fill('#nama', nama);
    await page.fill('#nim', nim);
    await page.fill('#pertanyaan', pertanyaan);
    if (berkas) await page.setInputFiles('#lampiran', path.join(BERKAS, berkas));
    if (tanpaValidasiBrowser) {
        await page.evaluate(() => document.querySelector('form[enctype]').noValidate = true);
    }
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Daftar Antrean")')]);
    await page.waitForLoadState('load');
}

async function ubahStatus(page, sesiId, nama, status) {
    await page.goto(`${BASE}/asisten/index.php?sesi=${sesiId}`);
    const baris = page.locator('tr', { hasText: nama });
    await baris.locator('select[name=status]').selectOption(status);
    await Promise.all([page.waitForNavigation(), baris.locator('button:has-text("Simpan")').click()]);
}

function buatBerkas() {
    if (fs.existsSync(path.join(BERKAS, 'foto-4mb.png'))) return;
    // Lewat shell karena php di Windows bisa berupa berkas .bat (misalnya dari Laravel Herd)
    const r = spawnSync(`php "${path.join(__dirname, 'berkas.php')}" "${BERKAS}"`, { encoding: 'utf8', shell: true });
    if (r.status !== 0) throw new Error(`Gagal membuat berkas uji (butuh PHP dengan ekstensi gd): ${r.stderr || r.error}`);
}

const md5 = (buf) => crypto.createHash('md5').update(buf).digest('hex');

async function cekLampiran(page, url) {
    const isi = await (await page.request.get(url)).body();
    const asli = fs.readFileSync(path.join(BERKAS, 'error.png'));
    return catatan(`MD5 error.png asli: ${md5(asli)} · MD5 unduhan lampiran.php: ${md5(isi)} · ${md5(asli) === md5(isi) ? 'SAMA (isi utuh)' : 'BERBEDA'}`);
}

async function tautanLampiran(page, sesiId, nama) {
    await page.goto(`${BASE}/asisten/index.php?sesi=${sesiId}`);
    return BASE + await page.locator('tr', { hasText: nama }).locator('a[href*="lampiran.php"]').getAttribute('href');
}

(async () => {
    if (!P_PASS) throw new Error('Isi PORTAINER_PASSWORD');
    fs.mkdirSync(OUT, { recursive: true });
    buatBerkas();

    console.log('Reset database dan bucket (akun Portainer tetap)...');
    const reset = ssh('docker compose down 2>&1 && docker volume rm siasis_db_data siasis_minio_data 2>&1 && docker compose up -d --wait 2>&1');
    if (reset.code !== 0) throw new Error(reset.out);
    commit = ssh('git rev-parse --short HEAD').out;
    prompt = ssh('echo "$(whoami)@$(hostname)"').out;
    origin = ssh('git remote get-url origin').out;

    // QUIC dimatikan: lewat HTTP/3 Cloudflare, Chromium menggantung saat Nginx menolak upload (413) di tengah jalan
    const browser = await chromium.launch({ args: ['--disable-quic'] });
    const ctx = await browser.newContext({ viewport: { width: 1180, height: 600 }, ignoreHTTPSErrors: true });
    const page = await ctx.newPage();
    let adaDialog = false;
    page.on('dialog', async (d) => { adaDialog = true; await d.dismiss(); });
    renderPage = await (await browser.newContext({ viewport: { width: 1280, height: 600 } })).newPage();

    // ===== Instrumen 1: Lembar Uji Fungsi =====
    console.log('Uji fungsi');
    await page.goto(`${BASE}/`);
    await simpan('TF-01', 'Halaman daftar sesi memuat tepat dua sesi contoh', [
        await shot(page, 'Halaman daftar sesi'),
        sql('SELECT id, mata_kuliah, topik, tanggal, jam_mulai, kuota FROM sesi;'),
    ]);

    await page.goto(`${BASE}/asisten/`);
    await page.fill('#mata_kuliah', 'Cloud Computing');
    await page.fill('#topik', 'Uji SiAsis');
    await page.fill('#tanggal', '2026-11-27');
    await page.fill('#jam_mulai', '09:00');
    await page.fill('#kuota', '2');
    const formSesi = await shot(page, 'Form tambah sesi diisi di halaman asisten');
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Simpan Sesi")')]);
    await simpan('TF-02', 'Asisten menambah sesi "Uji SiAsis" (kuota 2)', [
        formSesi,
        await shot(page, 'Setelah Simpan Sesi: dialihkan ke daftar sesi, sesi baru tampil dengan sisa kuota 2'),
        sql('SELECT * FROM sesi;'),
    ]);
    const SESI_UJI = sqlTeks("SELECT id FROM sesi WHERE topik = 'Uji SiAsis';").match(/\|\s*(\d+)\s*\|/)[1];

    await daftar(page, SESI_UJI, { nama: 'Mahasiswa Uji 1', nim: '230000000011' });
    await simpan('TF-03', 'Mahasiswa Uji 1 mendaftar ke sesi Uji SiAsis', [
        await shot(page, 'Setelah Daftar Antrean: dialihkan ke halaman antrean'),
        sql(`SELECT id, sesi_id, nama, nim, pertanyaan, status FROM permintaan WHERE sesi_id = ${SESI_UJI};`),
    ]);

    await daftar(page, SESI_UJI, { nama: '', nim: '230000000012', tanpaValidasiBrowser: true });
    await simpan('TF-04', 'Pendaftaran dengan nama kosong ditolak', [
        catatan('Validasi bawaan browser (atribut required) dimatikan agar isian sampai ke server dan validasi PHP yang diuji.'),
        await shot(page, 'Setelah Daftar Antrean dengan nama kosong, NIM 230000000012'),
        sql(`SELECT COUNT(*) AS jumlah_antrean FROM permintaan WHERE sesi_id = ${SESI_UJI};`),
    ]);

    await daftar(page, SESI_UJI, { nama: 'Mahasiswa Uji 2', nim: '23ABC', tanpaValidasiBrowser: true });
    await simpan('TF-05', 'Pendaftaran dengan NIM "23ABC" ditolak', [
        catatan('Validasi bawaan browser (atribut pattern) dimatikan agar isian sampai ke server dan validasi PHP yang diuji.'),
        await shot(page, 'Setelah Daftar Antrean: Mahasiswa Uji 2, NIM 23ABC'),
        sql(`SELECT COUNT(*) AS jumlah_antrean FROM permintaan WHERE sesi_id = ${SESI_UJI};`),
    ]);

    await daftar(page, SESI_UJI, { nama: 'Mahasiswa Uji 2', nim: '230000000012' });
    const kedua = await shot(page, 'Mahasiswa Uji 2 (230000000012) berhasil mendaftar, kuota terisi 2/2');
    await page.goto(`${BASE}/`);
    const penuh = await shot(page, 'Daftar sesi: sisa kuota Uji SiAsis 0, pilihan sesi di form dinonaktifkan');
    await daftar(page, SESI_UJI, { nama: 'Mahasiswa Uji 3', nim: '230000000013', paksaSesiPenuh: true });
    await simpan('TF-06', 'Kuota sesi Uji SiAsis penuh, Mahasiswa Uji 3 ditolak', [
        kedua, penuh,
        catatan('Pilihan sesi penuh diaktifkan lewat DevTools agar permintaan Mahasiswa Uji 3 sampai ke server dan pemeriksaan kuota di PHP yang diuji.'),
        await shot(page, 'Setelah Daftar Antrean: Mahasiswa Uji 3, NIM 230000000013'),
        sql(`SELECT COUNT(*) AS jumlah_antrean FROM permintaan WHERE sesi_id = ${SESI_UJI};`),
    ]);

    await ubahStatus(page, SESI_UJI, 'Mahasiswa Uji 1', 'dibahas');
    const dibahas = await shot(page, 'Halaman asisten setelah status Mahasiswa Uji 1 diubah menjadi dibahas');
    const sqlDibahas = sql("SELECT id, nama, status FROM permintaan WHERE nama = 'Mahasiswa Uji 1';");
    await ubahStatus(page, SESI_UJI, 'Mahasiswa Uji 1', 'selesai');
    const selesai = await shot(page, 'Halaman asisten setelah status diubah menjadi selesai');
    await page.goto(`${BASE}/antrean.php?sesi=${SESI_UJI}`);
    await simpan('TF-07', 'Asisten mengubah status Mahasiswa Uji 1: dibahas lalu selesai', [
        dibahas, sqlDibahas, selesai,
        await shot(page, 'Halaman antrean publik'),
        sql("SELECT id, nama, status FROM permintaan WHERE nama = 'Mahasiswa Uji 1';"),
    ]);

    await daftar(page, 1, { nama: 'Mahasiswa Uji 4', nim: '230000000014', pertanyaan: '<script>alert(1)</script>' });
    await page.goto(`${BASE}/asisten/index.php?sesi=1`);
    await page.waitForTimeout(1000);
    await simpan('TF-08', 'Pertanyaan berisi tag script tampil apa adanya', [
        await shot(page, 'Halaman asisten sesi contoh (Docker Compose dan volume)'),
        catatan(adaDialog ? 'PERINGATAN: dialog alert muncul, script dieksekusi.' : 'Tidak ada dialog alert yang muncul saat halaman dibuka: teks di-escape, script tidak dieksekusi.'),
        sql("SELECT id, nama, pertanyaan FROM permintaan WHERE nim = '230000000014';"),
    ]);

    await daftar(page, 1, { nama: 'Mahasiswa Uji 5', nim: '230000000015', pertanyaan: 'Kenapa container saya exit?', berkas: 'error.png' });
    const antreanTf09 = await shot(page, 'Setelah Daftar Antrean dengan lampiran error.png (300 KB)');
    await page.goto(`${BASE}/asisten/index.php?sesi=1`);
    await simpan('TF-09', 'Mahasiswa Uji 5 mendaftar dengan lampiran error.png 300 KB', [
        antreanTf09,
        await shot(page, 'Halaman asisten: tautan lampiran error.png tampil'),
        sql("SELECT id, nama, lampiran_key, lampiran_nama FROM permintaan WHERE nim = '230000000015';"),
        term('docker run --rm -v siasis_minio_data:/data alpine ls -R /data/siasis'),
    ]);

    const isianUji6 = { nama: 'Mahasiswa Uji 6', nim: '230000000016', pertanyaan: 'Kenapa program saya error?' };
    await daftar(page, 1, { ...isianUji6, berkas: 'tugas.exe' });
    const exe = await shot(page, 'Daftar Antrean dengan lampiran tugas.exe');
    await daftar(page, 1, { ...isianUji6, berkas: 'foto-2,5mb.png' });
    await simpan('TF-10', 'Lampiran tugas.exe dan foto 2,5 MB ditolak aplikasi', [
        exe,
        await shot(page, 'Daftar Antrean dengan lampiran foto-2,5mb.png (2,5 MB)'),
        sql('SELECT COUNT(*) AS jumlah_antrean FROM permintaan WHERE sesi_id = 1;'),
        term({ cmd: "docker run --rm -v siasis_minio_data:/data alpine sh -c 'ls /data/siasis/permintaan/*'", shown: "docker run --rm -v siasis_minio_data:/data alpine sh -c 'ls /data/siasis/permintaan/*'" }),
        catatan('Jumlah antrean sesi contoh tetap 4 (Contoh A, Contoh B, Uji 4, Uji 5) dan bucket tetap berisi satu objek (lampiran TF-09).'),
    ]);

    const urlLampiran = await tautanLampiran(page, 1, 'Mahasiswa Uji 5');
    const asistenTf11 = await shot(page, 'Halaman asisten: Mahasiswa Contoh A dan Mahasiswa Uji 4 tanpa lampiran (tampil "-"), Mahasiswa Uji 5 punya tautan');
    const [tab] = await Promise.all([ctx.waitForEvent('page'), page.locator('tr', { hasText: 'Mahasiswa Uji 5' }).locator('a[href*="lampiran.php"]').click()]);
    await tab.waitForLoadState('load');
    await simpan('TF-11', 'Asisten membuka lampiran TF-09', [
        asistenTf11,
        await shot(tab, 'Lampiran error.png dibuka di tab baru lewat lampiran.php'),
        await cekLampiran(page, urlLampiran),
        term(`curl -sI 'http://localhost:8080${new URL(urlLampiran).pathname}${new URL(urlLampiran).search}'`),
    ]);
    await tab.close();

    await daftar(page, 1, { ...isianUji6, berkas: 'foto-4mb.png' });
    await simpan('TF-12', 'Foto 4 MB ditolak Nginx dengan 413', [
        await shot(page, 'Daftar Antrean dengan lampiran foto-4mb.png (4 MB)'),
        term('docker compose logs --tail 4 nginx'),
        sql('SELECT COUNT(*) AS jumlah_antrean FROM permintaan WHERE sesi_id = 1;'),
    ]);

    const isianUji7 = { nama: 'Mahasiswa Uji 7', nim: '230000000017', pertanyaan: 'Kenapa container saya exit?', berkas: 'error.png' };
    const stop = term('docker compose stop minio');
    await daftar(page, 1, isianUji7);
    const gagal = await shot(page, 'Daftar Antrean dengan lampiran error.png saat minio mati');
    const sqlGagal = sql("SELECT COUNT(*) AS jumlah_uji7 FROM permintaan WHERE nim = '230000000017';");
    const start = term('docker compose start minio');
    for (let i = 0; i < 15; i++) {
        await page.waitForTimeout(1000);
        await daftar(page, 1, isianUji7);
        if (page.url().includes('antrean.php')) break;
    }
    await simpan('TF-13', 'Pendaftaran dengan lampiran saat minio mati, lalu setelah minio menyala', [
        stop, gagal, sqlGagal, start,
        await shot(page, 'Daftar ulang setelah minio dinyalakan'),
        sql("SELECT id, nama, lampiran_key FROM permintaan WHERE nim = '230000000017';"),
    ]);

    // ===== Instrumen 2: Lembar Uji Persistensi =====
    console.log('Uji persistensi');
    const QUERY_TP = 'SELECT id, nama, status, lampiran_key FROM permintaan ORDER BY id;';
    const tp01 = sql(QUERY_TP);
    await simpan('TP-01', 'Data awal sebelum container dibuat ulang', [tp01]);

    await simpan('TP-02', 'docker compose down (tanpa -v), volume tetap ada', [
        term(['docker compose down', 'docker compose ps --all', 'docker volume ls']),
    ]);

    const tp03Term = term(['docker compose up -d --force-recreate --wait', 'docker compose ps']);
    const portainer = await ctx.newPage();
    await portainer.goto(`${PORTAINER}/`);
    await portainer.fill('#username', P_USER);
    await portainer.fill('#password', P_PASS);
    await portainer.click('button[type=submit]');
    await portainer.waitForURL(/#!\/(home|wizard|\d+)/, { timeout: 30000 });
    await portainer.waitForTimeout(3000);
    await simpan('TP-03', 'docker compose up -d --force-recreate, kelima service Up dan akun Portainer masih ada', [
        tp03Term,
        await shot(portainer, 'Login Portainer dengan akun admin yang sama berhasil'),
    ]);

    const tp04 = sql(QUERY_TP);
    const identik = tp01.baris[0].out === tp04.baris[0].out;
    await page.goto(`${BASE}/antrean.php?sesi=${SESI_UJI}`);
    const antreanTp04 = await shot(page, 'Halaman antrean sesi Uji SiAsis setelah recreate');
    await page.goto(urlLampiran);
    await simpan('TP-04', 'Data sama persis setelah recreate (sebelum dan sesudah)', [
        { type: 'cols', isi: [{ type: 'note', teks: 'Sebelum (TP-01)' }, { type: 'note', teks: 'Sesudah (TP-04)' }, tp01, tp04] },
        catatan(identik ? 'Hasil SELECT TP-01 dan TP-04 identik (dibandingkan otomatis per karakter).' : 'Hasil SELECT TP-01 dan TP-04 BERBEDA.'),
        antreanTp04,
        await shot(page, 'Lampiran TF-09 dibuka setelah recreate'),
        await cekLampiran(page, urlLampiran),
    ]);

    const tp05Term = term(['docker compose restart db minio', 'docker compose ps']);
    for (let i = 0; i < 30; i++) {
        const r = await page.goto(`${BASE}/`);
        if (r.status() === 200 && (await page.content()).includes('Docker Compose dan volume')) break;
        await page.waitForTimeout(1000);
    }
    const homeTp05 = await shot(page, 'Daftar sesi setelah restart db minio: kedua sesi contoh dan sesi Uji SiAsis tampil');
    let lampiranTp05;
    for (let i = 0; i < 30; i++) {
        const r = await page.goto(urlLampiran);
        if (r.status() === 200) break;
        await page.waitForTimeout(1000);
    }
    lampiranTp05 = await shot(page, 'Lampiran TF-09 dibuka setelah restart');
    await simpan('TP-05', 'docker compose restart db minio, aplikasi tersambung kembali', [
        tp05Term, homeTp05, lampiranTp05, await cekLampiran(page, urlLampiran),
    ]);

    // ===== Instrumen 3: Daftar Periksa Deployment =====
    console.log('Daftar periksa deployment');
    await simpan('D-01', 'File compose valid', [term('docker compose config -q; echo "exit code: $?"')]);
    await simpan('D-02', 'Port nginx terpublikasi 0.0.0.0:8080->80/tcp', [term('docker compose ps nginx')]);
    await simpan('D-03', 'Port database tidak terbuka ke host', [term('docker compose ps db')]);
    await simpan('D-04', 'Aplikasi memakai nama service', [term("docker compose exec -T php env | grep -E '^(DB_HOST|S3_ENDPOINT)='")]);
    await simpan('D-05', 'Volume terpasang ke direktori data', [
        term(['docker volume ls', 'docker volume inspect siasis_db_data siasis_minio_data siasis_portainer_data',
            "docker inspect siasis-db-1 siasis-minio-1 siasis-portainer-1 --format '{{.Name}}: {{range .Mounts}}{{if .Name}}{{.Name}} -> {{.Destination}}{{end}}{{end}}'"]),
    ]);
    await simpan('D-06', 'Password tidak ada di repositori', [
        term(["git ls-files | grep -i 'env'", "git ls-files --error-unmatch .env; echo \"exit code: $?\"", "cat .gitignore"]),
    ]);
    await page.goto(`${BASE}/index.php`);
    await simpan('D-07', 'Nginx meneruskan PHP ke PHP-FPM', [
        await shot(page, 'Halaman index.php tampil sebagai HTML (bukan unduhan berkas atau 502)'),
        term(['curl -sI http://localhost:8080/index.php', 'docker compose exec -T nginx nginx -t']),
    ]);
    await simpan('D-08', 'Port 9000 milik php tidak terbuka ke host', [term(['docker compose ps php', 'curl -s -m 3 http://localhost:9000/; echo "exit code: $?"'])]);
    await simpan('D-09', 'Image MinIO dapat ditarik', [term('docker compose pull minio')]);
    await simpan('D-10', 'MinIO tidak terbuka ke host', [term(['docker compose ps minio', 'curl -s -m 3 http://localhost:9000/minio/health/live; echo "exit code: $?"'])]);
    await simpan('D-11', 'Objek lampiran tersimpan di volume minio_data', [term('docker run --rm -v siasis_minio_data:/data alpine ls -R /data/siasis')]);
    const anggota = (net) => `docker network inspect ${net} --format '{{range .Containers}}{{.Name}}{{"\\n"}}{{end}}'`;
    await simpan('D-12', 'nginx, php, db, dan minio berada di asistensi_net', [term(anggota('asistensi_net'))]);

    const api = await request.newContext({ ignoreHTTPSErrors: true }); // tanpa cookie sesi browser (CSRF Portainer)
    const auth = await (await api.post(`${PORTAINER}/api/auth`, { data: { Username: P_USER, Password: P_PASS } })).json();
    const env = (await (await api.get(`${PORTAINER}/api/endpoints`, { headers: { Authorization: `Bearer ${auth.jwt}` } })).json()).find((e) => e.Name === 'local');
    await portainer.goto(`${PORTAINER}/#!/home`);
    await portainer.waitForTimeout(3000);
    const homePortainer = await shot(portainer, 'Portainer: environment local');
    await portainer.goto(`${PORTAINER}/#!/${env.Id}/docker/containers`);
    await portainer.waitForSelector('text=siasis-nginx-1', { timeout: 30000 });
    await portainer.waitForTimeout(1500);
    await simpan('D-13', 'Portainer dapat diakses, login admin berhasil, kelima container tampil', [
        homePortainer, await shot(portainer, 'Portainer: daftar container environment local'),
    ]);
    await simpan('D-14', 'Portainer terpisah dari jaringan aplikasi', [term([anggota('admin_net'), anggota('asistensi_net')])]);

    // D-15: stack utama dihentikan sementara (tanpa -v), lalu clone bersih dijalankan dengan nama project
    // terpisah agar volume baru dipakai; setelah itu clone dihapus dan stack utama dinyalakan lagi
    if (!HANYA || HANYA.test('D-15')) {
        ssh('docker compose down 2>&1');
        const KLON = 'cd /root/siasis-bersih && ';
        const d15 = term([
            `rm -rf /root/siasis-bersih && git clone ${origin} /root/siasis-bersih`,
            { cmd: 'git -C /root/siasis-bersih log --oneline -1', shown: 'git -C /root/siasis-bersih log --oneline -1' },
            { cmd: `${KLON}cp .env.example .env && ls -a`, shown: 'cd /root/siasis-bersih && cp .env.example .env && ls -a' },
            { cmd: `${KLON}docker compose -p siasis-bersih up -d --build --wait`, shown: 'docker compose -p siasis-bersih up -d --build --wait' },
            { cmd: `${KLON}docker compose -p siasis-bersih ps`, shown: 'docker compose -p siasis-bersih ps' },
            { cmd: 'curl -s -o /dev/null -w "HTTP %{http_code}\\n" http://localhost:8080/', shown: 'curl -s -o /dev/null -w "HTTP %{http_code}\\n" http://localhost:8080/' },
        ], `Terminal ${SSH_HOST} (clone bersih di /root/siasis-bersih)`);
        await page.goto(`${BASE}/`);
        const homeKlon = await shot(page, 'Aplikasi dari clone bersih: daftar sesi memuat data contoh init.sql');
        ssh(`cd /root/siasis-bersih && docker compose -p siasis-bersih down -v --rmi local 2>&1; rm -rf /root/siasis-bersih; cd ${DIR} && docker compose up -d --wait 2>&1`);
        d15.judul += ' — stack utama dihentikan sementara dengan docker compose down (tanpa -v)';
        await simpan('D-15', 'Stack dapat dijalankan dari clone bersih', [d15, homeKlon]);
    }

    await browser.close();
    console.log('Selesai');
})().catch((e) => { console.error(e); process.exit(1); });
