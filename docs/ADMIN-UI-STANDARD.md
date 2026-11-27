# Standar UI Admin Gavreka

Acuan tunggal untuk tampilan dan perilaku panel `/admin`. Modul baru yang memakai kelas bersama di bawah otomatis mengikuti standar ini; kode modul hanya menambah kolom, filter, dan field. Ukuran kontrol berbagi token dengan website publik melalui `resources/css/shared/controls.css`.

## Peta berkas

| Lapisan | Berkas | Isi |
|---|---|---|
| Default global | `app/Filament/Shared/AdminDefaults.php` | Tabel, filter, pagination, label/ikon action, modal, validasi aplikasi, select/date non-native |
| Halaman | `app/Filament/Shared/{ListRecords,CreateRecord,EditRecord}.php` | State tabel tanpa URL, judul kontekstual, footer form |
| Tabel per modul | `app/Filament/Shared/ResourceTable.php` | Kolom, pencarian, filter, action baris |
| Form per modul | `app/Filament/Shared/ResourceFields.php` | Field, upload standar |
| Badge | `app/Filament/Shared/{Badge,BadgeColumn}.php`, `resources/views/components/ui/badge.blade.php` | Library badge bersama |
| Permission | `app/Filament/Shared/PermissionGrants.php`, `resources/views/filament/permission-picker.blade.php` | Pemilih terkelompok + kunci anti-eskalasi |
| Audit | `app/Services/AuditPresentation.php`, `resources/views/filament/audit-diff.blade.php` | Modal Detail perubahan |
| Beranda | `app/Services/DashboardMetrics.php`, `app/Filament/Widgets/HomeDashboard.php` | Metrik dan widget |
| Override view | `resources/views/vendor/filament/components/pagination`, `resources/views/vendor/filament-tables/components/filters.blade.php` | Pagination dan panel filter |
| CSS | `resources/css/filament/shared/tokens.css` → `components.css` → `gavreka.css` | Token, primitif gs.POS, adapter Gavreka (berseksi 1–15) |

Aturan CSS: `components.css` adalah primitif bersama; `gavreka.css` hanya menambah, tidak menimpa ulang aturan yang sama. Jangan memakai z-index besar atau `!important`. Jika perlu mengalahkan Filament, samakan spesifisitas dan beri komentar alasannya. Perbaiki aturan di sumbernya, bukan dengan menambah aturan baru di bawahnya.

## Card

- Header: ikon opsional (kotak 28px), judul 14.5px/600, deskripsi 12.5px opsional.
- Body: field, tabel, atau konten. Footer hanya ada jika card punya action.
- Form create/edit dan Pengaturan/Profil = **satu card**. Section di dalamnya hanya grup header/body bergaris pemisah, tanpa frame atau bayangan sendiri.
- Footer form menyatu dengan card dan tidak pernah sticky atau melayang. Satu transaksi berarti satu area simpan.
- Card Blade buatan sendiri memakai `.gv-card`, `.gv-card-header`, dan `.gv-card-body`.

## Tombol dan action

| Konteks | Urutan (kiri → kanan) |
|---|---|
| Form tambah | Batal · **Simpan** |
| Form edit | Hapus (outline merah, kiri) … Batal · **Simpan** |
| Modal tambah/edit | Batal · **Simpan** |
| Modal hapus | Batal · **Hapus** (merah) |
| Modal detail | [action tambahan] · Tutup |
| Panel filter | Atur ulang · **Terapkan filter** |

- Tombol pembuka penambahan: ikon plus + "Tambah". Judulnya kontekstual: "Tambah tulisan", "Edit tag".
- "Buat & buat lainnya" dimatikan secara global.
- Footer form Gavreka memakai urutan DOM = urutan visual. Footer modal Filament membalik urutan DOM (`flex-row-reverse`), jadi daftar `modalFooterActions` ditulis mulai dari ujung kanan.
- Action baris berupa ikon dengan tooltip dan label aksesibel: mata (lihat), pensil (edit), tempat sampah (hapus), panah kembali (pulihkan), ⋯ (tambahan, termasuk hapus permanen). Action yang tidak diizinkan atau tidak didukung disembunyikan; baris di Sampah tidak menampilkan Edit.
- Konfirmasi hapus, pulihkan, dan hapus permanen selalu lewat modal.

## Field, fokus, dan validasi

- Kontrol satu baris dan tombol: tinggi luar 40px (44px pada layar kecil/perangkat sentuh), radius 6px. Rincian dan pengecualian: [Design tokens](standards/ui/design-tokens.md).

- Wrapper field (`.fi-input-wrp`) menggambar satu border dan satu halo. Elemen di dalamnya tidak punya outline atau ring sendiri, dan ikon prefix/suffix tidak punya garis pemisah.
- Border berupa inset `box-shadow`, jadi ukuran field tidak berubah saat hover/fokus/invalid/disabled.
- Tombol, tautan, checkbox, dan radio tetap memakai outline fokus keyboard 2px.
- Semua form memakai `novalidate`. Pesan validasi aplikasi tampil di bawah field. Validasi server dan aturan bisnis tetap berlaku.

## Select dan tanggal

- `Select` selalu non-native. Pencarian hanya muncul bila `->searchable()`. Tinggi daftar maksimal `min(16rem, 50vh)` dengan scroll internal.
- `DatePicker`/`DateTimePicker` memakai kalender Filament, ikon kalender, dan bahasa aktif. Zona waktu tampilan diambil dari Pengaturan; penyimpanan tetap UTC.
- Posisi dropdown dan kalender memakai Floating UI bawaan Filament (flip ke atas bila ruang bawah kurang, shift di dalam viewport). Card, form, dan wadah tabel tidak memotong overflow. Di dalam modal maupun wadah scroll lainnya, `resources/js/dropdown-escape.js` mengalihkan konteks Select ke fixed positioning bawaan Filament dan menempatkan panel kalender dalam koordinat viewport sehingga dropdown tidak pernah terpotong oleh tepi modal atau footer.

## Upload

`ResourceFields::image($key, $variant)` adalah satu-satunya pembuat upload gambar.

- Dropzone bergaris putus-putus dengan latar lembut: ikon, "Seret berkas ke sini atau **Pilih berkas**", serta tipe dan batas ukuran dari Pengaturan.
- Hover, drag-over, dan fokus memakai satu sorotan. State unggah, berhasil, gagal, dan disabled tetap di dalam frame yang sama.
- Varian hanya mengubah proporsi: `avatar` (1:1 lingkaran), `logo` (3:1), `favicon` (1:1), `cover` (16:9), `gallery` (grid).
- Validasi tipe dan ukuran serta resize gambar tetap di server/FilePond.

## Tabel

- Header 40px. Baris satu-baris ±41px. Isi panjang membungkus dan baris bertambah tinggi secara wajar.
- Metadata sekunder (kategori, slug, email) ditaruh di kolom redup sendiri, bukan deskripsi dua baris. UUID tidak dijadikan informasi utama (log aktivitas: tooltip).
- Badge memakai `BadgeColumn`. Beberapa nilai tampil sebaris tanpa koma; ubah teks dengan `badgeLabel()`.
- Tabel lebar di-scroll di dalam card; halaman tidak pernah overflow horizontal.

## Pencarian

Satu kolom "Cari…" per tabel dengan debounce 400ms, tanpa tombol Cari. Kolom yang dicari per modul ada di `ResourceTable::search()`:

| Modul | Kolom |
|---|---|
| Tulisan/Proyek | Judul & slug semua versi bahasa |
| Versi bahasa | Judul, slug, ringkasan |
| Halaman | Kode, judul |
| Kategori/Tag | Label Indonesia & Inggris, slug |
| Status | Label Indonesia & Inggris, kode, keterangan |
| Transisi | Permission, label/kode status asal & tujuan |
| Pengguna | Nama, email |
| Role | Nama |
| Media | Nama, teks alternatif |
| Pesan | Nama, email, subjek |
| Log aktivitas | Pelaku, keterangan, ID record |

Pencarian berjalan di atas query resource, jadi scope izin dan kepemilikan tetap berlaku.

## Filter

- Tombol Filter membuka panel collapsible di bawah toolbar dan di atas tabel. Panel tertutup saat halaman dibuka. Field tersusun dalam grid 1/2/3 kolom.
- Filter ditunda (deferred) dan baru berlaku setelah "Terapkan filter". Badge jumlah hanya tampil bila ada filter aktif. Chip filter aktif bisa dihapus satu per satu. Menutup panel tidak menghapus filter.
- State filter, pencarian, urutan, tab, dan halaman tinggal di Livewire. Properti `#[Url]` Filament dideklarasikan ulang tanpa atribut, dan `queryStringHandlesPagination()` mengembalikan `[]`. Tidak ada manipulasi history.
- Filter per modul:

| Modul | Filter |
|---|---|
| Tulisan | Status, bahasa, kategori, penulis (khusus `view_all`), tanggal, sampah |
| Proyek | + status pengerjaan, anggota (khusus `view_all`) |
| Versi bahasa | Status, bahasa, penulis (khusus `view_all`), tanggal, sampah |
| Halaman / isi halaman | (Bahasa), tanggal, sampah |
| Kategori | Jenis, tanggal, sampah |
| Tag / Media | (Pemilik media khusus `view_all`), tanggal, sampah |
| Status | Aktif, tanggal, sampah |
| Transisi | Status asal, status tujuan, tanggal, sampah |
| Pengguna | Aktif, role, bahasa, tanggal, sampah |
| Pesan | Status baca, tanggal diterima, sampah |
| Log aktivitas | Aktivitas, modul, pelaku, bahasa, rentang waktu |

Filter penulis/pemilik/anggota disembunyikan bagi pengguna tanpa `*.view_all`, dan semua filter hanya mempersempit query yang sudah ber-scope.

## Pagination

- Kiri: "1–10 dari 17" dan pilihan baris 5/10/25/50/100 (default 10, tanpa "Semua").
- Kanan: « ‹ 5 [6] 7 › » dengan ellipsis, ikon outline, jarak 6px. Di mobile, nomor jauh dan label "Baris" disembunyikan; target sentuh 40px.
- Perubahan pencarian, filter, atau jumlah baris mengembalikan ke halaman 1. Jika record terakhir di halaman terakhir dihapus, tabel pindah ke halaman terakhir yang masih berisi (`ListRecords::paginateTableQuery`).

## Modal

- Header berisi judul seragam dan tombol tutup; body memuat field atau detail; footer mengikuti tabel tombol di atas.
- Modal sederhana (Tag/Kategori) menampilkan field langsung, tanpa card "Informasi" bersarang.
- Body modal panjang bisa di-scroll dengan header dan footer tetap terlihat. Focus trap dan Escape memakai bawaan Filament.

## Audit (Detail perubahan)

- Metadata ringkas: pelaku, waktu (zona situs), modul + ID pendek, aktivitas, bahasa.
- Kolom Field | Sebelum | Sesudah. Label field berasal dari `admin.fields.*`. Default hanya field yang berubah; checkbox "Tampilkan semua field" menampilkan sisanya.
- Nilai *null* tampil "tidak ada", string kosong tampil "kosong", boolean tampil Ya/Tidak, JSON/array diformat terbaca, dan ID relasi (pengguna, status, kategori) dinamai.
- Baris yang dihapus/ditambah diberi tanda − / + selain warna. Teks panjang dibungkus dengan tinggi maksimal dan scroll. Gambar sebelum/sesudah tampil proporsional.
- Rahasia yang sudah disamarkan saat pencatatan tampil "Disamarkan". Data audit tidak pernah diubah.

## Role & Permission

- Dikelompokkan per modul sesuai urutan menu. Tindakan berurutan: Akses, Lihat, Lihat semua data, Tambah, Edit, Hapus, Pulihkan, Hapus permanen, lalu tindakan workflow.
- Pencarian modul/permission hanya menyaring tampilan; pilihan yang tersembunyi tetap utuh.
- "Pilih semua" global mencakup semua permission yang boleh diedit. "Pilih semua" per modul hanya untuk modul itu. Keduanya bisa berstatus indeterminate dan menampilkan hitungan "x/y".
- Permission yang tidak dimiliki editor terkunci (ikon gembok). `PermissionGrants::sync()` di server menjaga state tersimpannya, sehingga form yang dimanipulasi pun tidak bisa menambah atau mencabutnya. Role Owner tetap tidak dapat diubah; audit relasi tetap tercatat.

## Beranda

Aturan metrik (`DashboardMetrics`):

- **Tulisan/Proyek** menghitung konten induk aktif: satu konten dihitung sekali, berapa pun versi bahasanya.
- **Draft, Dalam Review, Terjadwal, Terbit** menghitung versi bahasa saat ini, karena status dimiliki tiap terjemahan. Versi dari induk yang terhapus tidak dihitung.
- Nilai periode (dibuat, terbit, pesan diterima) dibandingkan dengan periode sebelumnya yang durasinya sama (7/30/90 hari, zona situs). Pembanding nol tampil "Baru" atau "—", tanpa persentase palsu.
- Warna naik/turun mengikuti arti metrik; pesan masuk netral.
- Tidak ada statistik pengunjung atau analytics fiktif. Semua query lewat query resource, dan widget pesan, aktivitas, serta pintasan mengikuti permission.
- Grafik tren memakai dua seri categorical (biru/aqua, tervalidasi CVD untuk light/dark), legenda, label langsung, tooltip hover, dan tampilan tabel.

## Pengaturan

- Tab → section berjudul dengan deskripsi singkat. Label mengikuti bahasa UI; field konten memberi tanda bahasa dalam kurung, misalnya "Tagline (Inggris)".
- Pratinjau tema hanya ada di tab Tampilan, dekat pengaturan warna. Pratinjau membaca warna yang belum disimpan dan tidak berisi tombol operasional.
- Satu footer Simpan. Reset tema dan email uji ada di header halaman.

### Footer dan hover action tabel

- Kontrol footer tabel memakai ukuran small 32px, termasuk select jumlah baris dan tombol pagination.
- Hover/fokus action baris memakai latar warna action dengan opacity 12%: edit primary, lihat info, hapus danger, pulihkan success; menu lainnya netral. Action disabled tidak diberi sorotan.

Pembaruan pagination: nomor halaman dibatasi maksimal tiga di sekitar halaman aktif, tanpa ellipsis/nomor jauh. Contoh « ‹ 3 [4] 5 › »; di awal 1 2 3, di akhir tiga nomor terakhir. Tetap gunakan action Livewire dan aria-current pada halaman aktif.

### Halaman baca saja (Operasional, Matriks Permission, Terjadwal)

- Dibangun dengan `gv-card` + `gv-mini-table` + badge bersama; tanpa action yang mengubah data. Perintah CLI ditampilkan sebagai teks bantuan (`gv-cli`).
- Tabel lebar dibungkus `gv-table-scroll` (position relative + scroll horizontal di dalam kartu, bukan halaman); kolom pertama matriks sticky.
- Urutan modul/aksi permission berasal dari `PermissionCatalog` (dipakai juga oleh pemilih permission di form Role).

### Ukuran kecil dan ikon aksi (23 November 2026)

- Semua tombol dan field admin memakai ukuran kecil: `--control-height` 32px (ikon 16px) dari `tokens.css`; layar sentuh/≤700px 36px dengan teks field 16px agar iOS tidak memperbesar field; teks tombol tetap 14px (`--button-font`) agar footer form muat satu baris. Tombol hapus/edit di pratinjau unggah memakai ikon gelap tetap di atas lingkaran putih, termasuk mode gelap. Website publik tidak terpengaruh.
- Setiap action berukuran `Size::Small` dengan ikon di kiri. Ikon bawaan per nama action ada di `AdminDefaults::ACTION_ICONS` (Simpan ✓, Batal ×, Tambah +, Hapus, Pulihkan, Terapkan filter, Kirim, dst.); ikon eksplisit pada action tetap menang. Tombol konfirmasi modal Hapus/Pulihkan/Hapus permanen memakai ikon aksinya.
- Aksi baris tabel: kotak 28px di tengah sel dengan sel berpadding 6px, sehingga sorotan hover tidak memenuhi sel.
- Pemilih permission: tujuh kolom tetap di layar lebar (`PermissionCatalog::COLUMNS`) sehingga aksi yang sama sejajar vertikal di setiap modul; aksi workflow memulai baris berikutnya. Label dan checkbox rata tengah vertikal.
- Kalender: klik ikon kalender membuka panel tanggal (`resources/js/datepicker.js`), sama seperti klik isi field.

### Upload galeri (multi unggah)

- Bilah unggah ringkas di atas, ubin seragam 16:10 berbingkai, jumlah kolom mengikuti lebar kartu (container query: 2/3/4 kolom), kursor geser untuk mengurutkan, dan penghitung "n / maks gambar" di samping label.
- Berkas gagal/ditolak menampilkan nama, ukuran, dan alasannya di ubin. Semua field gambar artikel/proyek (unggah, pilih dari pustaka, teks alternatif) berada di kartu Gambar.
- Batas ukuran yang ditampilkan dan diperiksa di browser = nilai terkecil dari pengaturan `upload_max_kb` dan batas PHP (`UploadLimits`), sehingga berkas terlalu besar ditolak sebelum diunggah. Health check `upload_limit` memberi WARN bila pengaturan melebihi batas PHP.

### Proyek Klien, Portal Buyer, Gateway, & Review (26 November 2026)

- **Portal Buyer (`/client`) berbagi standar `gs.POS`:** Menggunakan lapisan CSS yang sama (`tokens.css` → `components.css` → `gavreka.css`), mendukung Light/Dark mode serta preferensi bahasa ID/EN per pengguna. Beranda buyer menempatkan kartu *Perlu Tindakan Anda* di atas (persetujuan estimasi/addendum, tagihan jatuh tempo, review proyek selesai) diikuti ringkasan proyek miliknya.
- **Workspace Proyek Klien & Isolasi Visual:** Halaman detail proyek memakai struktur kartu + tab (`Ringkasan`, `Estimasi & Addendum`, `Progres & Checklist`, `Pembayaran`, `Review & Penilaian`). Admin/Owner yang mengakses proyek di luar penugasan pribadinya menampilkan banner *Mode Kolaborasi Aktif*. Komentar buyer dan **Catatan Internal Tim** dipisahkan secara visual dengan bingkai/label kontras dan catatan internal tidak pernah dirender di Portal Buyer.
- **Konfigurasi Payment Gateway:** Form gateway memisahkan kredensial **Sandbox** dan **Production** pada tab tersendiri dengan badge lingkungan kontras tinggi, panel panduan setup langkah demi langkah sesuai driver, serta bilah salin URL Webhook satu klik.
- **Review & Penilaian Buyer:** Komponen rating bintang 1–5 memakai pola `role="radiogroup"` yang dapat dioperasikan penuh lewat keyboard (panah kiri/kanan + fokus ring jelas) beserta 4 sub-kriteria opsional, pemisahan jelas antara *Ulasan Publik* dan *Masukan Privat untuk Tim Gavreka*, kotak persetujuan publikasi eksplisit (`allow_public_display`), serta tampilan terkunci pasca-persetujuan (`K11`). Di `/admin`, `ClientProjectReviewResource` menampilkan ringkasan skor rata-rata keseluruhan dan per dimensi di atas tabel, kolom ringkas tanpa meluap, serta aksi balas/moderasi/buka kunci berizin.
- **Metrik Proyek Klien di Beranda Admin:** Hanya tampil bagi pengguna berizin (`client_projects.view` / `client_payments.view` / `client_reviews.view`), dihitung melalui scope kepemilikan/resource nyata, dan memisahkan total omzet terbayar **Production/Manual** dari transaksi **Sandbox**.
