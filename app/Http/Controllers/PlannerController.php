<?php
namespace App\Http\Controllers;

use App\Models\{Roadmap,Krs,SemesterAkademik,MagangKonversi};
use App\Services\{AcademicService,PlannerService,CurriculumService,Curriculum2026Importer,KrsService,Access};
use Illuminate\Http\Request;

class PlannerController extends Controller
{
    public function index(Request $request, AcademicService $academic, PlannerService $planner, CurriculumService $curriculum)
    {
        $m=$request->user()->mahasiswa?->fresh();abort_unless($m,403,'Profil mahasiswa belum dibuat admin.');
        $term=$academic->activeTerm();
        $roadmap=Roadmap::where('mahasiswa_id',$m->id)->where('semester_akademik_id',$term->id)->with('details.mataKuliah','details.kelas','approvals.dosen')->latest('id')->first();
        $history=Roadmap::where('mahasiswa_id',$m->id)->latest('id')->paginate(10,['*'],'history_page');
        $catalog=$curriculum->query($m)->with('mataKuliah.prasyarat')->orderBy('semester')->orderBy('mata_kuliah_id')->get();
        $passed=$academic->passedIds($m);
        $religion=$catalog->where('choice_group','agama');
        $passedReligion=$religion->first(fn($k)=>in_array($k->mata_kuliah_id,$passed,true));
        $preferences=$m->planner_preferences??['future_limit'=>config('academic.max_sks_per_semester',24),'respect_recommended'=>$m->kurikulum_tahun===2026,'elective_ids'=>[],'religion_course_id'=>$passedReligion?->mata_kuliah_id];
        $krs=Krs::where('mahasiswa_id',$m->id)->where('semester_akademik_id',$term->id)->first();
        return view('planner.index',compact('m','term','roadmap','history','catalog','passed','religion','preferences','krs')+[
            'fresh'=>$roadmap?$planner->isFresh($roadmap,$m,$term):true,
            'summary'=>$academic->summary($m),'limit'=>$academic->limit($m,$term),
            'milestones'=>$academic->milestoneEligibility($m),'priorityMap'=>$academic->priorityMap($m),
            'internshipConversions'=>MagangKonversi::where('aktif',true)->whereIn('mata_kuliah_id',$catalog->pluck('mata_kuliah_id'))->with('mataKuliah')->orderBy('mata_kuliah_id')->get(),
            'offeredCount'=>count($planner->classOptions($m,$term)),'source'=>$m->kurikulum_tahun===2026?app(Curriculum2026Importer::class)->catalog():null,
        ]);
    }
    public function generate(Request $request, PlannerService $planner)
    {
        $data=$request->validate([
            'target_lulus'=>'required|integer|min:1|max:20',
            'religion_course_id'=>'nullable|integer','elective_ids'=>'nullable|array|max:100','elective_ids.*'=>'integer|distinct',
            'respect_recommended'=>'sometimes|boolean','preferences_submitted'=>'sometimes|accepted','request_key'=>'nullable|uuid',
        ]);
        $m=$request->user()->mahasiswa?->fresh();abort_unless($m,403);
        $preferences=array_intersect_key($data,array_flip(['future_limit','religion_course_id','elective_ids','respect_recommended']));
        if($request->boolean('preferences_submitted'))$preferences['elective_ids']=$data['elective_ids']??[];
        $planner->generate($m,(int)$data['target_lulus'],$preferences,$data['request_key']??null);
        return redirect(route('planner.index').'#roadmap-results')->with('success','Simulasi tersimpan. Tinjau beban SKS, kelas, dan peringatan sebelum mengajukan ke Dosen PA.');
    }
    public function submit(Request $request,Roadmap $roadmap,PlannerService $planner)
    {
        $planner->submit($request->user(),$roadmap);
        return back()->with('success','Roadmap dikirim ke Dosen PA. Pantau hasil review pada langkah 4.');
    }
    public function withdraw(Request $request,Roadmap $roadmap,PlannerService $planner)
    {
        $planner->withdraw($request->user(),$roadmap);
        return back()->with('success','Pengajuan ditarik. Anda dapat menyesuaikan preferensi dan membuat roadmap baru.');
    }
    public function show(Request $request,Roadmap $roadmap,PlannerService $planner)
    {
        Access::student($request->user(),$roadmap->mahasiswa);
        $roadmap->load('details.mataKuliah','details.kelas','approvals.dosen');
        $terms=SemesterAkademik::where('aktif',true)->limit(2)->get();
        $fresh=$terms->count()===1 && $planner->isFresh($roadmap,$roadmap->mahasiswa,$terms->first());
        return view('planner.review',compact('roadmap','fresh'));
    }
    public function review(Request $request,Roadmap $roadmap,PlannerService $planner)
    {
        Access::advise($request->user(),$roadmap->mahasiswa);
        $data=$request->validate(['status'=>'required|in:approved,rejected','catatan'=>'nullable|string|max:2000|required_if:status,rejected']);
        $planner->review($request->user(),$roadmap,$data['status'],$data['catatan']??null);
        return back()->with('success','Review roadmap disimpan.');
    }
    public function draftKrs(Request $request,Roadmap $roadmap,KrsService $service)
    {
        $service->fromRoadmap($request->user(),$roadmap);
        return redirect()->route('krs.index')->with('success','Draft KRS sesuai kelas roadmap sudah tersedia. Periksa kembali, lalu ajukan KRS ke Dosen PA. Kuota belum dipesan.');
    }
    public function export(Request $request,Roadmap $roadmap)
    {
        Access::student($request->user(),$roadmap->mahasiswa);
        $rows=$roadmap->plan_snapshot??$roadmap->details()->with('mataKuliah','kelas')->get()->map(fn($d)=>[
            'semester_target'=>$d->semester_target,'kode'=>$d->mataKuliah->kode,'nama'=>$d->mataKuliah->nama,'sks'=>$d->mataKuliah->sks,'alasan'=>$d->alasan,
            'class_label'=>$d->kelas?->nama,'class_day'=>$d->kelas?->hari,'class_start'=>$d->kelas?->mulai,'class_end'=>$d->kelas?->selesai,
        ])->all();
        return response()->streamDownload(function()use($roadmap,$rows){
            $f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");
            $write=function(array $cells)use($f){
                $safe=array_map(fn($v)=>preg_match('/^[=+@\-\t\r]/',(string)$v)?"'".$v:$v,$cells);
                fputcsv($f,$safe,',','"','');
            };
            $write(['Smart Study Planner','Simulasi studi, bukan KRS final atau jaminan kelulusan']);
            $write(['Roadmap',$roadmap->id,'Kurikulum',$roadmap->metrics['curriculum_year']??'Lama','Status',$roadmap->status]);
            $write(['Semester','Kode','Mata kuliah','SKS','Alasan','Kelas','Hari','Mulai','Selesai']);
            foreach($rows as $row)$write([$row['semester_target'],$row['kode'],$row['nama'],$row['sks'],$row['alasan'],$row['class_label']??'Belum ditawarkan',$row['class_day']??'',$row['class_start']??'',$row['class_end']??'']);
            foreach($roadmap->metrics['assumptions']??[] as $assumption)$write(['Asumsi',$assumption]);
            fclose($f);
        },'smart-study-planner-'.$roadmap->id.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
