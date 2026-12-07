<?php
namespace App\Services;

use App\Models\{Kurikulum, Mahasiswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class CurriculumService
{
    public function query(Mahasiswa $m): Builder
    {
        return Kurikulum::where('prodi_id',$m->prodi_id)->where('tahun',(int)$m->kurikulum_tahun);
    }

    public function normalizePreferences(Mahasiswa $m, array $input, array $passed): array
    {
        $previous=$m->planner_preferences ?? [];
        $limit = min(24, (int) config('academic.max_sks_per_semester', 24));
        $respect=$input['respect_recommended'] ?? $previous['respect_recommended'] ?? ($m->kurikulum_tahun===2026);
        if (!in_array($respect,[true,false,0,1,'0','1'],true)) throw ValidationException::withMessages(['respect_recommended'=>'Pilihan semester anjuran tidak valid.']);
        $rows=$this->query($m)->with('mataKuliah')->get();
        if ($rows->isEmpty()) throw ValidationException::withMessages(['roadmap'=>'Kurikulum mahasiswa belum tersedia. Minta admin mengimpor atau melengkapi kurikulum yang sesuai.']);
        $group=$rows->where('choice_group','agama')->pluck('mata_kuliah_id')->all();
        $religion=$input['religion_course_id'] ?? $previous['religion_course_id'] ?? null;
        $passedGroup=array_values(array_intersect($group,$passed));
        if (!$religion && $passedGroup) $religion=$passedGroup[0];
        if ($group && (!is_scalar($religion) || filter_var($religion,FILTER_VALIDATE_INT)===false || !in_array((int)$religion,$group,true))) {
            throw ValidationException::withMessages(['religion_course_id'=>'Pilih satu mata kuliah Pendidikan Agama untuk simulasi, lalu konfirmasikan dengan Dosen PA.']);
        }
        if ($passedGroup && !in_array((int)$religion,$passedGroup,true)) {
            throw ValidationException::withMessages(['religion_course_id'=>'Gunakan mata kuliah Agama yang sudah lulus. Perubahan pengakuan mata kuliah perlu diverifikasi program studi.']);
        }
        $electives=$input['elective_ids'] ?? $previous['elective_ids'] ?? [];
        if (!is_array($electives) || count($electives)>100) throw ValidationException::withMessages(['elective_ids'=>'Daftar mata kuliah pilihan tidak valid.']);
        foreach ($electives as $id) if (!is_scalar($id) || filter_var($id,FILTER_VALIDATE_INT)===false) throw ValidationException::withMessages(['elective_ids'=>'ID mata kuliah pilihan tidak valid.']);
        $electives=array_map('intval',$electives);
        $allowed=$rows->where('status_wajib',false)->pluck('mata_kuliah_id')->all();
        if (count($electives)!==count(array_unique($electives)) || array_diff($electives,$allowed)) {
            throw ValidationException::withMessages(['elective_ids'=>'Pilih mata kuliah pilihan tanpa duplikasi, hanya dari kurikulum aktif Anda.']);
        }
        sort($electives);
        return ['future_limit'=>(int)$limit,'respect_recommended'=>(bool)$respect,'religion_course_id'=>$group?(int)$religion:null,'elective_ids'=>$electives];
    }

    /** One explicit religion choice in the simulation; raw catalog still retains all source rows. */
    public function effectiveRows(Mahasiswa $m, ?array $preferences=null): Collection
    {
        $preferences ??= $m->planner_preferences ?? [];
        return $this->query($m)->with('mataKuliah.prasyarat')->orderBy('semester')->orderBy('mata_kuliah_id')->get()
            ->filter(fn($row)=>$row->choice_group!=='agama' || $row->mata_kuliah_id===($preferences['religion_course_id']??null))->values();
    }

    public function assumptions(Mahasiswa $m, array $preferences): array
    {
        $items=[
            'Batas pengambilan setiap semester maksimal 24 SKS. Planner dan KRS memakai batas yang sama.',
            'Mata kuliah wajib dan mata kuliah pilihan yang dipilih diprioritaskan berdasarkan prasyarat, semester anjuran, dan kesiapan akademik.',
            'Penawaran mendatang diasumsikan mengikuti ganjil/genap semester kurikulum. Jadwal, kuota, dan kelulusan mendatang belum pasti.',
        ];
        if ($m->kurikulum_tahun===2026) {
            $items[]='PDF memuat kode, nama, SKS, sifat, dan semester. PDF tidak memuat prasyarat resmi, aturan peminatan, atau pemetaan ekivalensi.';
            $items[]='Satu Pendidikan Agama dipakai sebagai alternatif simulasi. Aturan kelompok ini belum dijelaskan PDF dan harus dikonfirmasi kepada program studi.';
            $items[]='Hanya mata kuliah pilihan yang Anda pilih (atau prasyarat wajib yang diatur admin) dimasukkan. Semua mata kuliah pilihan tidak otomatis menjadi kewajiban.';
            $items[]='Prasyarat hanya diperiksa bila sudah diinput admin. Tidak adanya data prasyarat bukan bukti bahwa mata kuliah bebas prasyarat.';
        }
        $items[]=$preferences['respect_recommended']?'Simulasi tidak mempercepat mata kuliah sebelum semester anjuran.':'Percepatan sebelum semester anjuran diizinkan dalam simulasi; perlu persetujuan PA.';
        return $items;
    }
}
