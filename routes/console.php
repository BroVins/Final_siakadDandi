<?php

use App\Services\ReadinessService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('siakad:check {--production : Terapkan persyaratan produksi} {--json : Keluaran JSON tanpa rahasia}', function () {
    $checks = app(ReadinessService::class)->inspect($this->option('production') || app()->environment('production'));
    if ($this->option('json')) {
        $this->line(json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    } else {
        foreach ($checks as $check) $this->line(strtoupper($check['status']).' ['.$check['code'].'] '.$check['message']);
    }
    return collect($checks)->contains('status', 'fail') ? 1 : 0;
})->purpose('Memeriksa runtime, database, aset, akun, dan konfigurasi deployment tanpa mengubah data.');

Artisan::command('siakad:curriculum-2026 {prodi : ID program studi Sistem Informasi}', function () {
    $program=\App\Models\ProgramStudi::find($this->argument('prodi'));
    if(!$program){$this->error('Program studi tidak ditemukan.');return 1;}
    try {
        $result=app(\App\Services\Curriculum2026Importer::class)->import($program);
        $this->info($result['created'].' entri baru; '.$result['total'].' entri katalog 2026. Profil mahasiswa dan nilai tidak diubah.');
        return 0;
    } catch(\Illuminate\Validation\ValidationException $e) {
        foreach($e->errors() as $messages)foreach($messages as $message)$this->error($message);
        return 1;
    }
})->purpose('Mengimpor katalog SI 2026 dari transkripsi PDF tanpa mengubah riwayat akademik.');
