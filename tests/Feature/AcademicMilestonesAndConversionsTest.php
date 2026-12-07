<?php

namespace Tests\Feature;

use App\Models\{Kelas, Kurikulum, MagangKonversi, MataKuliah};
use App\Services\{AcademicService, KrsService, PlannerEngine};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\AcademicFixtures;
use Tests\TestCase;

class AcademicMilestonesAndConversionsTest extends TestCase
{
    use RefreshDatabase, AcademicFixtures;

    public function test_sempro_requires_at_least_semester_seven_and_120_passed_credits(): void
    {
        $this->qualifyStudent(120, 6);
        $academic = app(AcademicService::class);
        $this->assertFalse($academic->milestoneEligibility($this->student())['sempro']['eligible']);

        $this->student()->update(['semester' => 7]);
        $eligibility = $academic->milestoneEligibility($this->student());
        $this->assertTrue($eligibility['sempro']['eligible']);
        $this->assertSame(120, $eligibility['sempro']['credits']);
    }

    public function test_ta_counts_skripsi_credits_toward_144_credit_threshold(): void
    {
        $this->qualifyStudent(138, 8);
        $eligibility = app(AcademicService::class)->milestoneEligibility($this->student());

        $this->assertSame(138, $eligibility['ta']['credits']);
        $this->assertSame(6, $eligibility['ta']['course_credits']);
        $this->assertSame(144, $eligibility['ta']['projected_credits']);
        $this->assertTrue($eligibility['ta']['eligible']);
    }

    public function test_ta_is_blocked_when_passed_credits_plus_skripsi_are_below_144(): void
    {
        $this->qualifyStudent(135, 8);
        $eligibility = app(AcademicService::class)->milestoneEligibility($this->student());

        $this->assertSame(141, $eligibility['ta']['projected_credits']);
        $this->assertFalse($eligibility['ta']['eligible']);
    }

    public function test_krs_rejects_seminar_proposal_before_student_meets_sempro_rule(): void
    {
        $course = MataKuliah::where('nama', 'Seminar Proposal')->firstOrFail();
        $class = Kelas::create([
            'semester_akademik_id' => $this->term()->id,
            'mata_kuliah_id' => $course->id,
            'dosen_id' => $this->account('dosen')->dosen->id,
            'nama' => 'UJI-SEMPRO',
            'hari' => 'Minggu',
            'mulai' => '15:00',
            'selesai' => '17:00',
            'ruang' => 'UJI-SEM',
            'kapasitas' => 20,
        ]);
        $this->student()->update(['semester' => 7]);

        try {
            app(KrsService::class)->validateSelection($this->student(), $this->term(), [$class->id]);
            $this->fail('KRS seharusnya menolak Seminar Proposal sebelum 120 SKS lulus.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('120 SKS', $exception->errors()['krs'][0]);
        }
    }

    public function test_planner_engine_reports_milestone_eligibility_as_unresolved_reason(): void
    {
        $result = app(PlannerEngine::class)->plan(
            [[
                'id' => 1,
                'kode' => 'CSF701',
                'sks' => 3,
                'semester' => 7,
                'required' => true,
                'prerequisites' => [],
                'eligible' => false,
                'eligibility_reason' => 'Minimal semester 7 dan 120 SKS lulus.',
            ]],
            [], 0, 3, 7, 7, 24, 24, 'ganjil', [1]
        );

        $this->assertSame('eligibility', $result['unresolved'][0]['reason_code']);
        $this->assertStringContainsString('120 SKS', $result['unresolved'][0]['reason']);
    }

    public function test_admin_can_manage_conversion_standard_and_student_can_see_it(): void
    {
        $courseId = Kurikulum::where('prodi_id', $this->student()->prodi_id)->value('mata_kuliah_id');
        $course = MataKuliah::findOrFail($courseId);
        $this->actingAs($this->account('admin'))->post('/master/konversi-magang', [
            'mata_kuliah_id' => $course->id,
            'sks_diakui' => $course->sks,
            'kompetensi' => 'Kompetensi sesuai capaian pembelajaran mata kuliah.',
            'kriteria' => 'Tugas magang harus sesuai dengan deskripsi mata kuliah dan disetujui program studi.',
            'bukti' => 'Logbook, laporan akhir, dan penilaian pembimbing lapangan.',
            'aktif' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('magang_konversi', ['mata_kuliah_id' => $course->id, 'aktif' => 1]);
        $this->actingAs($this->account())->get('/planner')->assertOk()->assertSee('Standar konversi magang')->assertSee($course->kode);
    }

    public function test_conversion_credits_cannot_exceed_target_course_credits(): void
    {
        $course = MataKuliah::where('sks', '<', 24)->firstOrFail();
        $this->actingAs($this->account('admin'))->post('/master/konversi-magang', [
            'mata_kuliah_id' => $course->id,
            'sks_diakui' => $course->sks + 1,
            'kompetensi' => 'Kompetensi.',
            'kriteria' => 'Kriteria.',
            'bukti' => 'Bukti.',
            'aktif' => 1,
        ])->assertSessionHasErrors('data');
        $this->assertDatabaseMissing('magang_konversi', ['mata_kuliah_id' => $course->id]);
    }


    public function test_krs_accepts_exactly_24_sks_and_rejects_27_sks(): void
    {
        $student = $this->student();
        $term = $this->term();
        $ids = [];
        for ($index = 1; $index <= 9; $index++) {
            $course = MataKuliah::create([
                'kode' => 'CAP-' . $index,
                'nama' => 'Mata Kuliah Batas SKS ' . $index,
                'sks' => 3,
                'semester' => 5,
                'jenis' => 'wajib',
            ]);
            Kurikulum::create([
                'prodi_id' => $student->prodi_id,
                'mata_kuliah_id' => $course->id,
                'semester' => 5,
                'status_wajib' => true,
                'tahun' => 0,
            ]);
            $class = Kelas::create([
                'semester_akademik_id' => $term->id,
                'mata_kuliah_id' => $course->id,
                'dosen_id' => $this->account('dosen')->dosen->id,
                'nama' => 'CAP-' . $index,
                'hari' => 'Senin',
                'mulai' => sprintf('%02d:00', 7 + $index),
                'selesai' => sprintf('%02d:00', 8 + $index),
                'ruang' => 'CAP-' . $index,
                'kapasitas' => 20,
            ]);
            $ids[] = $class->id;
        }

        $selected = app(KrsService::class)->validateSelection($student, $term, array_slice($ids, 0, 8));
        $this->assertCount(8, $selected);

        try {
            app(KrsService::class)->validateSelection($student, $term, $ids);
            $this->fail('KRS seharusnya menolak 27 SKS.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('maksimum 24 SKS', $exception->errors()['krs'][0]);
        }
    }

    public function test_semester_limit_is_always_24_sks(): void
    {
        $this->assertSame(24, app(AcademicService::class)->limit($this->student(), $this->term()));
    }
}
