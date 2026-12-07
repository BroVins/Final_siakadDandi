<?php

namespace Tests\Support;

use App\Models\{User, Mahasiswa, Kelas, Krs, Roadmap, SemesterAkademik, MataKuliah, Kurikulum, Nilai};
use App\Services\{AcademicService, PlannerService};
use Tests\Support\LegacyDemoSeeder as DemoSeeder;

trait AcademicFixtures
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    protected function account(string $role = 'mahasiswa'): User
    {
        return User::where('email', $role.'@siakad.test')->firstOrFail();
    }

    protected function student(): Mahasiswa { return $this->account()->mahasiswa; }
    protected function term(): SemesterAkademik { return app(AcademicService::class)->activeTerm(); }
    protected function currentClasses(): array
    {
        return Kelas::where('semester_akademik_id', $this->term()->id)
            ->whereHas('mataKuliah', fn ($q) => $q->where('semester', 5))->pluck('id')->all();
    }


    protected function qualifyStudent(int $targetCredits, int $semester): void
    {
        $student = $this->student();
        $current = app(AcademicService::class)->summary($student)['sks'];
        $needed = max(0, $targetCredits - $current);
        $term = $this->term();
        $sequence = MataKuliah::where('kode', 'like', 'QUAL-%')->count() + 1;

        while ($needed > 0) {
            $credits = min(3, $needed);
            $course = MataKuliah::create([
                'kode' => 'QUAL-' . str_pad((string) $sequence++, 3, '0', STR_PAD_LEFT),
                'nama' => 'Mata Kuliah Kualifikasi ' . $sequence,
                'sks' => $credits,
                'semester' => min(20, max(1, $semester - 1)),
                'jenis' => 'wajib',
            ]);
            Kurikulum::create([
                'prodi_id' => $student->prodi_id,
                'mata_kuliah_id' => $course->id,
                'semester' => $course->semester,
                'status_wajib' => true,
                'tahun' => 0,
            ]);
            Nilai::create([
                'mahasiswa_id' => $student->id,
                'mata_kuliah_id' => $course->id,
                'semester_akademik_id' => $term->id,
                'nilai' => 90,
                'grade' => 'A',
                'bobot' => 4,
                'published' => true,
            ]);
            $needed -= $credits;
        }

        $student->update(['semester' => $semester]);
    }

    protected function approveRoadmap(): Roadmap
    {
        $roadmap = app(PlannerService::class)->generate($this->student(), 8);
        $this->actingAs($this->account())->post('/planner/'.$roadmap->id.'/submit')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->account('dosen'))->post('/roadmap/'.$roadmap->id.'/review', ['status'=>'approved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $roadmap->fresh()->status);
        return $roadmap->fresh();
    }

    protected function submitKrs(): Krs
    {
        $this->approveRoadmap();
        $this->actingAs($this->account())->post('/krs', ['kelas_ids'=>$this->currentClasses(), 'action'=>'submit'])->assertRedirect()->assertSessionHasNoErrors();
        return Krs::where('mahasiswa_id', $this->student()->id)->where('semester_akademik_id', $this->term()->id)->firstOrFail();
    }
}
