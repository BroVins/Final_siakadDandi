# SIAKAD · Smart Study Planner 2026

Revisi 20 November 2026 dari proyek yang diberikan pengguna. Fokus utama portal sekarang adalah **perencanaan studi berdasarkan katalog Sistem Informasi 2026**, dengan alur yang tersambung ke review Dosen PA dan KRS. Modul akademik, nilai, presensi, keuangan, skripsi, master, laporan, autentikasi, dan API lama tetap dipertahankan.

## Mulai dari sini

- Penggunaan mahasiswa, PA, dan admin: `docs/PANDUAN_SMART_STUDY_PLANNER_2026.md`.
- Hasil pengujian aktual dan keterbatasan: `docs/PENGUJIAN.md`.
- Pemasangan/upgrade produksi: `docs/DEPLOYMENT.md`.

**Status: sudah diuji dalam lingkungan QA yang dijelaskan, kandidat untuk verifikasi staging. Bukan jaminan bebas bug atau persetujuan kebijakan akademik kampus.**

## Alur utama

**Data akademik → Preferensi → Tinjau roadmap → Review PA → Draft KRS → Ajukan KRS → KRS final/jadwal.**

Planner memiliki lima langkah yang terlihat di desktop maupun ponsel, pengecekan kesiapan data, pilihan target semester, batas tetap maksimum 24 SKS per semester, satu alternatif Agama, pilihan mata kuliah eksplisit, serta hasil per semester. Hasil menjelaskan SKS proyeksi, kekurangan SKS, mata kuliah belum terjadwal, alasan penempatan, dan asumsi. Riwayat, ekspor CSV, dan cetak memakai snapshot hasil tersimpan.

Katalog menyimpan **69 entri** dari PDF, dengan nama/kode/SKS/sifat/semester dan halaman sumber. Magang tetap 15 SKS, Capstone Project ERP 4 SKS, dan Skripsi 6 SKS. Katalog lengkap bukan daftar yang semuanya wajib diambil. Prasyarat, minimum kelulusan, aturan peminatan, kelompok Agama, dan ekivalensi tidak dibuat-buat sebagai aturan dari PDF.

Kurikulum lama tetap terpisah sebagai tahun `0`. Memasukkan katalog 2026 **tidak** mengubah profil atau mengakui nilai lama secara otomatis. Tahun mahasiswa ditetapkan admin setelah pemeriksaan akademik.

## Menjalankan demo lokal

Memerlukan PHP 8.3/8.4 dengan ekstensi yang diperiksa oleh script platform. Paket revisi menyediakan source dan aset CSS/JS siap pakai, tetapi tidak menyertakan `vendor/` maupun `node_modules/`. FFI bukan kebutuhan aplikasi normal.

```bash
# Jalankan dari folder siakad, menggunakan database lokal khusus demo.
php scripts/check-platform.php sqlite
composer install
php scripts/setup.php --demo
php artisan serve
```

Buka `http://127.0.0.1:8000`. `composer install` memasang dependensi dari lock file. Paket ZIP revisi tidak menyertakan direktori `vendor/`; jalankan Composer pada lingkungan PHP yang memenuhi seluruh ekstensi wajib. Node.js tidak diperlukan untuk memakai salinan aset yang sudah ada, tetapi diperlukan untuk rebuild aset. Setup membuat `.env` bila belum ada, membuat APP_KEY hanya bila kosong, lalu menjalankan migrasi. Tidak memakai `migrate:fresh`.

Pada **database baru**, demo menggunakan katalog 2026, mahasiswa semester 5 dengan 80 SKS contoh, mahasiswa semester 1, serta kelas/nilai/jadwal sintetis yang jelas diberi label. Identitas dan nilai dari PDF tidak dipakai sebagai data demo. Seeder tidak mengganti data instalasi lama dan menolak lingkungan produksi.

| Peran | Email demo |
|---|---|
| Mahasiswa semester 5 | `mahasiswa@siakad.test` |
| Mahasiswa semester 1 | `nadia@siakad.test` |
| Dosen PA/pengampu | `dosen@siakad.test` |
| Admin | `admin@siakad.test` |
| Kaprodi | `kaprodi@siakad.test` |
| Keuangan | `keuangan@siakad.test` |

Kata sandi demo: `DemoSiakad2026!`, atau `DEMO_PASSWORD` yang ditetapkan sebelum seed. Hanya untuk lingkungan lokal. Produksi harus memakai database dan akun pribadi yang terpisah.

**Contoh menjalankan alur demo:** masuk sebagai mahasiswa, pilih target semester 10, pertahankan Agama yang sudah lulus, lalu pilih CBI501. Buat roadmap dan ajukan. Masuk sebagai dosen untuk menyetujui, kembali ke mahasiswa untuk membuat draft KRS dan mengajukannya, lalu PA menyetujui KRS. Ini contoh simulasi, bukan anjuran masa studi resmi.

## Upgrade tanpa menimpa riwayat

Backup database, `.env`/APP_KEY, dan storage. Uji salinan di staging sebelum memakai data nyata. Pertahankan `.env` dan APP_KEY instalasi lama, pasang source baru, lalu jalankan migrasi sesuai `docs/DEPLOYMENT.md`.

Sesudah migrasi, admin membuka **Kurikulum 2026**, memilih prodi Sistem Informasi, dan mengimpor katalog. Alternatif CLI:

```bash
# Ganti 1 dengan ID prodi Sistem Informasi yang benar.
php artisan siakad:curriculum-2026 1
```

Admin kemudian menetapkan `kurikulum_tahun = 2026` pada mahasiswa yang sudah diverifikasi. Importir menolak konflik kode/metadata, tidak menimpa nilai, dan tidak menebak ekivalensi. Admin dapat memperbarui penempatan kurikulum mahasiswa; setelah perubahan, periksa ulang roadmap dan KRS terkait karena perubahan tersebut memengaruhi perhitungan akademik.

## Pengujian dan aset

Hasil 138 tes aplikasi, 945 assertion, 50 pemeriksaan HTTP, dan 29 pemeriksaan DOM/tampilan/JavaScript adalah **hasil historis sebelum revisi 5 Desember 2026** dan bukan verifikasi untuk kode revisi terbaru. Status aktual revisi, termasuk 112 PHP lint, 18 tes PlannerEngine mandiri, keterbatasan PHPUnit, dan ekstensi yang belum tersedia, tercatat pada `docs/PENGUJIAN.md`. Detail perubahan dan hasil audit ada pada `docs/AUDIT_DAN_PERBAIKAN_2026-12-05.md`.

```bash
# Pada lingkungan PHP lengkap dan database uji terpisah:
php vendor/bin/phpunit
php scripts/test-planner.php
php artisan siakad:check

# Sesudah mengubah CSS/JS biasa, tanpa mengubah kelas Tailwind:
node scripts/copy-assets.mjs

# Rebuild lengkap memerlukan Node.js dan akses dependency registry:
npm ci
npm run build
```

Alat reproduksi QA beserta batasnya dijelaskan pada `tools/qa/README.md`. Adapter QA tidak dipanggil oleh bootstrap produksi. `SHA256SUMS` mencatat checksum isi paket, tidak termasuk dirinya sendiri.
