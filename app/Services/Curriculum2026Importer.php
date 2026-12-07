<?php
namespace App\Services;

use App\Models\{Kurikulum, MataKuliah, ProgramStudi};
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Curriculum2026Importer
{
    public function catalog(): array
    {
        return json_decode(file_get_contents(database_path('data/kurikulum-si-2026.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Imports the catalog only. Never writes grades, prerequisites, classes, or equivalences. */
    public function import(ProgramStudi $program): array
    {
        if (mb_strtolower(trim($program->nama_prodi)) !== 'sistem informasi') {
            throw ValidationException::withMessages(['prodi_id'=>'Dokumen sumber hanya mencakup program studi Sistem Informasi.']);
        }
        return DB::transaction(function () use ($program) {
            ProgramStudi::lockForUpdate()->findOrFail($program->id);
            $source=$this->catalog(); $created=0;
            foreach ($source['courses'] as $row) {
                $course=MataKuliah::where('kode',$row['kode'])->first();
                if ($course && ($course->nama !== $row['nama'] || $course->sks !== $row['sks'] || $course->semester !== $row['semester'] || $course->jenis !== mb_strtolower($row['sifat']))) {
                    throw ValidationException::withMessages(['catalog'=>'Kode '.$row['kode'].' sudah ada dengan data berbeda. Tidak ada data ditimpa; periksa konflik bersama admin.']);
                }
                $course ??= MataKuliah::create(['kode'=>$row['kode'],'nama'=>$row['nama'],'sks'=>$row['sks'],'semester'=>$row['semester'],'jenis'=>mb_strtolower($row['sifat'])]);
                $entry=Kurikulum::firstOrCreate(['prodi_id'=>$program->id,'mata_kuliah_id'=>$course->id,'tahun'=>2026],[
                    'semester'=>$row['semester'],'status_wajib'=>$row['sifat']==='Wajib','source_page'=>$row['source_page'],
                    'source_label'=>$source['source_filename'],
                    // Explicit simulation policy, NOT an additional rule transcribed from the PDF.
                    'choice_group'=>in_array($row['kode'],config('academic.religion_alternatives'),true)?'agama':null,
                ]);
                if ($entry->semester !== $row['semester'] || $entry->status_wajib !== ($row['sifat']==='Wajib') || $entry->source_page !== $row['source_page'] || $entry->source_label !== $source['source_filename']) {
                    throw ValidationException::withMessages(['catalog'=>'Entri kurikulum '.$row['kode'].' berbeda dari dokumen sumber. Impor dibatalkan tanpa menimpa data; periksa bersama admin.']);
                }
                if ($entry->wasRecentlyCreated) $created++;
            }
            Audit::record('curriculum.2026.imported',$program,['created'=>$created,'source_sha256'=>$source['source_sha256']]);
            return ['created'=>$created,'total'=>count($source['courses'])];
        },3);
    }
}
