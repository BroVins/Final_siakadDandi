<?php
namespace Tests\Feature;

use App\Models\{Kurikulum, MataKuliah, Mahasiswa, ProgramStudi, Roadmap, Kelas, Krs};
use App\Services\{Curriculum2026Importer, CurriculumService, AcademicService, PlannerService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\AcademicFixtures;
use Tests\TestCase;

class Curriculum2026Test extends TestCase
{
    use RefreshDatabase, AcademicFixtures;

    private function import(): Mahasiswa
    {
        $m=$this->student();
        app(Curriculum2026Importer::class)->import($m->prodi);
        $m->update(['kurikulum_tahun'=>2026]);
        return $m->fresh();
    }
    private function pref(): array
    {
        return ['religion_course_id'=>MataKuliah::where('kode','MKU100')->value('id'),'future_limit'=>24,'respect_recommended'=>true,'elective_ids'=>[]];
    }
    public function test_import_preserves_all_sixty_nine_source_rows_and_special_credit_values(): void
    {
        $m=$this->import();
        $this->assertSame(69,Kurikulum::where('prodi_id',$m->prodi_id)->where('tahun',2026)->count());
        $this->assertSame(15,MataKuliah::where('kode','CSF702')->value('sks'));
        $this->assertSame(4,MataKuliah::where('kode','CIS701')->value('sks'));
        $this->assertSame(6,MataKuliah::where('kode','CSF801')->value('sks'));
        $this->assertSame('Business Intelegence',MataKuliah::where('kode','CBI501')->value('nama'));
    }
    public function test_import_is_idempotent_and_does_not_delete_legacy_curriculum(): void
    {
        $count=Kurikulum::count();$m=$this->import();
        app(Curriculum2026Importer::class)->import($m->prodi);
        $this->assertSame($count+69,Kurikulum::count());
    }
    public function test_import_does_not_fabricate_prerequisites_or_student_grades(): void
    {
        $before=$this->student()->nilai()->count();$m=$this->import();
        $this->assertSame($before,$m->nilai()->count());
        $this->assertSame(0,MataKuliah::where('kode','CSF801')->first()->prasyarat()->count());
        $this->assertSame(0,app(AcademicService::class)->summary($m)['sks']);
    }
    public function test_source_version_scopes_curriculum_separately_from_legacy(): void
    {
        $m=$this->import();
        $courses=app(CurriculumService::class)->query($m)->get();
        $this->assertCount(69,$courses);
        $this->assertTrue($courses->every(fn($k)=>$k->tahun===2026));
    }
    public function test_religion_choice_is_required_instead_of_scheduling_all_six(): void
    {
        $m=$this->import();
        try { app(PlannerService::class)->generate($m,10); $this->fail('Missing religion choice accepted.'); }
        catch(ValidationException $e) { $this->assertArrayHasKey('religion_course_id',$e->errors()); }
        $this->assertSame(0,Roadmap::count());
    }
    public function test_plan_contains_only_one_religion_course_and_no_implicit_elective(): void
    {
        $m=$this->import();$r=app(PlannerService::class)->generate($m,14,$this->pref());
        $codes=$r->details()->with('mataKuliah')->get()->pluck('mataKuliah.kode');
        $this->assertSame(['MKU100'],$codes->filter(fn($c)=>in_array($c,['MKU100','MKU101','MKU102','MKU103','MKU104','MKU105']))->values()->all());
        $this->assertFalse($r->details()->whereHas('mataKuliah',fn($q)=>$q->where('jenis','pilihan'))->exists());
        $this->assertSame(2026,$r->metrics['curriculum_year']);
        $this->assertNotEmpty($r->metrics['assumptions']);
    }
    public function test_elective_must_belong_to_active_curriculum_and_be_elective(): void
    {
        $m=$this->import();$prefs=$this->pref();$prefs['elective_ids']=[MataKuliah::where('kode','CSF101')->value('id')];
        try { app(PlannerService::class)->generate($m,10,$prefs);$this->fail('Required course accepted as elective.'); }
        catch(ValidationException $e) { $this->assertArrayHasKey('elective_ids',$e->errors()); }
    }
    public function test_fixed_request_key_is_idempotent_and_rejects_different_payload(): void
    {
        $m=$this->import();$key='a49fd5e0-5fc1-4a98-81f0-509f3f2c9860';
        $a=app(PlannerService::class)->generate($m,10,$this->pref(),$key);
        $b=app(PlannerService::class)->generate($m,10,$this->pref(),$key);
        $this->assertSame($a->id,$b->id);
        try { app(PlannerService::class)->generate($m,12,$this->pref(),$key);$this->fail('Conflicting retry accepted.'); }
        catch(ValidationException $e) {$this->assertArrayHasKey('roadmap',$e->errors());}
    }
    public function test_changing_curriculum_version_invalidates_old_plan(): void
    {
        $m=$this->student();$r=app(PlannerService::class)->generate($m,8);$m=$this->import();
        $this->assertFalse(app(PlannerService::class)->isFresh($r,$m,$this->term()));
    }
    public function test_master_allows_fifteen_credit_internship(): void
    {
        $this->actingAs($this->account('admin'))->post('/master/mata-kuliah',[
            'kode'=>'TEST15','nama'=>'Magang Uji','sks'=>15,'semester'=>7,'jenis'=>'wajib',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(15,MataKuliah::where('kode','TEST15')->value('sks'));
    }
    public function test_curriculum_page_contains_source_catalog_and_guided_flow(): void
    {
        $this->import();
        $this->actingAs($this->account())->get('/planner')->assertOk()->assertSee('Kurikulum 2026')->assertSee('Data akademik')->assertSee('Preferensi')->assertSee('CSF702')->assertSee('Magang');
    }
    public function test_only_admin_can_import_curriculum_through_web(): void
    {
        $this->actingAs($this->account())->post('/kurikulum-2026/import',['prodi_id'=>$this->student()->prodi_id])->assertForbidden();
        $this->actingAs($this->account('admin'))->post('/kurikulum-2026/import',['prodi_id'=>$this->student()->prodi_id,'confirm'=>1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(69,Kurikulum::where('tahun',2026)->count());
    }

    public function test_import_refuses_a_changed_source_curriculum_row(): void
    {
        $m=$this->import();
        $entry=Kurikulum::where('tahun',2026)->whereHas('mataKuliah',fn($q)=>$q->where('kode','CSF517'))->firstOrFail();
        $entry->update(['semester'=>5]);
        try {app(Curriculum2026Importer::class)->import($m->prodi);$this->fail('Source semester conflict was not reported.');}
        catch(ValidationException $e){$this->assertArrayHasKey('catalog',$e->errors());}
        $this->assertSame(5,$entry->fresh()->semester);
    }
    public function test_master_cannot_relabel_a_source_backed_course(): void
    {
        $this->import();$c=MataKuliah::where('kode','CSF702')->firstOrFail();
        $this->actingAs($this->account('admin'))->put('/master/mata-kuliah/'.$c->id,[
            'kode'=>$c->kode,'nama'=>'Magang diubah','sks'=>15,'semester'=>7,'jenis'=>'wajib',
        ])->assertSessionHasErrors('data');
        $this->assertSame('Magang',$c->fresh()->nama);
    }
    public function test_master_cannot_move_imported_course_to_another_semester(): void
    {
        $m=$this->import();$entry=Kurikulum::where('tahun',2026)->firstOrFail();
        $this->actingAs($this->account('admin'))->put('/master/kurikulum/'.$entry->id,[
            'prodi_id'=>$m->prodi_id,'mata_kuliah_id'=>$entry->mata_kuliah_id,'tahun'=>2026,
            'semester'=>8,'status_wajib'=>1,
        ])->assertSessionHasErrors('data');
        $this->assertSame(1,$entry->fresh()->semester);
    }
}
