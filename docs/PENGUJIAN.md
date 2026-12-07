# Laporan pengujian · Smart Study Planner 2026

Tanggal pengerjaan baseline: 20 November 2026. Pembaruan workflow: 29 November 2026. Paket berasal dari `siakad.zip` dan memakai katalog yang ditranskripsi dari `Ekivalensi 20230803013.pdf`.


## Status verifikasi revisi 5 Desember 2026

Perubahan setelah laporan historis di atas mencakup batas 24 SKS, kelayakan Sempro/Tugas Akhir, grafik prioritas interaktif, standar konversi magang, dan arsip/pemulihan jadwal kelas. **Hasil tes historis pada bagian sebelumnya tidak membuktikan revisi ini lulus.** Pada sesi revisi, direktori `vendor/` dan `node_modules/` tidak disertakan dalam ZIP dan Composer tidak tersedia; karena itu PHPUnit/Laravel integration tests dan build Tailwind/Vite belum dapat dijalankan.

| Pemeriksaan revisi 5 Desember | Hasil aktual |
|---|---|
| PHP lint | **112 file lolos**, 0 syntax error |
| JavaScript syntax | `resources/js/app.js` dan `public/assets/app.js` lolos `node --check` |
| Sinkronisasi aset | `resources/css/app.css` = `public/assets/app.css`; `resources/js/app.js` = `public/assets/app.js` |
| PlannerEngine mandiri | **18 pemeriksaan lulus**, termasuk blokir milestone dan batas 24 SKS |
| Pemeriksaan platform | Gagal pada lingkungan pengerjaan karena ekstensi `curl`, `dom`, `mbstring`, `xml`, `xmlwriter`, serta driver PDO `mysql` dan `sqlite` tidak tersedia |
| PHPUnit / feature integration | Belum dijalankan: `vendor/` tidak tersedia dan Composer tidak terpasang |
| Build aset Tailwind | Belum dijalankan: `node_modules/` tidak tersedia |

Pemeriksaan yang benar-benar dijalankan pada paket revisi dibatasi pada item di atas. Tes feature baru yang ada di `tests/Feature/AcademicMilestonesAndConversionsTest.php` serta regresi seluruh Laravel masih harus dijalankan setelah dependensi terpasang pada lingkungan PHP lengkap dan database khusus pengujian.

## Hasil historis sebelum revisi 5 Desember

| Kelompok | Hasil | Bukti |
|---|---|---|
| Baseline proyek sebelum revisi | 90 tes, 423 assertion, 0 gagal | `qa-2026/baseline-tests.json` |
| Suite akhir baseline sebelum pembaruan workflow | **138 tes, 945 assertion, 0 gagal** | `qa-2026/final-suite.json`, `.txt` |
| Suite setelah pembaruan workflow/notifikasi | **144 tes, 971 assertion, 0 gagal** | `qa-2026/post-change-suite.json`, `.txt` |
| Engine mandiri tanpa framework | **15 pemeriksaan, seluruhnya lulus** | `qa-2026/standalone-engine.txt` |
| HTTP nyata dengan cookie sesi dan CSRF aktif | **50 pemeriksaan, 0 gagal** | `qa-2026/http-workflow.json` |
| Chromium DOM/JavaScript/layout terpisah | **29 pemeriksaan, 0 gagal**, tidak ada exception JavaScript tertangkap | `qa-2026/dom-layout.json` |
| Sintaks dan sinkronisasi aset | 106 file PHP lolos lint; JS lolos sintaks; CSS/JS publik sama dengan source | `qa-2026/static-checks.json` |
| Katalog dibandingkan ulang dengan PDF | 69 entri, 69 kode unik, semua baris dan SHA-256 sama | `qa-2026/source-verification.json` |
| PHPUnit native | **Terhalang ekstensi lingkungan, bukan dinyatakan lulus** | `qa-2026/native-phpunit-attempt.txt` |

Angka di tiap baris bukan ukuran coverage dan tidak dijumlahkan sebagai skenario unik: sebagian pemeriksaan engine, HTTP, dan DOM sengaja menguji aturan yang sama pada lapisan berbeda. Tidak ada persentase coverage yang diukur.

## Metode dan lingkungan

PHP 8.4.24, framework Laravel/Eloquent/Blade yang benar-benar ada dalam paket, serta assertion PHPUnit. Lingkungan pengerjaan tidak menyediakan PDO SQLite/MySQL native, DOM, Mbstring, dan XMLWriter yang diperlukan runner native. Oleh karena itu `tools/qa/offline/run-tests.php` menjalankan metode test melalui reflection dan adapter SQLite FFI khusus QA. Adapter menggunakan database SQLite, bukan mock hasil bisnis, tetapi tidak setara lifecycle PHPUnit lengkap atau locking MySQL. Tidak ada file vendor yang diubah untuk memalsukan dukungan ekstensi.

Uji HTTP memakai server PHP lokal terisolasi dengan lingkungan Laravel **local**, cookie sesi file, dan CSRF aktif. Pengujian memastikan POST tanpa CSRF menghasilkan 419, lalu benar-benar mengirim login, formulir planner, review PA, dan KRS melalui koneksi HTTP. Database QA terpisah dari data aplikasi operasional. Pengujian ini tidak menonaktifkan autentikasi atau middleware peran.

Chromium memblokir navigasi ke server lokal dengan `ERR_BLOCKED_BY_ADMINISTRATOR`. Pembatasan tidak diubah. Pemeriksaan visual/event handler dilakukan pada HTML yang telah dirender server dan disanitasi, bersama aset CSS/JS lokal, dengan semua jaringan browser diblokir. **Ini bukan browser end-to-end.** Tidak ada pengujian klik browser yang dinyatakan menuntaskan pengiriman formulir ke server.

Screenshot pada `qa-2026/screenshots/` memakai identitas/nilai/jadwal demo sintetis. Mereka membuktikan tampilan yang dirender saat QA, bukan data pengguna atau hasil deployment produksi.

## Cakupan revisi yang diuji

Katalog: 69 baris, ejaan sumber, metadata halaman, semester Data Mining, nilai SKS Magang/Capstone/Skripsi, impor berulang, konflik kode/metadata, isolasi tahun lama/2026, tidak menciptakan nilai/prasyarat, serta preservasi data saat migrasi tambahan.

Planner: batas SKS dan semester, prasyarat historis, mata kuliah lulus tidak dijadwalkan kembali, tidak ada duplikasi, satu pilihan Agama eksplisit, beberapa Agama lulus tidak menggandakan SKS, mata kuliah pilihan hanya dari versi aktif, tanpa pilihan tidak menutup kekurangan secara fiktif, determinisme, kelas terkunci dari KRS aktif, target yang belum tercapai, dan diagnostik Magang 15 SKS.

Alur: buat/ajukan/tarik/kembalikan/setujui roadmap, kepemilikan dan pembatasan PA, notifikasi pengajuan/keputusan roadmap dan KRS, isolasi notifikasi per pengguna, pusat notifikasi, timestamp pengajuan, idempotensi permintaan, ketidaksesuaian konteks, kapasitas yang berubah sebelum persetujuan, perubahan jam/ruang setelah simulasi, snapshot/CSV, serta penyalinan rencana ke draft KRS tanpa menggandakan atau menimpa draft berbeda. Uji lengkap melewati pengajuan KRS, persetujuan PA, dan tampilan jadwal final.

Validasi antarmuka: target tidak valid dengan daftar pilihan harus kembali ke halaman yang dapat digunakan, bukan error 500. Input pilihan berbentuk salah tidak merusak render. Pengujian HTTP menemukan regresi flash input array pilihan; dibuat tes reproduksi, diperbaiki middleware, kemudian diuji ulang.

Kenyamanan: lima langkah terlihat utuh di layar 360/390/768 px; tidak ada overflow horizontal pada halaman utama yang diuji; menu mobile, filter katalog kode/semester/sifat, keadaan hasil kosong, reset, penghitung pilihan, pilih/bersihkan KRS, umpan balik bentrok, tombol submit, dan persiapan cetak diperiksa. Tabel lebar tetap memiliki area gulir sendiri.

Regresi modul lama: 90 tes awal tetap dijalankan, termasuk autentikasi/peran, master, aturan akademik, nilai/presensi, pembayaran, skripsi, laporan/API, instalasi/preflight, dan migrasi. Cakupan ini bukan eksplorasi seluruh kombinasi fitur atau semua urutan perubahan multi-admin.

## Bukti red → green

`qa-2026/red-green-evidence.json` merangkum nama tes yang gagal sebelum perbaikan untuk engine, katalog, handoff, demo 2026, konsistensi kelas/sumber, halaman validasi, dan navigasi mobile. Hasil final yang menjadi acuan rilis ada pada file berawalan `final-`, `http-workflow`, dan `dom-layout`. Log perantara lengkap yang dapat memuat HTML/token sesi tidak disertakan.

## Pemeriksaan salinan distribusi

Paket sebelum pembaruan workflow pernah diuji dari folder paket bersih, tanpa `.env` pribadi: **138 tes, 945 assertion, 0 gagal**. Bukti historis tersedia di `qa-2026/packaged-copy-suite.json` dan `.txt`. Paket pasca-pembaruan diekstrak ke direktori bersih dan diuji ulang: **144 tes, 971 assertion, 0 gagal**. Bukti tersedia di `qa-2026/packaged-post-change-suite.json` dan `.txt`. Ini tetap adapter FFI QA, bukan native PHPUnit atau MySQL. Cache/log yang dibuat pengujian kemudian dikeluarkan dari paket.

## Cara mengulang

Pada PHP lengkap dan database khusus uji:

```bash
php vendor/bin/phpunit -c phpunit.xml
php scripts/test-planner.php
# Hanya setelah menyiapkan database siakad_test terpisah:
php vendor/bin/phpunit -c phpunit.mysql.xml
```

Reproduksi pada lingkungan terbatas, server HTTP QA, dan DOM terpisah dijelaskan di `tools/qa/README.md`. Jangan menjalankan test yang melakukan reset/migrasi terhadap database operasional. Alat QA berbasis FFI tidak dipakai dalam bootstrap aplikasi normal.

## Yang masih harus diuji sebelum go-live

PHPUnit dengan ekstensi lengkap dan PDO native; MySQL target produksi, migrasi/rollback pada salinan data nyata, persaingan kursi terakhir dan transaksi pembayaran serentak; browser end-to-end desktop/ponsel; SMTP reset kata sandi nyata; HTTPS/proxy/session secure; backup-restore; kemampuan beban; build dependensi bersih dan audit keamanan dependensi. Workflow CI disertakan, tetapi belum dieksekusi pada akun/repositori pengguna.

Validasi prodi juga diperlukan untuk prasyarat resmi, aturan Agama/pilihan, minimum kelulusan, ekivalensi, dan penawaran semester. PDF tidak menyediakan ketentuan tersebut. Planner tidak mengklaim optimasi global, jaminan kelulusan, integrasi PDDikti/SSO/payment gateway, atau pengesahan dokumen akademik.
