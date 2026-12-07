# Panduan Smart Study Planner 2026

## Tujuan dan perbedaan dengan KRS

Smart Study Planner membantu menyusun mata kuliah lintas semester berdasarkan kurikulum, kelulusan yang sudah dipublikasikan, batas SKS, prasyarat yang tercatat, serta kelas yang tersedia. Hasilnya adalah **simulasi studi**. Roadmap yang disetujui PA belum merupakan KRS final, tidak memesan kursi, dan tidak menjamin semua mata kuliah mendatang benar-benar ditawarkan.

**Urutan kerja:** periksa data → pilih preferensi → tinjau hasil → ajukan ke PA → buat draft KRS → ajukan KRS → PA menetapkan KRS final.

## 1. Mahasiswa memeriksa data akademik

Buka **Study Planner** dari navigasi utama atau tombol utama beranda. Periksa tahun kurikulum, semester aktif, status mahasiswa, Dosen PA, jumlah entri katalog, dan penawaran kelas. Ringkasan menampilkan SKS lulus terverifikasi, sisa target, mata kuliah wajib belum lulus, batas 24 SKS, kelayakan Sempro/Tugas Akhir, serta grafik prioritas mata kuliah.

Tahun `0` berarti data kurikulum lama yang dipertahankan saat upgrade. Tahun `2026` memakai katalog PDF. Bila profil belum sesuai, hubungi admin; jangan mengganti kelulusan atau menghapus data agar ringkasan terlihat cocok. Nilai terbit di luar kurikulum aktif diberi peringatan dan tidak otomatis diakui sebagai hasil ekivalensi.

Pilih **Lihat kurikulum** untuk membuka katalog. Pencarian mendukung nama/kode, semester, dan sifat wajib/pilihan. Tiap entri bersumber PDF menyertakan nomor halaman. Tabel katalog memuat alternatif dan pilihan sekaligus, bukan daftar yang semuanya harus diambil.

## 2. Mahasiswa menentukan preferensi

| Isian | Cara menggunakan |
|---|---|
| Target lulus | Nomor semester studi, misalnya 8 atau 10; bukan tahun kalender. Batas mengikuti semester mahasiswa dan masa studi prodi. |
| Batas SKS | Maksimal 24 SKS untuk setiap semester, termasuk semester aktif. Planner dan KRS memakai batas yang sama. |
| Pendidikan Agama | Pilih satu mata kuliah. Jika sudah ada Agama yang lulus, gunakan mata kuliah yang telah diakui tersebut. Tidak ada agama yang ditebak dari identitas pengguna. |
| Semester anjuran | Aktif secara default pada kurikulum 2026. Nonaktif hanya mengizinkan percepatan dalam simulasi, bukan memberi izin akademik resmi. |
| Mata kuliah pilihan | Buka pemilih dan centang yang ingin direncanakan. Penghitung menampilkan jumlah/SKS pilihan. Pada 2026, sistem tidak menambahkan semua pilihan secara otomatis. |

Klik **Buat roadmap**. Preferensi dan hasil tersimpan di server; ini belum mengajukan KRS. Klik ganda/retry dengan kunci permintaan sama tidak menggandakan roadmap. Perubahan payload dengan kunci yang telah dipakai ditolak; muat ulang halaman sebelum membuat rencana baru.

Kesalahan input ditampilkan di bagian atas dengan isian valid yang tetap dipertahankan. Bila ada roadmap yang masih menunggu PA, tarik pengajuan itu sebelum membuat rencana pengganti.

## 3. Mahasiswa meninjau roadmap

Ringkasan hasil menunjukkan proyeksi SKS, kekurangan SKS, serta jumlah mata kuliah wajib/pilihan terpilih/prasyarat yang belum terjadwal. Kartu semester menampilkan total dan batas SKS. Kartu semester aktif terbuka terlebih dahulu; buka kartu lain untuk membaca rinciannya.

Semester aktif memakai kelas nyata, termasuk hari/jam/ruang. Semester mendatang ditandai sebagai proyeksi. Alasan penempatan, data sumber, asumsi, dan peringatan dapat diperiksa. Semester kosong tetap terlihat agar rencana tidak memberi kesan semua semester terisi.

**Target perlu disesuaikan** berarti algoritma belum menghasilkan rencana yang memenuhi semua kebutuhan dalam batas tersebut. Ini bukan bukti matematis bahwa tidak ada susunan lain yang mungkin. Tinjau pilihan, kapasitas, prasyarat, dan target bersama PA. Planner menggunakan heuristik deterministik, bukan pengoptimal global atau layanan AI eksternal.

Contoh demo semester 5: dengan 80 SKS lulus sintetis, target semester 10, batas 24 SKS, dan satu pilihan CBI501, proyeksi mencapai target konfigurasi 144 SKS. Tanpa pilihan, simulasi melaporkan kekurangan 3 SKS. Pada target semester 8 dengan preferensi tersebut, Magang belum mendapat slot: kumpulan wajib semester 7 berjumlah 25 SKS sedangkan batas tetap 24. Sistem tidak memaksa beban berlebih atau mengganti Magang 15 menjadi 3 SKS.

Ekspor CSV dan halaman detail/cetak menyimpan gambaran hasil ketika dibuat, bukan menulis ulang riwayat bila nama mata kuliah kemudian berubah. Cetak membuka rincian semester sebelum mencetak. Dokumen selalu diberi keterangan bukan KRS final.

## 4. Review Dosen PA

Mahasiswa memilih **Ajukan ke Dosen PA**. PA masuk melalui akun dosen dan membuka antrean persetujuan pada beranda. PA memeriksa roadmap, peringatan, asumsi, dan penawaran sekarang, lalu menyetujui atau mengembalikan. Penolakan wajib disertai catatan.

| Status roadmap | Tindakan yang tersedia |
|---|---|
| Draft | Tinjau, ajukan, atau buat simulasi baru. |
| Menunggu review | Rencana terkunci; mahasiswa dapat menarik pengajuan. |
| Dikembalikan | Baca catatan, sesuaikan rencana, lalu ajukan kembali. |
| Disetujui | Gunakan roadmap terbaru yang masih sesuai untuk menyiapkan KRS. |
| Data berubah | Buat roadmap baru. Riwayat lama tetap tersimpan. |

Perubahan kurikulum, nilai lulus, profil semester, batas target prodi, atau preferensi memengaruhi kesesuaian roadmap. Kelas yang berubah kapasitas/jadwal atau detailnya diperiksa lagi saat submit, persetujuan, dan penyalinan otomatis ke KRS. Sistem tidak diam-diam mengganti kelas yang sudah ditinjau pengguna.

## 5. Dari roadmap menuju KRS final

Setelah roadmap terbaru disetujui, mahasiswa menekan **Buat draft KRS dari roadmap**. Kelas rekomendasi semester aktif disalin secara tepat dan divalidasi ulang. Jika sudah ada draft berbeda, sistem tidak menimpanya; buka KRS untuk memeriksa pilihan. Pengulangan penyalinan draft yang sama aman.

Di halaman KRS tersedia **Pilih kelas rekomendasi**, **Kosongkan pilihan**, total SKS langsung, dan peringatan bentrok/duplikasi. Pemeriksaan JavaScript membantu pengguna, tetapi server tetap memvalidasi semua aturan.

Draft belum mereservasi kuota. Mahasiswa memilih **Ajukan KRS ke Dosen PA**, kemudian PA menyetujui. KRS diajukan/final mereservasi kuota; jadwal dan peserta kelas mengikuti KRS final. Pengajuan yang masih menunggu bisa ditarik, sedangkan KRS final tidak dapat ditimpa oleh mahasiswa. PA dapat mereview KRS setelah jendela pengisian tutup selama semester tetap aktif dan syarat lain masih terpenuhi.

## Admin: mengaktifkan kurikulum 2026

Backup dan migrasikan aplikasi terlebih dahulu. Buka **Kurikulum 2026**, pilih program studi Sistem Informasi, baca konsekuensi impor, centang konfirmasi, lalu impor. Pengulangan tidak menggandakan entri. Konflik kode atau metadata dibatalkan dalam transaksi, bukan ditimpa.

Pada master mahasiswa, tetapkan tahun kurikulum `2026` hanya untuk mahasiswa yang telah diverifikasi. Migrasi tidak mengubah tahun mahasiswa lama secara otomatis. Nilai/transkrip lama tetap ada. Mahasiswa yang mempunyai KRS aktif submitted/approved tidak dapat dipindahkan melalui edit biasa. Tangani pergantian pada waktu/proses akademik yang sah bersama PA; jangan menghapus rekam akademik.

Lengkapi dosen PA, kelas, kuota, jadwal, semester aktif/jendela KRS, prasyarat resmi, serta target SKS prodi. Admin dapat mengubah data kurikulum dan mata kuliah melalui master umum untuk kebutuhan simulasi. Perubahan tersebut berdampak pada tampilan transkrip, roadmap, dan data historis yang memakai mata kuliah tersebut. Perubahan prasyarat harus tetap bebas siklus. Jadwal kelas dapat diedit meskipun sudah dipakai KRS; penghapusan kelas menggunakan arsip lunak agar riwayat KRS dan presensi tetap dapat dibaca. Admin dapat memulihkan kelas yang diarsipkan selama tidak menimbulkan bentrok atau duplikasi.


## Kriteria Sempro dan Tugas Akhir

- Seminar Proposal hanya dapat dipilih atau dimulai jika mahasiswa sudah berada minimal semester 7 dan telah lulus minimal 120 SKS.
- Mata kuliah Skripsi/Tugas Akhir 6 SKS hanya dapat dipilih atau dimulai jika SKS lulus saat ini ditambah SKS mata kuliah Tugas Akhir mencapai minimal 144 SKS. Dengan demikian, 138 SKS lulus + 6 SKS Skripsi = 144 SKS memenuhi syarat.
- SKS dihitung dari nilai yang sudah dipublikasikan dan lulus dalam kurikulum aktif. Mata kuliah yang belum lulus tidak dihitung.
- Kriteria diterapkan pada rekomendasi Planner, validasi KRS, dan perubahan tahap skripsi. Jika belum memenuhi, sistem menampilkan alasan dan tidak menjadwalkan mata kuliah milestone tersebut.

## Standar konversi magang

Admin mengelola **Standar Konversi Magang** pada menu Master Data. Setiap mata kuliah tujuan memiliki SKS yang diakui, kompetensi/hasil belajar, kriteria konversi, dan bukti yang wajib diserahkan. SKS yang diakui tidak boleh melebihi SKS mata kuliah tujuan. Mahasiswa hanya melihat aturan aktif untuk mata kuliah dalam kurikulumnya; mahasiswa tidak dapat menambah atau mengubah pemetaan. Pemetaan aktual harus diisi berdasarkan keputusan program studi, bukan ditebak oleh aplikasi.

## Yang berasal dari PDF dan yang bukan

Sumber: **Ekivalensi 20230803013.pdf**, 12 halaman. Katalog memiliki 69 entri: semester 1 sampai 8 masing-masing 12, 7, 7, 7, 11, 14, 10, dan 1. Jumlah SKS katalog bruto 214 mencakup semua pilihan dan enam Agama; **bukan** minimum kelulusan. Nama dan ejaan mengikuti sumber, termasuk Business Intelegence, Entreprise, dan Blockhain.

Kode/nama/SKS/sifat/semester dipertahankan dari sumber, termasuk Data Mining CSF517 pada semester 6, Magang 15 SKS pada halaman 11, dan Skripsi 6 SKS pada halaman 12. Angka 0 SKS diakui dalam PDF tidak diimpor sebagai nilai mahasiswa.

PDF tidak menetapkan prasyarat resmi, aturan peminatan/kuota pilihan, minimum kelulusan, aturan satu-dari-enam Agama, pemetaan ekivalensi, atau jadwal kelas. Karena itu:

- Satu Agama adalah asumsi operasional simulasi yang terlihat jelas, bukan kutipan aturan PDF.
- Target 144 SKS pada demo berasal dari konfigurasi prodi, bukan dari PDF.
- Prasyarat hanya dipakai bila diinput admin; kosong bukan berarti resmi bebas prasyarat.
- Penawaran mendatang mengikuti asumsi paritas ganjil/genap dan belum menjamin kelas dibuka.

Pemetaan ekivalensi otomatis tidak ditambahkan tanpa data padanan terverifikasi. Jangan menggunakan planner sebagai pengganti keputusan prodi.

## Bila ada kendala

| Pesan/kondisi | Langkah berikutnya |
|---|---|
| Kurikulum belum tersedia | Admin mengimpor/melengkapi tahun yang sesuai dengan profil. |
| Tidak ada rekomendasi semester aktif | Periksa kelas, kelulusan, prasyarat historis, kapasitas, dan jadwal. Simulasi mendatang masih mungkin dibuat. |
| PA belum ditetapkan | Admin mengisi dosen PA sebelum pengajuan. |
| Data/ketersediaan kelas berubah | Buat ulang roadmap; tarik yang masih pending lebih dahulu. |
| Target belum tercapai | Baca mata kuliah belum terjadwal dan alasan, jangan hanya melihat jumlah SKS. |
| Draft KRS berbeda | Periksa draft yang sudah ada; sistem sengaja tidak menimpanya. |
| Ekivalensi perlu diverifikasi | Hubungi prodi untuk padanan resmi; tidak ada pengakuan nilai otomatis berdasarkan kemiripan nama. |

Petunjuk instalasi terdapat di README.md; bukti QA dan pengujian staging yang belum dilakukan terdapat di PENGUJIAN.md.
