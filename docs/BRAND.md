# Identitas Gavreka

## Konsep

Mark berupa huruf G geometris yang membentuk jalur dari ide menuju karya. Titik hijau menjadi aksen gagasan baru. Identitas dipakai untuk brand mandiri; tidak menyatakan bahwa badan hukum PT sudah didirikan atau merek sudah didaftarkan.

## Palet

| Fungsi | Warna |
|---|---|
| Navy / identitas | `#1B2A55` |
| Biru / tindakan utama | `#2D4282` |
| Lime terang / aksen latar gelap | `#D6EF9C` |
| Hijau / aksen latar terang | `#7E9D43` |
| Mist | `#B8C0D4` |
| Latar | `#F5F7FB` |

Font antarmuka admin: Plus Jakarta Sans melalui Filament. Wordmark SVG memakai Arial/sans-serif agar tidak bergantung pada pemuatan font eksternal. Website publik memakai Montserrat untuk heading dan Inter untuk teks/kontrol, dengan fallback sans-serif. Skala peran dijelaskan pada `docs/standards/ui/public-design-tokens.md`.

## Aset

- `logo.svg`: identitas horizontal berwarna di latar terang.
- `logo-white.svg`: identitas horizontal putih di latar gelap.
- `logo-mono.svg`: versi satu warna.
- `mark.svg`, `mark-white.svg`, `mark-mono.svg`: ikon tanpa wordmark.
- `favicon.svg`: ikon aplikasi pada bidang navy.
- `social-card.svg`: bidang 1200×630 untuk media berbagi; ekspor PNG tersedia dalam paket handover.

Berikan ruang kosong minimal seperempat lebar mark di sekeliling logo. Jangan meregangkan rasio. Gunakan versi putih pada latar gelap; warna status sukses/gagal tidak perlu ikut berubah ketika tema brand diganti.

Tagline Indonesia: **Gagasan dirangkai. Karya diwujudkan.**

Tagline Inggris: **Ideas connected. Work brought to life.**

## Skala navy website publik (22 November 2026)

Website publik menurunkan seluruh aksen dari warna tema publik (bawaan `#2D4282`): 50 `#F0F2F6`, 100 `#E2E5EE`, 200 `#C4CADC`, 300 `#A0AAC7`, 400 `#6C7BA8`, 600 `#2D4282`, 700 `#243568`, 800 `#1C2951` (≈ navy identitas `#1B2A55`), 900 `#141E3B`, 950 `#0D1224`. Tombol primer memakai 800, tautan 600, footer 900. Teks putih di 800 = 14,1:1. Hijau/lime hanya aksen kecil di latar gelap. Rincian: `docs/standards/ui/public-design-tokens.md`.
