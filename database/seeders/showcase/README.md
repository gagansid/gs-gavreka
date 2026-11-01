# Showcase proyek

Data contoh proyek berisi sistem di `~/dev/project` (gs.POS Platform, gs.POS Kasir, GS Task Tracker, Gavreka, Gagans Platform, Portofolio Gagan Suganda), lengkap dengan kategori proyek, tag bersama, serta cover dan galeri.

```bash
php artisan db:seed --class=ShowcaseSeeder
```

- Seeder ini tidak termasuk `DatabaseSeeder` dan membutuhkan Owner aktif.
- Bisa dijalankan berulang: data dicocokkan per slug dan diperbarui. Seeder tidak menghapus apa pun, dan record yang ada di Sampah dilewati.
- Status terbit hanya diberikan pada versi bahasa baru; status versi yang sudah ada tidak diubah.
- Konten (`ShowcaseContent.php`) ditulis dari README/dokumentasi tiap repo. Tautan repository hanya untuk repo publik, dan tidak ada tautan demo selama domain produksi belum aktif.

## Gambar

`images/*.webp` (1600×1000) adalah **ilustrasi antarmuka dengan data contoh**, bukan screenshot produksi. Setiap gambar diberi label tersebut. Logo diambil dari kit brand masing-masing proyek (`logos/`).

Untuk membuat ulang gambar (butuh Google Chrome dan `cwebp`):

```bash
node database/seeders/showcase/render/render.mjs            # semua
node database/seeders/showcase/render/render.mjs gs-pos      # berdasarkan awalan nama berkas
```

- `render/kit.mjs`: bingkai, perangkat (browser/ponsel/tablet), dan komponen UI.
- `render/scenes-*.mjs`: adegan per proyek.
