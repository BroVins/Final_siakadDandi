<?php
namespace Tests\Feature;
use App\Models\{Kelas,Krs,Roadmap,MataKuliah,Dosen,User};
use App\Services\PlannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Notifications\StudyWorkflowNotification;
use Tests\Support\AcademicFixtures;
use Tests\TestCase;

class PlannerHandoffTest extends TestCase
{
    use RefreshDatabase, AcademicFixtures;
    public function test_roadmap_submission_notifies_only_the_assigned_pa(): void
    {
        Notification::fake();
        $roadmap = app(PlannerService::class)->generate($this->student(), 8);

        $this->actingAs($this->account())->post('/planner/'.$roadmap->id.'/submit')->assertSessionHasNoErrors();
        $this->assertNotNull($roadmap->fresh()->submitted_at);

        Notification::assertSentTo($this->account('dosen'), StudyWorkflowNotification::class, function ($notification) use ($roadmap) {
            return $notification->event === 'roadmap.submitted'
                && $notification->entityId === $roadmap->id
                && $notification->url === route('planner.show', $roadmap);
        });
        Notification::assertNotSentTo($this->account('nadia'), StudyWorkflowNotification::class);
    }

    public function test_roadmap_decision_notifies_the_student_with_the_review_result(): void
    {
        Notification::fake();
        $roadmap = app(PlannerService::class)->generate($this->student(), 8);
        $this->actingAs($this->account())->post('/planner/'.$roadmap->id.'/submit');

        $this->actingAs($this->account('dosen'))->post('/roadmap/'.$roadmap->id.'/review', [
            'status' => 'rejected', 'catatan' => 'Periksa kembali beban SKS semester aktif.',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->account(), StudyWorkflowNotification::class, function ($notification) use ($roadmap) {
            return $notification->event === 'roadmap.rejected'
                && $notification->entityId === $roadmap->id
                && str_contains($notification->message, 'beban SKS');
        });
    }

    public function test_krs_submission_and_final_decision_notify_the_correct_accounts(): void
    {
        Notification::fake();
        $krs = $this->submitKrs();

        Notification::assertSentTo($this->account('dosen'), StudyWorkflowNotification::class, function ($notification) use ($krs) {
            return $notification->event === 'krs.submitted' && $notification->entityId === $krs->id;
        });

        $this->actingAs($this->account('dosen'))->post('/krs/'.$krs->id.'/review', ['status' => 'approved'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->account(), StudyWorkflowNotification::class, function ($notification) use ($krs) {
            return $notification->event === 'krs.approved' && $notification->entityId === $krs->id;
        });
    }

    public function test_user_cannot_read_another_users_notification(): void
    {
        $notification = $this->account()->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => StudyWorkflowNotification::class,
            'data' => ['title' => 'Private', 'message' => 'Private notification', 'url' => route('notifications.index')],
        ]);

        $this->actingAs($this->account('nadia'))
            ->post('/notifikasi/'.$notification->id.'/baca')
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_notification_center_is_available_to_authenticated_users(): void
    {
        $this->actingAs($this->account())->get('/notifikasi')->assertOk()->assertSee('Notifikasi');
        $this->actingAs($this->account('dosen'))->get('/notifikasi')->assertOk()->assertSee('Notifikasi');
    }

    public function test_non_assigned_lecturer_cannot_view_or_review_a_students_roadmap(): void
    {
        $roadmap = app(PlannerService::class)->generate($this->student(), 8);
        $this->actingAs($this->account())->post('/planner/'.$roadmap->id.'/submit')->assertSessionHasNoErrors();

        $otherUser = User::create([
            'name' => 'Dosen Bukan PA', 'email' => 'dosen-lain@siakad.test',
            'password' => 'password', 'role' => 'dosen',
        ]);
        Dosen::create(['user_id' => $otherUser->id, 'nidn' => '9999999999', 'nama' => 'Dosen Bukan PA']);

        $this->actingAs($otherUser)->get('/roadmap/'.$roadmap->id)->assertForbidden();
        $this->post('/roadmap/'.$roadmap->id.'/review', ['status' => 'approved'])->assertForbidden();
        $this->assertSame('submitted', $roadmap->fresh()->status);
    }

    public function test_class_capacity_is_rechecked_at_pa_approval(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),8);
        $this->actingAs($this->account())->post('/planner/'.$r->id.'/submit')->assertSessionHasNoErrors();
        Kelas::findOrFail($r->details()->where('semester_target',5)->first()->kelas_id)->update(['kapasitas'=>0]);
        $this->actingAs($this->account('dosen'))->post('/roadmap/'.$r->id.'/review',['status'=>'approved'])->assertSessionHasErrors('roadmap');
        $this->assertSame('submitted',$r->fresh()->status);
    }
    public function test_approved_roadmap_creates_exact_class_draft_once(): void
    {
        $r=$this->approveRoadmap();$route='/planner/'.$r->id.'/krs-draft';
        $this->actingAs($this->account())->post($route)->assertRedirect('/krs')->assertSessionHasNoErrors();
        $k=Krs::where('semester_akademik_id',$this->term()->id)->where('mahasiswa_id',$this->student()->id)->firstOrFail();
        $this->assertSame('draft',$k->status);
        $expected=$r->details()->where('semester_target',5)->pluck('kelas_id')->sort()->values()->all();
        $this->assertSame($expected,$k->details()->pluck('kelas_id')->sort()->values()->all());
        $this->post($route)->assertSessionHasNoErrors();
        $this->assertSame(1,Krs::where('semester_akademik_id',$this->term()->id)->where('mahasiswa_id',$this->student()->id)->count());
    }
    public function test_draft_or_stale_roadmap_cannot_bypass_pa_handoff(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),8);
        $this->actingAs($this->account())->post('/planner/'.$r->id.'/krs-draft')->assertSessionHasErrors('krs');
        $r->update(['status'=>'approved']);$this->student()->prodi->update(['sks_lulus'=>145]);
        $this->post('/planner/'.$r->id.'/krs-draft')->assertSessionHasErrors('krs');
    }
    public function test_other_student_cannot_export_or_use_a_roadmap(): void
    {
        $r=$this->approveRoadmap();
        $this->actingAs($this->account('nadia'))->get('/roadmap/'.$r->id.'/export')->assertForbidden();
        $this->post('/planner/'.$r->id.'/krs-draft')->assertForbidden();
    }
    public function test_owner_can_export_snapshot_as_csv(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),8);
        $response=$this->actingAs($this->account())->get('/roadmap/'.$r->id.'/export');
        $response->assertOk()->assertHeader('Content-Type','text/csv; charset=UTF-8');
        $this->assertStringContainsString('Semester',$response->streamedContent());
        $this->assertStringContainsString($r->plan_snapshot[0]['kode'],$response->streamedContent());
    }
    public function test_snapshot_is_not_rewritten_when_course_label_changes(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),8);$old=$r->plan_snapshot[0]['nama'];
        MataKuliah::find($r->plan_snapshot[0]['mata_kuliah_id'])->update(['nama'=>'Nama berubah setelah simulasi']);
        $this->assertSame($old,$r->fresh()->plan_snapshot[0]['nama']);
        $this->actingAs($this->account())->get('/roadmap/'.$r->id)->assertOk()->assertSee($old);
    }

    public function test_changed_class_time_requires_a_new_plan_even_without_a_collision(): void
    {
        $r=app(PlannerService::class)->generate($this->student(),8);
        $detail=$r->details()->where('semester_target',5)->firstOrFail();
        Kelas::findOrFail($detail->kelas_id)->update(['mulai'=>'20:00','selesai'=>'21:00']);
        $this->actingAs($this->account())->post('/planner/'.$r->id.'/submit')->assertSessionHasErrors('roadmap');
        $this->assertSame('draft',$r->fresh()->status);
    }
    public function test_changed_room_after_approval_blocks_automatic_handoff(): void
    {
        $r=$this->approveRoadmap();
        Kelas::findOrFail($r->details()->where('semester_target',5)->firstOrFail()->kelas_id)->update(['ruang'=>'Ruang baru']);
        $this->actingAs($this->account())->post('/planner/'.$r->id.'/krs-draft')->assertSessionHasErrors('roadmap');
        $this->assertFalse(Krs::where('mahasiswa_id',$this->student()->id)->where('semester_akademik_id',$this->term()->id)->exists());
    }
}
