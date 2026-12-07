# Perubahan 5 Desember 2026 — Revisi akademik dan admin

## Aturan akademik
- Batas SKS diseragamkan menjadi maksimum 24 SKS untuk setiap semester pada Planner dan KRS.
- Seminar Proposal dibatasi minimal semester 7 dan 120 SKS lulus.
- Tugas Akhir/Skripsi dibatasi pada proyeksi SKS lulus + SKS mata kuliah Tugas Akhir minimal 144; katalog 2026 menetapkan Skripsi 6 SKS.
- Pemeriksaan milestone diterapkan pada rekomendasi Planner, validasi KRS, dan transisi tahap skripsi.
- Grafik prioritas interaktif dan urutan langkah disediakan pada dashboard serta Study Planner.

## Admin dan konversi magang
- Pembatasan edit data sumber, perubahan jadwal kelas terdaftar, perubahan SKS historis, dan perubahan semester/kurikulum tertentu dilonggarkan untuk kebutuhan demo/admin.
- Jadwal kelas memakai soft delete dan dapat dipulihkan; histori KRS/nilai/roadmap/presensi tetap tersimpan.
- Ditambahkan master standar konversi magang dengan SKS diakui, kompetensi, kriteria, dan bukti. Mahasiswa hanya melihat aturan aktif; pemetaan tidak diisi otomatis.
- Panduan audit, hasil pemeriksaan, dan langkah deployment diperbarui pada `docs/AUDIT_DAN_PERBAIKAN_2026-12-05.md` dan `docs/PENGUJIAN.md`.

## Verifikasi revisi
- 112 file PHP lolos lint.
- 18 pemeriksaan PlannerEngine mandiri lulus.
- Sintaks JS dan sinkronisasi aset source/public lulus.
- PHPUnit dan build Tailwind belum dijalankan karena paket tidak menyertakan `vendor/`/`node_modules/` dan lingkungan tidak memiliki Composer serta ekstensi PHP lengkap.

---

# Perubahan 20 November 2026

## Smart Study Planner sebagai fitur utama
- Navigasi utama dan beranda berorientasi planner, dengan lima langkah berurutan.
- Kesiapan data, preferensi terpersisten, pilihan eksplisit, hasil per semester, diagnostik, dan tindakan berikutnya.
- Kartu semester bertingkat, pencarian/filter katalog, ekspor snapshot CSV, cetak, riwayat, serta tata letak mobile tanpa langkah terpotong.
- KRS memiliki penghitung SKS dan peringatan duplikasi/bentrok langsung; validasi server tetap berwenang.

## Kurikulum dan aturan
- Katalog 69 entri dari PDF 2026, beserta halaman dan hash sumber; ejaan/nilai SKS dipertahankan.
- Versi kurikulum per mahasiswa; riwayat lama tetap di tahun 0, tanpa ekivalensi atau nilai fiktif.
- Importir transaksional, idempoten, dan menolak konflik metadata. Sumber terlindungi dari edit master umum.
- Dukungan Magang 15 SKS; enam alternatif Agama tidak dijadikan enam kewajiban; pilihan tidak ditambahkan tanpa keputusan pengguna pada 2026.
- Asumsi yang tidak tercantum dalam PDF dipisahkan dan ditampilkan.

## Konsistensi alur
- Permintaan generate idempoten, snapshot detail/kelas/preferensi/metrik, dan pemeriksaan kesesuaian konteks.
- Kapasitas/jadwal/detail kelas diperiksa ulang saat pengajuan, persetujuan PA, dan penyalinan rekomendasi.
- Roadmap disetujui dapat disalin menjadi draft KRS, tanpa menimpa draft berbeda atau mengubah KRS final.
- Perbaikan flash input pilihan yang sebelumnya menyebabkan halaman gagal setelah validasi.
- Demo baru memakai kurikulum 2026 dan data sintetis, tanpa menyalin identitas/transkrip sumber.

## Verifikasi
- Suite akhir 138 tes/945 assertion; 15 pemeriksaan engine; 50 HTTP; 29 DOM/layout.
- Metode QA, batas runner native/browser, bukti red-green, dan panduan reproduksi tersedia dalam dokumentasi.
- Tidak ada klaim verifikasi produksi, SMTP, MySQL concurrency, audit dependency, atau browser end-to-end yang belum dijalankan.

---

# Perubahan 16 Oktober 2026

## Akademik
- Perbaikan sintaks Blade pada jadwal dan pemisahan direktif yang menempel pada teks.
- Penanganan semester aktif kosong/ganda dengan pesan yang dapat ditindaklanjuti.
- Roadmap dibatasi pada semester yang sesuai, menyimpan snapshot semester dan checksum input akademik, serta memisahkan riwayat lama.
- Rekomendasi kelas menggunakan kuota submitted/final, penugasan jadwal nonbentrok dengan backtracking terbatas, dan prasyarat yang lulus sebelum semester aktif.
- Penarikan pengajuan roadmap/KRS, referensi roadmap pada KRS, dan validasi ulang sebelum persetujuan.
- Review KRS dapat dilakukan PA setelah jendela pengisian mahasiswa tutup, selama semester tetap aktif dan seluruh syarat masih sesuai.
- Kuota dilepas saat pengajuan ditarik/ditolak; kelas final tidak dapat diubah jadwalnya melalui CRUD biasa. Penambahan kapasitas tetap diperbolehkan.

## Nilai dan presensi
- Roster hanya peserta dengan KRS final; otorisasi dan validasi seluruh input dilakukan sebelum penulisan transaksi.
- Nilai maksimal dua desimal; penyimpanan, publikasi, dan draft memiliki tindakan yang jelas.
- Presensi pertemuan dapat dibuka kembali dan diedit; validasi tanggal, mahasiswa, serta konsistensi tanggal pertemuan.

## Keuangan dan skripsi
- Perhitungan saldo dengan satuan integer sen; validasi desimal dan pelunasan pecahan nominal.
- Idempotency key tagihan dan perlindungan referensi pembayaran duplikat; perubahan beserta audit berada dalam transaksi.
- Penugasan ulang pembimbing oleh admin, pembatasan dosen lama, konsistensi status/progres, dan audit catatan/umpan balik.
- Isian formulir keuangan dan skripsi dipertahankan hanya pada formulir yang mengalami kesalahan.

## Keamanan, master, dan deploy
- Login menormalkan email tanpa mengubah riwayat akun secara massal.
- Ganti kata sandi pribadi, pembatasan byte bcrypt, validasi reset, rotasi remember token, dan pencabutan token API saat reset oleh pemilik/admin.
- URL reset memakai APP_URL; host produksi dibatasi; proxy hanya dari konfigurasi IP/CIDR.
- Header keamanan/no-store, input flash aman dari array yang tidak sesuai, dan penjagaan submit ganda dengan nilai action tetap terkirim.
- Boolean false tampil benar; tahun akademik berurutan; penurunan batas studi/perubahan semester yang merusak KRS dicegah.
- Installer mempertahankan APP_KEY, preflight read-only, contoh konfigurasi server, tes native SQLite/MySQL, CI, dan dokumentasi deployment/upgrade.

## Catatan integrasi
Tidak ada fitur gateway atau layanan eksternal yang dinyatakan terintegrasi tanpa implementasi. Tidak ada perubahan pada file vendor atau versi lock dependensi untuk menyiasati keterbatasan runtime QA.

## 29 November 2026 — Smart Study Planner workflow

- Added database notifications for roadmap and KRS submission, PA decisions, and student withdrawals.
- Added an authenticated notification center with per-user read actions and mark-all-read support.
- Added `submitted_at` timestamps for roadmap and KRS requests; PA queues are ordered by oldest submission and show waiting duration.
- Expanded the student dashboard with a two-stage roadmap-to-final-KRS progress panel and visible PA revision notes.
- Added regression tests for notification delivery, notification ownership, and denial of access to lecturers who are not the assigned PA.
- See `docs/SMART_STUDY_PLANNER_WORKFLOW.md` for the workflow and access-control contract.

Verification: 144 offline QA tests / 971 assertions / 0 failures using the project QA-only SQLite FFI adapter and actual Laravel HTTP kernel; focused handoff suite 14 tests / 72 assertions / 0 failures. PHP syntax checks passed. Native PHPUnit remains unavailable because the runtime lacks `dom`, `mbstring`, `xmlwriter`, and PDO SQLite extensions; browser end-to-end and MySQL concurrency remain unverified.
