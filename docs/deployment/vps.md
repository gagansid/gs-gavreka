# Deployment VPS

Produksi berjalan di VPS Ubuntu 24.04 (Nginx, PHP-FPM 8.3, MySQL 8.0) yang juga dipakai situs lain. Gavreka memakai user, pool PHP, dan database sendiri.

| Bagian | Lokasi |
|---|---|
| Rilis | `/var/www/gavreka/releases/<versi>`, yang aktif ditunjuk `/var/www/gavreka/current` |
| Data bersama | `/var/www/gavreka/shared/.env` dan `shared/storage` |
| Nginx, pool PHP, cron | `/etc/nginx/sites-available/gavreka`, `/etc/php/8.3/fpm/pool.d/gavreka.conf`, `/etc/cron.d/gavreka` |
| Log deploy | `/var/log/gavreka-deploy.log` (hanya root) |

`nginx-gavreka.conf` di folder ini adalah versi HTTP awal. Jangan menyalinnya ke server yang sudah berjalan: HTTPS dari Certbot dan socket pool Gavreka akan tertimpa.

## Deploy harian

1. Beri judul PR ke `master` diawali `[DEPLOY]`, misalnya `[DEPLOY] Perbaiki halaman proyek`.
2. Merge PR. Tanpa tag itu, hanya pemeriksaan yang berjalan.
3. Pantau **Actions → Deploy**. Berhasil bila log berakhir dengan `Deploy <versi> selesai`.

Bisa juga lewat **Actions → Deploy → Run workflow** dari `master`.

Urutannya: pemeriksaan lengkap, build, kirim ke VPS, backup database, migrasi, aktifkan, lalu cek kesehatan. Bila gagal sebelum diaktifkan, rilis lama tetap melayani. Bila rilis baru tidak sehat, server kembali ke rilis lama.

Migrasi tidak pernah dibatalkan otomatis dan berjalan saat rilis lama masih aktif. Karena itu migrasi harus tetap cocok dengan kode sebelumnya; hapus kolom lama di rilis berikutnya. Data awal (`db:seed`) tidak dijalankan saat deploy.

## Rollback manual

```bash
sudo gavreka-deploy list
sudo gavreka-deploy rollback
sudo gavreka-deploy rollback 20261228081142-d78ee1c
```

Tanpa versi, server kembali ke rilis sebelumnya. Database tidak diubah; lima rilis terbaru disimpan.

## Aktivasi (sekali saja)

1. Di komputer pemilik, buat kunci khusus di luar repo: `ssh-keygen -t ed25519 -N '' -C github-actions-gavreka -f ~/.ssh/gavreka_ci`
2. Salin `scripts/deploy/setup-ci.sh`, `gavreka-deploy`, `gavreka-deploy-ssh`, dan `gavreka_ci.pub` ke satu folder di VPS, lalu jalankan `sudo bash setup-ci.sh gavreka_ci.pub`.
3. Uji: `ssh -i ~/.ssh/gavreka_ci gavreka-ci@gavreka.com whoami` harus ditolak dengan pesan "Hanya 'deploy ...' yang diizinkan".
4. Di GitHub, buat environment `production`, batasi ke branch `master`, dan sebaiknya wajibkan persetujuan pemilik. Isi:

   | Jenis | Nama | Isi |
   |---|---|---|
   | Secret | `DEPLOY_SSH_KEY` | Isi `~/.ssh/gavreka_ci` |
   | Secret | `DEPLOY_KNOWN_HOSTS` | `gavreka.com` diikuti isi `/etc/ssh/ssh_host_ed25519_key.pub` dari VPS |
   | Variable | `DEPLOY_HOST` | `gavreka.com` |

5. Buat variable tingkat repo `DEPLOY_ENABLED` bernilai `true`. Hapus atau ubah nilainya untuk mematikan deploy.

`gavreka-deploy` di server tidak ikut diperbarui oleh deploy. Bila berkas di `scripts/deploy` berubah, ulangi langkah 2.

## Keamanan

- Kunci CI tidak memberi shell atau tunnel. Kunci itu tetap bisa memasang kode ke Gavreka, jadi perlakukan seperti password.
- Repo ini publik, sehingga log Actions dapat dibaca siapa pun. Rincian error hanya ditulis ke log di server.
- Secret disimpan di environment, bukan di tingkat repo, supaya workflow dari branch lain tidak dapat membacanya.
