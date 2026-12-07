# Smart Study Planner — Workflow dan kontrol akses

## Siklus roadmap

1. Mahasiswa aktif membuat simulasi. Hasil disimpan sebagai `draft` dengan snapshot rencana dan fingerprint konteks akademik.
2. Mahasiswa mengajukan roadmap terbaru. Server memeriksa kepemilikan, status aktif, penetapan Dosen PA, fingerprint, detail rencana, penawaran kelas, jadwal, dan kapasitas. Status menjadi `submitted` dan `submitted_at` diisi.
3. Dosen yang ditetapkan sebagai PA membuka antrean dan detail roadmap. `Access::advise()` memverifikasi relasi PA di server sebelum keputusan disimpan.
4. PA memilih `approved` atau `rejected`. Catatan wajib untuk pengembalian. Keputusan disimpan pada riwayat `approval_pa` dan diberitahukan kepada mahasiswa.
5. Roadmap yang disetujui dapat digunakan untuk membuat draft KRS. Handoff memeriksa roadmap terbaru, fingerprint, snapshot kelas, jadwal, dan kapasitas; draft yang sudah berisi pilihan berbeda tidak ditimpa otomatis.

## Siklus KRS

1. Mahasiswa memeriksa kelas, SKS, prasyarat, bentrok jadwal, dan kapasitas.
2. Pengajuan KRS hanya dapat dilakukan bila roadmap terbaru berstatus `approved` dan pilihan kelas merupakan bagian dari rekomendasi semester aktif.
3. Saat status berubah menjadi `submitted`, `submitted_at` dicatat dan Dosen PA menerima notifikasi.
4. PA memvalidasi ulang pilihan kelas dan roadmap saat menyetujui. Status `approved` menandai KRS final; pengembalian memerlukan catatan.
5. Mahasiswa menerima notifikasi keputusan. Jadwal mahasiswa menggunakan KRS berstatus `approved`.

## Notifikasi

Notifikasi database dibuat untuk:

- `roadmap.submitted`: ke akun Dosen PA yang ditetapkan.
- `roadmap.approved` / `roadmap.rejected`: ke akun mahasiswa pemilik roadmap.
- `roadmap.withdrawn`: ke akun Dosen PA.
- `krs.submitted`: ke akun Dosen PA.
- `krs.approved` / `krs.rejected`: ke akun mahasiswa pemilik KRS.
- `krs.withdrawn`: ke akun Dosen PA.

Pusat notifikasi tersedia pada `/notifikasi`. Pembacaan dan penandaan dibatasi melalui relasi notifikasi milik pengguna yang sedang login.

## Hak akses

- Mahasiswa hanya dapat mengelola roadmap dan KRS miliknya.
- Dosen hanya dapat membaca dan memutuskan pengajuan mahasiswa yang `dosen_pa_id`-nya cocok dengan profil dosen tersebut.
- Admin dan Kaprodi mengikuti cakupan baca yang telah didefinisikan oleh `Access::student`; keduanya tidak memperoleh kewenangan persetujuan PA.
- Pembatasan tampilan bukan pengganti otorisasi backend. Semua keputusan tetap diverifikasi oleh service.

## Perubahan implementasi

- Tambah notifikasi database dan pusat notifikasi dengan tindakan baca serta tandai semua dibaca.
- Tambah `submitted_at` untuk roadmap dan KRS agar antrean PA dapat diurutkan berdasarkan waktu pengajuan dan menampilkan lama menunggu.
- Dashboard mahasiswa menampilkan status dua tahap (roadmap dan KRS), termasuk catatan revisi terakhir.
- Dashboard staf menampilkan program studi, semester, waktu pengajuan, dan lama menunggu pada antrean.

## Verifikasi

Pengujian regresi ditambahkan pada `tests/Feature/PlannerHandoffTest.php` untuk notifikasi pengajuan/keputusan, pemisahan penerima, pusat notifikasi, isolasi notifikasi antar pengguna, dan penolakan dosen yang bukan PA. Jalankan `php artisan test --filter=PlannerHandoffTest` lalu keseluruhan `php artisan test` pada lingkungan PHP yang menyediakan ekstensi DOM, mbstring, XMLWriter, dan PDO SQLite sesuai `phpunit.xml`.
