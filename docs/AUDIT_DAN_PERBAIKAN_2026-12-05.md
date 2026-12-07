# Audit dan Perbaikan SIAKAD Smart Study Planner

Tanggal pemeriksaan: 5 Desember 2026  
Basis pemeriksaan: source ZIP `siakad-smart-study-planner-main.zip` yang diunggah pada percakapan ini.

## 1. Batas cakupan audit

Pemeriksaan dilakukan pada source Laravel, route, controller, service, model, Blade view, migration, seeder, katalog kurikulum JSON, serta test yang tersedia. Arsip tidak menyediakan dump SQL atau akses ke database live. Karena itu, pemeriksaan database mencakup definisi skema/migration, relasi foreign key, unique index, seed data, dan katalog JSON; isi database yang sedang berjalan belum dapat dibandingkan.

File `.env` terdeteksi pada daftar isi ZIP sumber. File tersebut tidak dibaca dan tidak disertakan pada paket hasil revisi. Gunakan `.env.example` atau `.env.production.example` untuk membuat konfigurasi lokal baru. Jika file `.env` sumber berisi kredensial nyata, kredensial itu perlu diganti.

## 2. Temuan sebelum revisi

1. Katalog kurikulum 2026 memuat `CSF701 – Seminar Proposal` sebesar 3 SKS pada semester 7 dan `CSF801 – Skripsi` sebesar 6 SKS pada semester 8. Namun, batas kelayakan Sempro dan Tugas Akhir belum diterapkan secara konsisten pada Planner, KRS, dan tahap skripsi.
2. Batas pengambilan SKS memakai konfigurasi default yang tidak seragam dan masih menyediakan batas lebih rendah daripada 24 SKS. Aturan maksimum perlu dipusatkan agar Planner dan KRS memakai nilai yang sama.
3. Prasyarat mata kuliah sudah tersedia melalui relasi `prasyarat` dan telah diperiksa oleh Planner/KRS. Bagian ini dipertahankan; visualisasi prioritas dan alasan blokir ditambahkan.
4. Admin dibatasi untuk mengubah beberapa data katalog bersumber, mengubah data mata kuliah yang sudah memiliki riwayat, mengubah jadwal kelas yang sudah dipakai KRS, dan mengubah semester/kurikulum mahasiswa ketika KRS aktif.
5. Penghapusan kelas secara fisik berisiko ditolak foreign key karena kelas dapat direferensikan KRS, nilai, roadmap, dan presensi. Penghapusan perlu menjadi arsip agar histori tetap terbaca.
6. Belum ada master pemetaan mata kuliah yang dapat dikonversi dari magang beserta kompetensi, kriteria, bukti, dan batas SKS yang diakui.
7. Dashboard memiliki grafik IPS, tetapi belum memiliki grafik status prioritas mata kuliah dan langkah tindakan berikutnya.

## 3. Perubahan yang diterapkan

### 3.1 Aturan SKS dan milestone akademik

- Batas pengambilan Planner dan KRS: maksimum 24 SKS per semester.
- Seminar Proposal: mahasiswa harus minimal semester 7 dan telah lulus minimal 120 SKS.
- Tugas Akhir/Skripsi: SKS lulus saat ini ditambah SKS mata kuliah Tugas Akhir harus mencapai minimal 144 SKS. Katalog 2026 menetapkan Skripsi 6 SKS, sehingga 138 SKS lulus + 6 SKS Skripsi memenuhi ambang tersebut.
- SKS yang dihitung berasal dari nilai terbit dan lulus pada kurikulum aktif. Nilai yang belum lulus tidak dihitung.
- Pemeriksaan milestone diterapkan pada rekomendasi Planner, validasi pemilihan KRS, pembuatan penugasan skripsi (syarat Sempro), dan perubahan tahap skripsi ke penelitian (syarat Tugas Akhir).
- Jika syarat belum terpenuhi, Planner menandai mata kuliah sebagai belum eligible dan menampilkan alasan, bukan menjadwalkannya.

### 3.2 Prasyarat mata kuliah

- Relasi prasyarat yang sudah ada dipertahankan.
- Prioritas mata kuliah memperlihatkan mata kuliah siap diambil, terblokir prasyarat/kriteria, semester berikutnya, sudah lulus, dan pilihan yang belum dipilih.
- Validasi prasyarat tetap berada di backend pada proses KRS; mengubah tampilan tidak dapat melewati prasyarat.

### 3.3 Admin dan jadwal kelas

- Admin dapat mengubah data katalog/kurikulum sumber melalui Master Data.
- Admin dapat mengubah jadwal kelas walaupun kelas sudah dipakai KRS. Kapasitas tetap tidak boleh diturunkan di bawah jumlah KRS submitted/approved.
- Jadwal kelas menggunakan soft delete (`deleted_at`). Kelas yang diarsipkan tidak ditawarkan untuk KRS/Planner baru, tetapi relasi histori KRS, nilai, roadmap, dan presensi tetap dapat memuat kelas tersebut.
- Admin dapat menampilkan jadwal terarsip dan memulihkannya jika tidak menimbulkan duplikasi kelas atau bentrok dosen/ruang.
- Batasan yang menjaga konsistensi relasi dan role tetap dipertahankan; penghapusan data master yang masih direferensikan tidak diubah menjadi cascade delete.

### 3.4 Standar konversi magang

- Migration baru membuat tabel `magang_konversi`.
- Admin dapat mengatur satu aturan aktif per mata kuliah tujuan: SKS yang diakui, kompetensi/hasil belajar, kriteria konversi, dan bukti yang harus diserahkan.
- SKS yang diakui tidak boleh melebihi SKS mata kuliah tujuan.
- Mahasiswa hanya melihat aturan aktif untuk mata kuliah yang ada pada kurikulum aktifnya. Mahasiswa tidak dapat membuat atau mengubah aturan.
- Aturan konversi sengaja tidak diisi otomatis karena standar pemetaan harus berasal dari keputusan program studi.

### 3.5 Dashboard dan antarmuka Planner

- Dashboard mahasiswa dan halaman Planner menampilkan status kelayakan Sempro/Tugas Akhir.
- Grafik batang prioritas dapat difilter berdasarkan kategori dan tiap kategori dapat dibuka untuk melihat daftar mata kuliah serta alasan blokir.
- Panduan langkah demi langkah ditampilkan di bawah grafik.
- Halaman Planner menampilkan standar konversi magang yang aktif.

## 4. File utama yang berubah

- `app/Services/AcademicService.php`
- `app/Services/PlannerEngine.php`
- `app/Services/PlannerService.php`
- `app/Services/KrsService.php`
- `app/Services/CurriculumService.php`
- `app/Http/Controllers/PlannerController.php`
- `app/Http/Controllers/AcademicController.php`
- `app/Http/Controllers/ThesisController.php`
- `app/Http/Controllers/MasterController.php`
- `app/Models/Kelas.php`, `KrsDetail.php`, `RoadmapDetail.php`, `Presensi.php`, `MataKuliah.php`
- `app/Models/MagangKonversi.php`
- `app/Support/MasterRegistry.php`
- `database/migrations/2026_12_05_000001_add_class_archiving_and_internship_conversions.php`
- `resources/views/academic/milestone-status.blade.php`
- `resources/views/planner/priority-chart.blade.php`
- `resources/views/planner/internship-conversions.blade.php`
- `resources/views/dashboard/mahasiswa.blade.php`
- `resources/views/planner/index.blade.php`
- `resources/views/master/index.blade.php`
- `resources/js/app.js`, `resources/css/app.css`, serta salinan `public/assets/app.js` dan `public/assets/app.css`
- test fitur dan dokumen panduan/deployment.

## 5. Hasil verifikasi aktual

| Pemeriksaan | Hasil |
|---|---|
| PHP lint | 112 file lolos; 0 syntax error |
| JavaScript syntax | `resources/js/app.js` dan `public/assets/app.js` lolos `node --check` |
| Sinkronisasi aset | CSS dan JavaScript source sama dengan salinan di `public/assets` |
| PlannerEngine standalone | 18 pemeriksaan lulus |
| PHPUnit / Laravel feature tests | Belum dijalankan; `vendor/` tidak tersedia dan Composer tidak terpasang |
| Build Tailwind | Belum dijalankan; `node_modules/` tidak tersedia |
| Platform check lokal | Tidak lulus karena lingkungan tidak memiliki `curl`, `dom`, `mbstring`, `xml`, `xmlwriter`, dan driver `pdo_mysql` |

## 6. Langkah wajib sebelum deployment

1. Pasang PHP 8.3+ beserta ekstensi `curl`, `dom`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, dan `xmlwriter`.
2. Jalankan `composer install --no-dev --optimize-autoloader` pada lingkungan deployment.
3. Jalankan `npm ci` lalu `npm run build` untuk membangun aset.
4. Siapkan `.env` sendiri, buat `APP_KEY`, atur database MySQL, URL aplikasi, mail, session, dan cache.
5. Backup database sebelum upgrade, lalu jalankan `php artisan migrate --force`. Jangan gunakan `migrate:fresh` pada database yang berisi data.
6. Jalankan PHPUnit pada database khusus testing, termasuk test baru di `tests/Feature/AcademicMilestonesAndConversionsTest.php`.
7. Uji login dan role Admin/Dosen/Mahasiswa, pengajuan KRS, prasyarat, penghapusan/pemulihan kelas, dan seluruh alur skripsi.
8. Isi standar konversi magang sesuai keputusan resmi program studi sebelum fitur itu dipakai sebagai dasar pengakuan SKS.

**Status:** source telah diperbarui dan pemeriksaan statis/engine mandiri lulus. Paket belum dapat dinyatakan production-ready atau terverifikasi penuh sampai dependency, database, PHPUnit, dan build aset dijalankan pada lingkungan target.
