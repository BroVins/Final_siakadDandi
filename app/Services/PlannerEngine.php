<?php
namespace App\Services;

/** Deterministic heuristic with explicit diagnostics. A simulation, not a graduation guarantee. */
class PlannerEngine
{
    public function plan(
        array $courses, array $passed, int $earned, int $requiredCredits, int $start, int $target,
        int $currentLimit, int $futureLimit, string $period, array $offered,
        ?array $fixedCurrent=null, ?array $classOptions=null, ?array $priorPassed=null, array $preferences=[],
    ): array {
        if ($start<1 || $target<$start || $target>20 || $currentLimit<0 || $futureLimit<0 || $currentLimit>24 || $futureLimit>24 || !in_array($period,['ganjil','genap'],true)) {
            throw new \InvalidArgumentException('Parameter rentang semester, batas SKS, atau periode tidak valid.');
        }
        $known=array_fill_keys($passed,true); $priorPassed ??= $passed;
        $remaining=[]; $details=[]; $warnings=[]; $lookup=[]; $semesters=[];
        foreach ($courses as $course) {
            if (isset($lookup[$course['id']]) || $course['sks']<1 || $course['semester']<1) throw new \InvalidArgumentException('Data mata kuliah tidak valid atau duplikat.');
            $lookup[$course['id']]=$course;
            if (!isset($known[$course['id']])) $remaining[$course['id']]=$course;
        }
        $needed=[]; $visited=[];
        $visit=function ($id) use (&$visit,&$needed,&$visited,$lookup,$known,&$warnings): void {
            if (isset($known[$id]) || ($visited[$id]??0)===2) return;
            if (($visited[$id]??0)===1) { $warnings[]='Siklus prasyarat terdeteksi. Minta admin memeriksa kurikulum.'; return; }
            $course=$lookup[$id]??null;
            if (!$course) { $warnings[]='Prasyarat tidak ada pada kurikulum program studi. Minta admin melengkapinya.'; return; }
            $needed[$id]=true; $visited[$id]=1;
            foreach ($course['prerequisites'] as $prerequisite) $visit($prerequisite);
            $visited[$id]=2;
        };
        foreach ($courses as $course) if ($course['required'] || ($course['selected']??false)) $visit($course['id']);
        $startParity=$period==='ganjil'?1:0;
        for ($semester=$start;$semester<=$target;$semester++) {
            $limit=$semester===$start?$currentLimit:$futureLimit; $capacity=$limit;
            $available=array_values(array_filter($remaining,function ($course) use ($known,$priorPassed,$semester,$start,$startParity,$offered,$fixedCurrent,$preferences) {
                $prerequisiteCredits=$semester===$start?$priorPassed:array_keys($known);
                if (array_diff($course['prerequisites'],$prerequisiteCredits)) return false;
                $fixed=$semester===$start && $fixedCurrent!==null && in_array($course['id'],$fixedCurrent,true);
                if (!$fixed && !($course['eligible'] ?? true)) return false;
                if (!$fixed && ($preferences['respect_recommended']??false) && $course['semester']>$semester) return false;
                if ($semester===$start) return in_array($course['id'],$offered,true) && ($fixedCurrent===null || $fixed);
                return ($course['semester']%2)===(($startParity+$semester-$start)%2);
            }));
            usort($available,fn($a,$b)=>[isset($needed[$a['id']])?0:1,$a['semester'],$a['id']]<=>[isset($needed[$b['id']])?0:1,$b['semester'],$b['id']]);
            $selected=[]; $indexes=[]; $assignment=[];
            foreach ($available as $course) {
                $fixed=$semester===$start && $fixedCurrent!==null && in_array($course['id'],$fixedCurrent,true);
                // Reserve the credit contribution of all remaining required / explicitly selected courses.
                $essentialCredits=array_sum(array_map(fn($c)=>isset($needed[$c['id']])?$c['sks']:0,$remaining));
                if (!$fixed && !isset($needed[$course['id']]) && ($earned+$essentialCredits >= $requiredCredits || !($preferences['fill_electives']??true))) continue;
                if ($course['sks']>$capacity) continue;
                if ($semester===$start && $classOptions!==null) {
                    $candidate=Timetable::choose([...$selected,$course['id']],$classOptions);
                    if ($candidate===null) {
                        $warnings[]='Sebagian mata kuliah tidak dapat ditempatkan pada semester aktif karena kuota atau bentrok jadwal. Periksa rekomendasi semester berikutnya.';
                        continue;
                    }
                    $assignment=$candidate;
                }
                $indexes[$course['id']]=count($details);
                $details[]=[
                    'mata_kuliah_id'=>$course['id'],'semester_target'=>$semester,
                    'prioritas'=>isset($needed[$course['id']])?1:2,
                    'alasan'=>$fixed?'Mengikuti KRS yang sudah diajukan/final':($course['required']?'Mata kuliah wajib; memenuhi prasyarat yang tercatat':(($course['selected']??false)?'Mata kuliah pilihan yang Anda pilih':(isset($needed[$course['id']])?'Prasyarat untuk mata kuliah wajib/pilihan terpilih':'Pilihan untuk memenuhi target SKS'))),
                ];
                $selected[]=$course['id']; $capacity-=$course['sks']; $earned+=$course['sks']; unset($remaining[$course['id']]);
            }
            foreach ($assignment as $courseId=>$classId) $details[$indexes[$courseId]]['kelas_id']=$classId;
            foreach ($selected as $id) $known[$id]=true;
            $semesters[$semester]=['credits'=>$limit-$capacity,'limit'=>$limit,'course_count'=>count($selected),'current'=>$semester===$start,'period'=>(($startParity+$semester-$start)%2)?'ganjil':'genap'];
        }
        $unresolved=[];
        foreach ($remaining as $course) {
            if (!isset($needed[$course['id']])) continue;
            $code='horizon'; $reason='Belum mendapat slot dalam target semester. Perpanjang target atau tinjau penawaran bersama PA.';
            if (!($course['eligible'] ?? true)) { $code='eligibility';$reason=$course['eligibility_reason']??'Persyaratan akademik untuk mata kuliah ini belum terpenuhi.'; }
            elseif (array_diff($course['prerequisites'],array_keys($known))) { $code='prerequisite';$reason='Prasyarat belum terpenuhi atau tidak tersedia dalam kurikulum.'; }
            elseif ($course['sks']>max($currentLimit,$futureLimit)) { $code='capacity';$reason='SKS mata kuliah melebihi batas beban simulasi. Periksa batas SKS bersama PA.'; }
            elseif (($preferences['respect_recommended']??false) && $course['semester']>$target) { $code='recommended_semester';$reason='Semester anjuran berada setelah target yang dipilih.'; }
            elseif ($start===$target && !in_array($course['id'],$offered,true)) { $code='not_offered';$reason='Belum ada kelas tersedia pada semester aktif (belum dibuka atau penuh).'; }
            $unresolved[]=['id'=>$course['id'],'kode'=>$course['kode'],'sks'=>$course['sks'],'reason_code'=>$code,'reason'=>$reason];
        }
        if ($unresolved) $warnings[]='Masih ada '.count($unresolved).' mata kuliah wajib/pilihan terpilih/prasyarat yang belum terjadwal: '.implode(', ',array_column($unresolved,'kode')).'.';
        $gap=max(0,$requiredCredits-$earned);
        if ($gap) $warnings[]='Target belum tercapai: kekurangan '.$gap.' SKS. Tinjau mata kuliah pilihan, target semester, dan penawaran bersama PA.';
        return ['details'=>$details,'warnings'=>array_values(array_unique($warnings)),'projected_credits'=>$earned,'feasible'=>!$unresolved && !$gap,'credit_gap'=>$gap,'unresolved'=>$unresolved,'semesters'=>$semesters];
    }
}
