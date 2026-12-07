<?php
namespace Tests\Unit;

use App\Services\PlannerEngine;
use PHPUnit\Framework\TestCase;

class Planner2026EngineTest extends TestCase
{
    private function course(int $id, int $semester, int $sks = 3, bool $required = true): array
    {
        return ['id'=>$id, 'kode'=>'MK'.$id, 'sks'=>$sks, 'semester'=>$semester, 'required'=>$required, 'prerequisites'=>[]];
    }
    public function test_future_courses_do_not_jump_before_recommended_semester_when_enabled(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,7)],[],0,3,1,8,20,24,'ganjil',[],null,null,null,['respect_recommended'=>true]);
        $this->assertSame(7,$r['details'][0]['semester_target']);
    }
    public function test_filler_electives_do_not_displace_credits_already_covered_by_remaining_required_courses(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,1,3,false),$this->course(2,2,3)],[],0,3,1,2,20,20,'ganjil',[1]);
        $this->assertSame([2],array_column($r['details'],'mata_kuliah_id'));
    }
    public function test_selected_elective_is_kept_even_when_credit_target_is_already_met(): void
    {
        $course=$this->course(1,1,3,false);$course['selected']=true;
        $r=(new PlannerEngine)->plan([$course],[],144,144,1,1,20,20,'ganjil',[1]);
        $this->assertSame([1],array_column($r['details'],'mata_kuliah_id'));
    }
    public function test_internship_fifteen_credits_never_exceeds_capacity(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,7,15),$this->course(2,7,4),$this->course(3,7,3),$this->course(4,7,3)],[],0,25,7,8,24,24,'ganjil',[1,2,3,4]);
        $this->assertFalse($r['feasible']);
        $this->assertNotEmpty($r['unresolved']);
        $this->assertLessThanOrEqual(24,$r['semesters'][7]['credits']);
    }
    public function test_engine_returns_empty_semesters_and_explains_unoffered_courses(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,1)],[],0,3,1,2,20,20,'ganjil',[]);
        $this->assertCount(2,$r['semesters']);
        $this->assertSame(0,$r['semesters'][1]['credits']);
        $this->assertNotEmpty($r['unresolved'][0]['reason']);
    }
    public function test_incomplete_target_reports_credit_gap_without_claiming_feasibility(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,1)],[],0,144,1,1,20,20,'ganjil',[1]);
        $this->assertSame(141,$r['credit_gap']);
        $this->assertFalse($r['feasible']);
    }
    public function test_course_larger_than_limit_remains_visible_as_unresolved(): void
    {
        $r=(new PlannerEngine)->plan([$this->course(1,7,15)],[],0,15,7,10,12,12,'ganjil',[1]);
        $this->assertEmpty($r['details']);
        $this->assertSame('capacity',$r['unresolved'][0]['reason_code']);
    }
    public function test_repeated_input_is_deterministic(): void
    {
        $args=[[$this->course(1,1),$this->course(2,2)],[],0,6,1,3,20,20,'ganjil',[1]];
        $engine=new PlannerEngine;
        $this->assertSame($engine->plan(...$args),$engine->plan(...$args));
    }
}
