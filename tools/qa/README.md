# Reproduksi QA Smart Study Planner 2026

Alat ini hanya untuk salinan proyek dan database sekali pakai. Pengujian native `php vendor/bin/phpunit` tetap menjadi gerbang staging. Adapter QA bukan pengganti driver produksi, bukan fitur aplikasi, dan tidak dimuat oleh `public/index.php`.

## 1. Suite aplikasi pada runtime terbatas

Memerlukan PHP dengan FFI dan library SQLite sistem `libsqlite3.so.0`. Jangan gunakan config cache.

```bash
SIAKAD_OFFLINE_QA=1 \
SIAKAD_QA_OUTPUT=/tmp/siakad-tests.json \
php -d ffi.enable=1 tools/qa/offline/run-tests.php

# Filter satu class/metode (substring):
SIAKAD_OFFLINE_QA=1 php -d ffi.enable=1 tools/qa/offline/run-tests.php Planner2026WorkflowTest
```

Runner memakai database SQLite in-memory melalui adapter FFI, migrasi/seed langsung, dan assertion PHPUnit lewat reflection. Tidak semua fasilitas/lifecycle native PHPUnit didukung. Test dalam paket tidak memakai data provider atau ekspektasi exception tersembunyi yang memerlukan lifecycle runner lengkap. Perilaku locking MySQL tidak dibuktikan.

## 2. Server HTTP terisolasi

`runtime.php` secara eksplisit mengarahkan database, sesi, cache, view terkompilasi, log, dan APP_KEY QA ke lokasi tersendiri. Ia tidak mengedit `.env`. Server menggunakan Laravel `APP_ENV=local`, sehingga CSRF aktif. Jangan membuka server QA ke internet.

```bash
# POSIX shell, dari folder siakad. Path ini hanya untuk data uji.
export SIAKAD_OFFLINE_QA=1
export SIAKAD_QA_DIR=/tmp/siakad-planner-qa
export SIAKAD_BASE_URL=http://127.0.0.1:8765

# MENGHAPUS hanya database planner_qa.sqlite di direktori QA yang ditetapkan.
php -d ffi.enable=1 tools/qa/offline/setup-demo.php --reset
php -d ffi.enable=1 -S 127.0.0.1:8765 -t public tools/qa/offline/server.php
```

Terminal kedua, setelah memasang dependensi Python dari `requirements.txt`:

```bash
python tools/qa/planner-http.py \
  --base http://127.0.0.1:8765 \
  --out /tmp/siakad-http
```

Script hanya menerima localhost. Ia menggunakan demo baru dengan password default `DemoSiakad2026!`, membuat roadmap, mengajukan/menyetujui, menyalin/menyetujui KRS, menguji akses lintas peran, serta mengekspor CSV. Ini perubahan data nyata pada database uji. Reset database uji sebelum pengulangan. Jangan arahkan ke instalasi yang mempunyai data untuk dipertahankan.

Untuk native PDO, jalankan server Laravel normal pada salinan yang memakai database demo baru dan password default, lalu gunakan script HTTP yang sama. Hasil native belum diperoleh pada lingkungan pengerjaan ini.

## 3. Tampilan/DOM terpisah

```bash
python tools/qa/planner-dom.py \
  --fixtures /tmp/siakad-http \
  --out /tmp/siakad-dom \
  --chromium /usr/bin/chromium
```

Sesuaikan path Chromium dengan instalasi lokal. Script memuat HTML hasil HTTP yang sudah disanitasi, memasukkan aset lokal, dan memblokir semua jaringan browser. Tidak ada navigasi atau submit server lewat browser; pemeriksaan ini bukan end-to-end. Navigasi browser lokal terblokir oleh kebijakan lingkungan saat pengerjaan, dan pembatasan tidak diubah.

HTML keluaran tetap mengandung data demo meskipun token CSRF disamarkan. Jangan menaruh direktori keluaran di `public/`; hapus sesudah pemeriksaan. Screenshot dan ringkasan yang aman terdapat dalam `docs/qa-2026/`.

## 4. Verifikasi sumber PDF

Memerlukan PyMuPDF terpasang. PDF asli tetap milik pengguna dan tidak perlu diimpor ke database.

```bash
python tools/qa/verify-curriculum.py '/path/Ekivalensi 20230803013.pdf' \
  --out /tmp/source-verification.json
```

Alat membandingkan seluruh baris transkripsi beserta semester/halaman dan hash PDF, menggunakan teks tertanam, bukan OCR. Pemeriksaan posisi semester tidak menebak dari kode mata kuliah.

## 5. Batas hasil

Hasil akhir hanya menyatakan pemeriksaan yang benar-benar dijalankan. PHPUnit native, browser end-to-end, MySQL concurrency, SMTP, HTTPS, backup-restore, clean dependency build, dan audit dependency masih harus dijalankan di staging. Jangan mengubah bootstrap produksi agar memakai FFI QA.
