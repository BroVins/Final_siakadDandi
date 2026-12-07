<?php
namespace Tests\Feature;
use App\Models\{User,Mahasiswa,MataKuliah,Kurikulum,Krs,Nilai,Roadmap,Kelas};
use App\Services\{AcademicService,PlannerService,Curriculum2026Importer};
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Planner2026WorkflowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {parent::setUp();$this->seed(DemoSeeder::class);}
    private function user(string $role='mahasiswa'): User {return User::where('email',$role.'@siakad.test')->firstOrFail();}
    private function student(): Mahasiswa {return $this->user()->mahasiswa;}
    private function prefs(): array {return ['future_limit'=>24,'respect_recommended'=>true,'elective_ids'=>[MataKuliah::where('kode','CBI501')->firstOrFail()->id]];}
    private function plan(int $target=10): Roadmap {return app(PlannerService::class)->generate($this->student(),$target,$this->prefs());}
    public function test_fresh_demo_uses_real_catalog_but_only_synthetic_published_grades(): void
    {
        $this->assertSame(2026,$this->student()->kurikulum_tahun);
        $this->assertSame(69,Kurikulum::count());
        $this->assertSame(80,app(AcademicService::class)->summary($this->student())['sks']);
        $this->assertSame(28,Nilai::count());
        $this->assertFalse(Mahasiswa::where('nim','20230803013')->exists());
    }
    public function test_every_catalog_row_matches_the_pdf_transcription(): void
    {
        foreach(app(Curriculum2026Importer::class)->catalog()['courses'] as $row){
            $c=MataKuliah::where('kode',$row['kode'])->firstOrFail();
            $this->assertSame($row['nama'],$c->nama);$this->assertSame($row['sks'],$c->sks);
            $k=Kurikulum::where('mata_kuliah_id',$c->id)->firstOrFail();
            $this->assertSame($row['semester'],$k->semester);$this->assertSame($row['source_page'],$k->source_page);
            $this->assertSame($row['sifat']==='Wajib',$k->status_wajib);
        }
    }
    public function test_target_eight_reports_unplaced_internship_without_exceeding_limits(): void
    {
        $r=$this->plan(8);
        $this->assertFalse($r->metrics['feasible']);
        $this->assertContains('CSF702',array_column($r->metrics['unresolved'],'kode'));
        foreach($r->metrics['semesters'] as $semester)$this->assertLessThanOrEqual($semester['limit'],$semester['credits']);
    }
    public function test_target_ten_with_one_elective_reaches_configured_credit_goal(): void
    {
        $r=$this->plan();
        $this->assertTrue($r->metrics['feasible']);
        $this->assertSame(144,$r->metrics['projected_credits']);
        $this->assertSame(0,$r->metrics['credit_gap']);
        $this->assertSame(1,$r->details()->whereHas('mataKuliah',fn($q)=>$q->where('jenis','pilihan'))->count());
    }
    public function test_no_elective_is_invented_to_hide_a_credit_shortfall(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),10,['future_limit'=>24,'elective_ids'=>[]]);
        $this->assertSame(3,$r->metrics['credit_gap']);
        $this->assertFalse($r->metrics['feasible']);
        $this->assertSame(0,$r->details()->whereHas('mataKuliah',fn($q)=>$q->where('jenis','pilihan'))->count());
    }
    public function test_new_student_must_explicitly_choose_a_religion_course(): void
    {
        $this->actingAs($this->user('nadia'))->post('/planner',['target_lulus'=>10,'future_limit'=>24,'preferences_submitted'=>1])->assertSessionHasErrors('religion_course_id');
        $this->assertSame(0,Roadmap::count());
    }
    public function test_new_student_receives_seven_current_courses_and_exactly_one_religion(): void
    {
        $m=$this->user('nadia')->mahasiswa;
        $r=app(PlannerService::class)->generate($m,10,['religion_course_id'=>MataKuliah::where('kode','MKU104')->firstOrFail()->id,'future_limit'=>24]);
        $current=$r->details()->where('semester_target',1)->with('mataKuliah')->get();
        $this->assertSame(7,$current->count());$this->assertSame(19,$current->sum(fn($d)=>$d->mataKuliah->sks));
        $this->assertSame(['MKU104'],$current->pluck('mataKuliah.kode')->filter(fn($code)=>in_array($code,config('academic.religion_alternatives'),true))->values()->all());
    }
    public function test_full_2026_roadmap_review_draft_submit_final_workflow(): void
    {
        $r=$this->plan();
        $this->actingAs($this->user())->post('/planner/'.$r->id.'/submit')->assertSessionHasNoErrors();
        $this->actingAs($this->user('dosen'))->post('/roadmap/'.$r->id.'/review',['status'=>'approved'])->assertSessionHasNoErrors();
        $this->actingAs($this->user())->post('/planner/'.$r->id.'/krs-draft')->assertSessionHasNoErrors();
        $term=app(AcademicService::class)->activeTerm();$k=Krs::where('mahasiswa_id',$this->student()->id)->where('semester_akademik_id',$term->id)->firstOrFail();
        $this->post('/krs',['kelas_ids'=>$k->details()->pluck('kelas_id')->all(),'action'=>'submit'])->assertSessionHasNoErrors();
        $this->actingAs($this->user('dosen'))->post('/krs/'.$k->id.'/review',['status'=>'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved',$k->fresh()->status);
        $this->actingAs($this->user())->get('/jadwal')->assertOk()->assertSee('E-Business');
    }
    public function test_second_religion_class_cannot_be_added_to_krs(): void
    {
        $m=$this->user('nadia')->mahasiswa;
        app(PlannerService::class)->generate($m,10,['religion_course_id'=>MataKuliah::where('kode','MKU104')->firstOrFail()->id]);
        $term=app(AcademicService::class)->activeTerm();
        $ids=Kelas::where('semester_akademik_id',$term->id)->whereIn('mata_kuliah_id',MataKuliah::whereIn('kode',['MKU104','MKU105'])->pluck('id'))->pluck('id')->all();
        $this->actingAs($this->user('nadia'))->post('/krs',['kelas_ids'=>$ids,'action'=>'draft'])->assertSessionHasErrors('krs');
    }
    public function test_multiple_passed_religion_alternatives_do_not_inflate_credits(): void
    {
        $m=$this->student();$term=$m->nilai()->first()->semester_akademik_id;
        Nilai::create(['mahasiswa_id'=>$m->id,'mata_kuliah_id'=>MataKuliah::where('kode','MKU103')->value('id'),'semester_akademik_id'=>$term,'nilai'=>90,'grade'=>'A','bobot'=>4,'published'=>true]);
        $summary=app(AcademicService::class)->summary($m);
        $this->assertSame(80,$summary['sks']);$this->assertSame(2,$summary['religion_passed_count']);
    }
    public function test_conflicting_source_code_does_not_get_silently_overwritten(): void
    {
        MataKuliah::where('kode','CSF702')->update(['sks'=>3]);
        try{app(Curriculum2026Importer::class)->import($this->student()->prodi);$this->fail('Conflicting credit value overwritten.');}
        catch(ValidationException $e){$this->assertArrayHasKey('catalog',$e->errors());}
        $this->assertSame(3,MataKuliah::where('kode','CSF702')->value('sks'));
        $this->assertSame(69,Kurikulum::count());
    }
    public function test_pa_rejection_requires_note_and_student_can_withdraw_submission(): void
    {
        $r=$this->plan();$this->actingAs($this->user())->post('/planner/'.$r->id.'/submit')->assertSessionHasNoErrors();
        $this->actingAs($this->user('dosen'))->post('/roadmap/'.$r->id.'/review',['status'=>'rejected'])->assertSessionHasErrors('catatan');
        $this->actingAs($this->user())->post('/planner/'.$r->id.'/withdraw')->assertSessionHasNoErrors();
        $this->assertSame('draft',$r->fresh()->status);
    }
    public function test_current_recommendations_never_repeat_passed_courses(): void
    {
        $r=$this->plan();$passed=app(AcademicService::class)->passedIds($this->student());
        $this->assertSame([],array_values(array_intersect($passed,$r->details()->pluck('mata_kuliah_id')->all())));
        $this->assertSame($r->details()->count(),$r->details()->distinct()->count('mata_kuliah_id'));
    }
    public function test_all_student_pages_render_with_versioned_curriculum(): void
    {
        $this->plan();
        foreach(['/dashboard','/planner','/krs','/nilai','/jadwal','/biodata','/skripsi','/pembayaran'] as $path)$this->actingAs($this->user())->get($path)->assertOk();
        $this->actingAs($this->user('admin'))->get('/kurikulum-2026')->assertOk()->assertSee('69');
    }

    public function test_invalid_target_preserves_electives_without_crashing_the_return_page(): void
    {
        $id=MataKuliah::where('kode','CBI501')->value('id');
        $this->actingAs($this->user())->from('/planner')->post('/planner',[
            'target_lulus'=>0,'future_limit'=>24,'elective_ids'=>[$id],'preferences_submitted'=>1,
        ])->assertSessionHasErrors('target_lulus');
        $this->assertSame([$id],session()->getOldInput('elective_ids'));
        $this->get('/planner')->assertOk()->assertSee('Data belum dapat disimpan.');
    }
    public function test_malformed_elective_input_returns_a_usable_validation_page(): void
    {
        $this->actingAs($this->user())->from('/planner')->post('/planner',[
            'target_lulus'=>10,'elective_ids'=>'invalid','preferences_submitted'=>1,
        ])->assertSessionHasErrors('elective_ids');
        $this->get('/planner')->assertOk();
    }
}
