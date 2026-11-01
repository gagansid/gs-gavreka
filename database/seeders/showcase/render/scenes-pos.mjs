import { badge, bars, browser, caption, coverCopy, esc, frame, glows, kpis, lineChart, logo, page, phone, shell, tableHtml, tablet } from './kit.mjs';

const theme = { bg: 'linear-gradient(135deg,#131f42 0%,#1b2a55 45%,#2d4282 100%)', accent: '#f5b544', side: '#2d4282' };
const gsLogo = logo('gspos-white.svg');
const gsMark = logo('gspos-mark-white.svg');
const menu = ['Beranda', 'Kasir', 'Pesanan', 'Produk', 'Stok', 'Member', 'Laporan', 'Outlet', 'Pengaturan'];
const rp = (n) => 'Rp' + n.toLocaleString('id-ID');

const productTile = ([name, price, hue]) => `<div class="card" style="padding:0">
<div style="height:84px;background:linear-gradient(135deg,hsl(${hue} 55% 88%),hsl(${hue} 50% 78%));display:grid;place-items:center;font-size:30px;font-weight:800;color:hsl(${hue} 45% 35%)">${esc(name.split(' ').map((w) => w[0]).join('').slice(0, 2))}</div>
<div style="padding:9px 11px"><div style="font-weight:600;font-size:12.5px">${esc(name)}</div><div class="muted" style="font-size:12px;margin-top:2px">${rp(price)}</div></div></div>`;

const products = [['Es Kopi Susu', 22000, 30], ['Americano', 20000, 20], ['Matcha Latte', 28000, 110], ['Croissant', 18000, 40], ['Teh Tarik', 15000, 15], ['Nasi Goreng', 32000, 5], ['Roti Bakar', 16000, 35], ['Lemon Tea', 14000, 55], ['Cappuccino', 25000, 25], ['Mie Ayam', 26000, 10], ['Chocolate', 24000, 18], ['Air Mineral', 6000, 200]];

const cart = (items) => `<div class="card" style="width:330px;flex:none;display:flex;flex-direction:column">
<div class="ch">Pesanan #A-0142 ${badge('Meja 7', 'navy')}</div>
<div style="flex:1;padding:6px 16px">${items.map(([n, q, p]) => `<div style="display:flex;justify-content:space-between;padding:9px 0;border-bottom:1px solid #eff0f3"><span><b style="font-weight:600">${q}×</b> ${esc(n)}</span><span>${rp(q * p)}</span></div>`).join('')}</div>
<div style="padding:12px 16px;border-top:1px solid #e6e7eb;display:grid;gap:6px;font-size:12.5px">
<div style="display:flex;justify-content:space-between" class="muted"><span>Subtotal</span><span>${rp(110000)}</span></div>
<div style="display:flex;justify-content:space-between" class="muted"><span>Diskon member 5%</span><span>−${rp(5500)}</span></div>
<div style="display:flex;justify-content:space-between" class="muted"><span>PB1 10%</span><span>${rp(10450)}</span></div>
<div style="display:flex;justify-content:space-between;font-size:17px;font-weight:800;margin-top:4px"><span>Total</span><span>${rp(114950)}</span></div>
<div class="btn" style="height:42px;font-size:14px;margin-top:6px;background:#f5b544;color:#1b2a55">Bayar</div></div></div>`;

const dashboard = shell({
    brand: 'gs.POS', logoSrc: gsLogo, items: menu, active: 'Beranda', group: 'Kafe Senja · Outlet Dago',
    title: 'Beranda <small>Hari ini</small>', actions: `<span class="btn ghost">7 hari</span><span class="btn">Unduh laporan</span>`,
    content: `${kpis([['Penjualan bersih', 'Rp4.820.000', '▲ 12% vs kemarin'], ['Transaksi', '128', '▲ 9'], ['Rata-rata transaksi', 'Rp37.650', ''], ['Laba kotor', 'Rp1.912.000', '▲ 8%']])}
<div class="grid" style="grid-template-columns:1.6fr 1fr"><div class="card"><div class="ch">Penjualan 7 hari <span class="muted" style="font-weight:500">Tunai · QRIS</span></div><div class="cb">${lineChart({ w: 560, h: 170, series: [[3.1, 3.6, 3.2, 4.1, 3.9, 4.6, 4.8], [1.2, 1.6, 1.4, 1.9, 2.1, 2.4, 2.6]], colors: ['#2d4282', '#f5a623'], labels: ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] })}</div></div>
<div class="card"><div class="ch">Produk terlaris</div>${tableHtml(['Produk', 'Terjual'], [['Es Kopi Susu', '86'], ['Matcha Latte', '41'], ['Croissant', '37'], ['Nasi Goreng', '29']], [1])}</div></div>`,
});

const cashierPhone = `<div style="padding:52px 16px 16px;display:flex;flex-direction:column;gap:10px;height:100%;font-size:12px">
<div style="display:flex;justify-content:space-between;align-items:center"><b style="font-size:16px">Transaksi</b>${badge('Shift aktif', 'green')}</div>
<div class="search" style="width:100%">Cari produk atau scan barcode…</div>
<div style="display:flex;gap:6px">${['Semua', 'Kopi', 'Non-kopi', 'Makanan'].map((c, i) => `<span class="badge ${i === 1 ? 'b-navy' : 'b-gray'}" style="height:24px">${c}</span>`).join('')}</div>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">${products.slice(0, 6).map(productTile).join('')}</div>
<div style="margin-top:auto;background:#1b2a55;color:#fff;border-radius:14px;padding:12px 14px;display:flex;justify-content:space-between;align-items:center"><span>4 item<br><b style="font-size:16px">${rp(114950)}</b></span><span class="btn" style="background:#f5b544;color:#1b2a55">Bayar</span></div></div>`;

const qr = (seed = 7) => {
    let s = seed, cells = '';
    const rnd = () => ((s = (s * 9301 + 49297) % 233280) / 233280);
    for (let y = 0; y < 25; y++) for (let x = 0; x < 25; x++) {
        const finder = (x < 7 && y < 7) || (x > 17 && y < 7) || (x < 7 && y > 17);
        if (finder) continue;
        if (rnd() > 0.52) cells += `<rect x="${x}" y="${y}" width="1" height="1"/>`;
    }
    const f = (x, y) => `<rect x="${x}" y="${y}" width="7" height="7" fill="none" stroke="#111" stroke-width="1" transform="translate(.5 .5)" /><rect x="${x + 2}" y="${y + 2}" width="3" height="3"/>`;
    return `<svg viewBox="0 0 25 25" width="200" height="200" shape-rendering="crispEdges" fill="#111">${cells}${f(0, 0)}${f(18, 0)}${f(0, 18)}</svg>`;
};

const qrisPhone = `<div style="padding:56px 18px 18px;display:flex;flex-direction:column;align-items:center;gap:12px;height:100%;text-align:center">
<b style="font-size:16px;align-self:flex-start">Pembayaran QRIS</b>
<div class="card" style="padding:18px;margin-top:6px">${qr(11)}</div>
<div class="muted" style="font-size:12px">Pindai dengan aplikasi bank atau e-wallet</div>
<div style="font-size:26px;font-weight:800;letter-spacing:-.5px">${rp(114950)}</div>
${badge('Menunggu pembayaran · 04:52', 'amber')}
<div style="margin-top:auto;width:100%;display:grid;gap:8px"><span class="btn ghost" style="height:40px">Ganti metode</span><span class="btn" style="height:40px">Cek status</span></div></div>`;

const pinPhone = `<div style="padding:70px 22px 22px;display:flex;flex-direction:column;align-items:center;gap:14px;height:100%;background:linear-gradient(180deg,#1b2a55,#2d4282);color:#fff">
<img src="${gsMark}" style="height:42px" alt=""><b style="font-size:17px">Halo, Budi</b><span style="font-size:12px;opacity:.75">Masukkan PIN kasir</span>
<div style="display:flex;gap:12px;margin:10px 0 6px">${[1, 1, 1, 0, 0, 0].map((f) => `<i style="width:14px;height:14px;border-radius:50%;border:2px solid #fff;background:${f ? '#fff' : 'transparent'}"></i>`).join('')}</div>
<div style="display:grid;grid-template-columns:repeat(3,72px);gap:12px;margin-top:8px">${['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', '⌫'].map((k) => `<div style="height:58px;border-radius:16px;${k ? 'background:rgba(255,255,255,.1);' : ''}display:grid;place-items:center;font-size:22px;font-weight:600">${k}</div>`).join('')}</div></div>`;

const shiftPhone = `<div style="padding:56px 18px 18px;display:flex;flex-direction:column;gap:12px;height:100%;font-size:12.5px">
<b style="font-size:16px">Buka shift</b><span class="muted">Outlet Dago · Kasir 1</span>
<div class="field"><label>Kas awal</label><div style="height:44px;font-size:18px;font-weight:700">${rp(300000)}</div></div>
<div class="card"><div class="ch">Ringkasan shift sebelumnya</div>${tableHtml(['', 'Nominal'], [['Tunai', rp(1240000)], ['QRIS', rp(2385000)], ['Selisih kas', rp(0)]], [1])}</div>
<div class="muted" style="font-size:11.5px">Shift tercatat per perangkat; laporan tutup shift dikirim ke owner.</div>
<span class="btn" style="margin-top:auto;height:44px;font-size:14px">Mulai shift</span></div>`;

const tables = `<div class="app" style="flex-direction:column;font-size:13px"><div class="top"><b style="font-size:16px">Meja &amp; antrean</b><span class="badge b-green" style="margin-left:12px">8 terisi</span><span class="badge b-gray">6 kosong</span><span class="avatar">BD</span></div>
<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:14px;padding:20px">${Array.from({ length: 15 }, (_, i) => {
    const st = [0, 1, 1, 2, 0, 1, 3, 1, 0, 2, 1, 0, 1, 0, 3][i];
    const tone = ['#f3f4f6', '#e9f7ef', '#e9f7ef', '#fff5e0', '#eaf1ff'][st];
    const label = ['Kosong', 'Terisi', 'Terisi', 'Minta bill', 'Reservasi'][st];
    return `<div class="card" style="background:${tone};padding:14px;height:112px;display:flex;flex-direction:column;justify-content:space-between"><b style="font-size:20px">M${i + 1}</b><span style="font-size:12px">${label}${st === 1 || st === 2 ? ` · ${2 + (i % 4)} tamu` : ''}</span>${st === 1 || st === 2 ? `<span style="font-weight:700">${rp(48000 + i * 13500)}</span>` : '<span class="muted">—</span>'}</div>`;
}).join('')}</div></div>`;

const offlinePhone = `<div style="padding:52px 16px 16px;display:flex;flex-direction:column;gap:10px;height:100%;font-size:12.5px">
<div style="background:#fff5e0;border:1px solid #ffe2a8;color:#9a5b00;border-radius:10px;padding:10px 12px;font-weight:600">Mode darurat offline · 3 transaksi menunggu sinkron</div>
<b style="font-size:16px;margin-top:4px">Antrean sinkron</b>
${[['A-0143', 'Tunai', 46000, 'Menunggu'], ['A-0144', 'Tunai', 22000, 'Menunggu'], ['A-0145', 'Open bill', 81000, 'Menunggu'], ['A-0141', 'QRIS', 114950, 'Terkirim']].map(([n, m, a, s]) => `<div class="card" style="padding:11px 13px;display:flex;justify-content:space-between;align-items:center"><span><b>${n}</b><br><span class="muted">${m} · ${rp(a)}</span></span>${badge(s, s === 'Terkirim' ? 'green' : 'amber')}</div>`).join('')}
<div class="muted" style="font-size:11.5px">ID transaksi dibuat di perangkat (UUID v7) sehingga pengiriman ulang tidak menggandakan order.</div></div>`;

const receiptPhone = `<div style="padding:56px 20px 20px;height:100%;background:#eef1f6;font-size:12px"><div style="background:#fff;border-radius:6px;padding:18px 16px;font-family:ui-monospace,Menlo,monospace;box-shadow:0 2px 6px rgba(0,0,0,.08)">
<div style="text-align:center;font-weight:700;font-size:14px">KAFE SENJA</div><div style="text-align:center" class="muted">Outlet Dago · #A-0142</div><hr style="border:0;border-top:1px dashed #c9ced8;margin:10px 0">
${[['2 Es Kopi Susu', 44000], ['1 Matcha Latte', 28000], ['1 Croissant', 18000], ['1 Nasi Goreng', 20000]].map(([n, p]) => `<div style="display:flex;justify-content:space-between"><span>${n}</span><span>${(p).toLocaleString('id-ID')}</span></div>`).join('')}
<hr style="border:0;border-top:1px dashed #c9ced8;margin:10px 0"><div style="display:flex;justify-content:space-between;font-weight:700"><span>TOTAL</span><span>114.950</span></div><div style="display:flex;justify-content:space-between"><span>QRIS</span><span>114.950</span></div>
<div style="text-align:center;margin-top:14px" class="muted">Terima kasih · Poin member +11</div></div></div>`;

export const posScenes = [
    {
        file: 'gs-pos-platform-cover',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54455')}${coverCopy({ logoSrc: gsLogo, eyebrow: 'Platform POS multi-tenant', title: 'Kasir, stok, dan laporan dalam satu sistem', text: 'REST API untuk aplikasi kasir, dashboard owner, dan panel super admin untuk kafe serta UMKM.', chips: ['Laravel 12', 'Filament 5', 'REST API v1', 'Multi-tenant'] })}${browser({ x: 760, y: 190, w: 960, h: 600, url: 'app.gspos.id/dashboard', screen: dashboard })}${phone({ x: 680, y: 400, scale: 0.72, screen: cashierPhone })}${frame({ mark: gsMark, brand: 'gs.POS Platform' })}` }),
    },
    {
        file: 'gs-pos-platform-1',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Kasir web', title: 'Transaksi cepat dengan total dari server', text: 'Diskon member, pajak, dan pembulatan dihitung di server agar nominal kasir web dan aplikasi selalu sama.' })}${browser({ x: 96, y: 270, w: 1408, h: 680, url: 'app.gspos.id/dashboard/kasir', screen: shell({ brand: 'gs.POS', logoSrc: gsLogo, items: menu, active: 'Kasir', group: 'Kafe Senja', title: 'Kasir <small>Shift 2 · Budi</small>', actions: `<span class="search" style="width:260px">Cari produk…</span>`, content: `<div style="display:flex;gap:14px;flex:1;min-height:0"><div style="flex:1;display:grid;grid-template-columns:repeat(4,1fr);gap:12px;align-content:start">${products.slice(0, 12).map(productTile).join('')}</div>${cart([['Es Kopi Susu', 2, 22000], ['Matcha Latte', 1, 28000], ['Croissant', 1, 18000], ['Nasi Goreng', 1, 20000]])}</div>` }) })}${frame({ mark: gsMark, brand: 'gs.POS Platform' })}` }),
    },
    {
        file: 'gs-pos-platform-2',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Laporan', title: 'Laba rugi sederhana dan nilai persediaan', text: 'Penjualan, HPP, dan biaya operasional dirangkum per periode; nilai stok dapat dilihat per tanggal.' })}${browser({ x: 96, y: 270, w: 1408, h: 680, url: 'app.gspos.id/dashboard/laporan/laba-rugi', screen: shell({ brand: 'gs.POS', logoSrc: gsLogo, items: menu, active: 'Laporan', group: 'Kafe Senja', title: 'Laba rugi <small>1–31 Oktober</small>', actions: `<span class="btn ghost">Semua outlet</span><span class="btn">Ekspor</span>`, content: `<div class="grid" style="grid-template-columns:1.25fr 1fr"><div class="card">${tableHtml(['Akun', 'Nominal'], [['<b>Penjualan bersih</b>', '<b>Rp142.380.000</b>'], ['Harga pokok penjualan', '(Rp58.410.000)'], ['<b>Laba kotor</b>', '<b>Rp83.970.000</b>'], ['Gaji &amp; insentif', '(Rp31.500.000)'], ['Sewa tempat', '(Rp12.000.000)'], ['Listrik &amp; air', '(Rp3.240.000)'], ['Biaya lain', '(Rp2.115.000)'], ['<b>Laba bersih</b>', '<b style="color:#0f7a3a">Rp35.115.000</b>']], [1])}</div><div style="display:grid;gap:14px;align-content:start"><div class="card"><div class="ch">Penjualan per minggu</div><div class="cb">${bars({ values: [31, 34, 36, 41], color: '#2d4282', labels: ['M1', 'M2', 'M3', 'M4'] })}</div></div>${kpis([['Margin kotor', '59%', ''], ['Nilai stok', 'Rp18,7 jt', '']])}</div></div>` }) })}${frame({ mark: gsMark, brand: 'gs.POS Platform' })}` }),
    },
    {
        file: 'gs-pos-platform-3',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Panel super admin', title: 'Tenant, outlet, dan keamanan terpusat', text: 'Setiap usaha terisolasi sebagai tenant; panel maintenance mewajibkan 2FA dan mencatat aktivitas.' })}${browser({ x: 96, y: 270, w: 1408, h: 680, url: 'admin.gspos.id/admin/tenants', screen: shell({ brand: 'gs.POS', logoSrc: gsLogo, items: ['Ringkasan', 'Tenant', 'Paket', 'Pengguna', 'Log aktivitas', 'Backup', 'Keamanan'], active: 'Tenant', group: 'Maintenance', initials: 'SA', title: 'Tenant <small>24 terdaftar</small>', actions: `<span class="btn">+ Tambah</span>`, content: `<div class="card">${tableHtml(['Nama usaha', 'Paket', 'Outlet', 'Perangkat', 'Status', 'Aktif sampai'], [['<b>Kafe Senja</b>', badge('Pro', 'navy'), '3', '7', badge('Aktif', 'green'), '31 Des 2026'], ['<b>Warung Bu Tini</b>', badge('Basic', 'gray'), '1', '2', badge('Aktif', 'green'), '14 Jan 2027'], ['<b>Roti Pagi</b>', badge('Pro', 'navy'), '2', '4', badge('Aktif', 'green'), '2 Mar 2027'], ['<b>Kopi Teras</b>', badge('Basic', 'gray'), '1', '1', badge('Masa uji', 'blue'), '9 Nov 2026'], ['<b>Bakmi Sentosa</b>', badge('Pro', 'navy'), '4', '9', badge('Jatuh tempo', 'amber'), '3 Nov 2026'], ['<b>Toko Sembako Rizki</b>', badge('Basic', 'gray'), '1', '2', badge('Nonaktif', 'red'), '—']], [2, 3])}</div><div class="grid" style="grid-template-columns:repeat(3,1fr)">${['2FA wajib untuk admin', 'Rotasi APP_KEY terenkripsi', 'Backup terjadwal'].map((t) => `<div class="card cb" style="display:flex;align-items:center;gap:10px"><span class="dot" style="background:#0f7a3a"></span>${t}</div>`).join('')}</div>` }) })}${frame({ mark: gsMark, brand: 'gs.POS Platform' })}` }),
    },
    {
        file: 'gs-pos-kasir-cover',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54455')}${coverCopy({ logoSrc: gsLogo, eyebrow: 'Aplikasi kasir Android & iOS', title: 'Kasir di genggaman, tetap jalan saat offline', text: 'Aplikasi Flutter untuk shift, transaksi, QRIS, member, struk, meja, dan antrean yang tersinkron dengan platform gs.POS.', chips: ['Flutter', 'Riverpod', 'Drift (SQLite)', 'Offline darurat'] })}${phone({ x: 720, y: 210, scale: 0.88, screen: cashierPhone })}${phone({ x: 990, y: 130, screen: qrisPhone, z: 4 })}${phone({ x: 1270, y: 210, scale: 0.88, screen: pinPhone })}${frame({ mark: gsMark, brand: 'gs.POS Kasir' })}` }),
    },
    {
        file: 'gs-pos-kasir-1',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Masuk & shift', title: 'Perangkat terdaftar, kasir masuk dengan PIN', text: 'Alur perangkat → PIN → shift memastikan setiap transaksi tercatat pada kasir dan kas awal yang benar.' })}${phone({ x: 430, y: 250, screen: pinPhone })}${phone({ x: 830, y: 250, screen: shiftPhone })}${frame({ mark: gsMark, brand: 'gs.POS Kasir' })}` }),
    },
    {
        file: 'gs-pos-kasir-2',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Meja & open bill', title: 'Pantau meja, tamu, dan tagihan berjalan', text: 'Open bill memakai nomor revisi sehingga perubahan dari beberapa perangkat tidak saling menimpa.' })}${tablet({ x: 200, y: 260, w: 1200, h: 680, screen: tables })}${frame({ mark: gsMark, brand: 'gs.POS Kasir' })}` }),
    },
    {
        file: 'gs-pos-kasir-3',
        html: page({ ...theme, body: `${glows('#3b56a3', '#f5b54433')}${caption({ eyebrow: 'Offline & struk', title: 'Transaksi darurat offline dan struk rapi', text: 'Transaksi tunai dan open bill disimpan lokal, lalu dikirim ulang otomatis secara idempoten saat koneksi kembali.' })}${phone({ x: 430, y: 250, screen: offlinePhone })}${phone({ x: 830, y: 250, screen: receiptPhone })}${frame({ mark: gsMark, brand: 'gs.POS Kasir' })}` }),
    },
];
