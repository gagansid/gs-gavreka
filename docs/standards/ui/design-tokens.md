# Token ukuran kontrol Gavreka

Sumber kontrol admin: `resources/css/shared/controls.css`, diimpor oleh token admin. Website publik kini memiliki skala independen di [public-design-tokens.md](public-design-tokens.md); angka di bawah berlaku untuk admin.

- Tinggi luar kontrol satu baris: 40px desktop, 44px pada viewport <=700px atau pointer coarse.
- Radius: 6px; font kontrol 13px (16px pada perangkat sentuh untuk menghindari zoom input); font tombol admin `--button-font` 13px (14px pada perangkat sentuh); line-height 20px; ikon 18px.
- Padding horizontal 12px; tombol 14px. Tinggi termasuk border, menggunakan border-box.
- Button, input teks, select native/non-native, trigger tanggal, pencarian, pagination, dan tombol aksi mengikuti token yang sama. Ukuran sm/xs Filament tidak mengurangi tinggi kontrol.
- Border field Filament digambar inset agar tidak menambah dua piksel di luar kotak kontrol.
- Textarea, rich/Markdown editor, multi-select berisi beberapa baris, upload, checkbox/radio/toggle, badge, dan kontrol ikon tertanam di dalam input tidak dipaksa setinggi kontrol satu baris. Multi-select minimal setinggi kontrol, kemudian tumbuh mengikuti isi.
- Wrapper field satu baris dan elemen input tidak boleh menambahkan padding vertikal bertingkat. Fokus/error tidak mengubah ukuran luar.

- Footer tabel admin merupakan pengecualian small: kontrol pagination dan pilihan jumlah baris 32px; tinggi form lain tetap mengikuti token utama.
