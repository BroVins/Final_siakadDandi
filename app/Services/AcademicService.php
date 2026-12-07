<?php

namespace App\Services;

use App\Models\{Kurikulum, Mahasiswa, Nilai, SemesterAkademik};
use Illuminate\Support\Collection;

class AcademicService
{
    public function transcript(Mahasiswa $m, ?SemesterAkademik $beforeTerm = null): Collection
    {
        return $m->nilai()->where('published', true)
            ->when($beforeTerm, fn ($q) => $q->whereHas('term', fn ($t) => $t->where('krs_mulai', '<', $beforeTerm->krs_mulai->toDateString())))
            ->with('mataKuliah')->get()->sortByDesc('bobot')->unique('mata_kuliah_id')->values();
    }

    private function resolveCurriculum(Mahasiswa $m): Collection
    {
        $curriculum = app(CurriculumService::class)->query($m)->get();

        if ($curriculum->isEmpty() && empty($m->kurikulum_tahun) && $m->prodi_id) {
            $latestYear = Kurikulum::where('prodi_id', $m->prodi_id)->max('tahun');
            if ($latestYear) {
                $curriculum = Kurikulum::where('prodi_id', $m->prodi_id)
                    ->where('tahun', $latestYear)
                    ->get();
            }
        }

        return $curriculum;
    }

    public function summary(Mahasiswa $m): array
    {
        $rows = $this->transcript($m);
        $attempted = $rows->sum(fn ($n) => $n->mataKuliah->sks);
        $passed = $rows->filter(fn ($n) => $n->bobot >= config('academic.passing_points'));
        $curriculum = $this->resolveCurriculum($m);
        $ids = $curriculum->pluck('mata_kuliah_id');
        $religion = $curriculum->where('choice_group', 'agama')->pluck('mata_kuliah_id');
        $groupPassed = $passed->whereIn('mata_kuliah_id', $religion);
        $chosen = $m->planner_preferences['religion_course_id'] ?? null;
        $groupCourse = $groupPassed->firstWhere('mata_kuliah_id', $chosen) ?? $groupPassed->first();
        $counted = $passed->whereIn('mata_kuliah_id', $ids)->filter(
            fn ($n) => ! $religion->contains($n->mata_kuliah_id) || $n->mata_kuliah_id === $groupCourse?->mata_kuliah_id
        );
        $credits = $counted->sum(fn ($n) => $n->mataKuliah->sks);
        $required = $curriculum->where('status_wajib', true)->where('choice_group', '!=', 'agama')
            ->pluck('mata_kuliah_id')->diff($passed->pluck('mata_kuliah_id'))->count();
        if ($religion->isNotEmpty() && $groupPassed->isEmpty()) {
            $required++;
        }

        return [
            'ipk' => $attempted ? round($rows->sum(fn ($n) => $n->bobot * $n->mataKuliah->sks) / $attempted, 2) : 0,
            'sks' => $credits,
            'required_remaining' => $required,
            'target' => $m->prodi->sks_lulus,
            'remaining' => max(0, $m->prodi->sks_lulus - $credits),
            'percent' => min(100, round($credits / max(1, $m->prodi->sks_lulus) * 100)),
            'a_percent' => $rows->count() ? round($rows->where('grade', 'A')->count() / $rows->count() * 100) : 0,
            'eligible' => $credits >= $m->prodi->sks_lulus && $required === 0,
            'unmapped_count' => $passed->whereNotIn('mata_kuliah_id', $ids)->count(),
            'religion_passed_count' => $groupPassed->count(),
        ];
    }

    public function passedIds(Mahasiswa $m, ?SemesterAkademik $beforeTerm = null): array
    {
        return $this->transcript($m, $beforeTerm)
            ->filter(fn ($n) => $n->bobot >= config('academic.passing_points'))
            ->pluck('mata_kuliah_id')->map(fn ($id) => (int) $id)->all();
    }

    public function ips(Mahasiswa $m, int $termId): ?float
    {
        $rows = $m->nilai()->where('semester_akademik_id', $termId)->where('published', true)->with('mataKuliah')->get();
        $sks = $rows->sum(fn ($n) => $n->mataKuliah->sks);

        return $sks ? round($rows->sum(fn ($n) => $n->bobot * $n->mataKuliah->sks) / $sks, 2) : null;
    }

    public function limit(Mahasiswa $m, SemesterAkademik $term): int
    {
        $maxCeiling = (int) config('academic.max_sks_per_semester', 24);
        $semester = (int) $m->semester;

        // Semester 1 dan 2 mengikuti total SKS paket kurikulum di semester tersebut
        if ($semester <= 2) {
            $curriculumSks = app(CurriculumService::class)
                ->effectiveRows($m)
                ->where('semester', $semester)
                ->sum(fn ($row) => (int) ($row->mataKuliah->sks ?? 0));

            if ($curriculumSks > 0) {
                return min($maxCeiling, $curriculumSks);
            }

            return min($maxCeiling, (int) config('academic.package_semester_limit', 20));
        }

        // Mulai semester 3 ke atas, hitung berdasarkan IPS semester sebelumnya
        $previousTerm = SemesterAkademik::where('krs_mulai', '<', $term->krs_mulai->toDateString())
            ->orderByDesc('krs_mulai')
            ->first();

        $lastIps = $previousTerm ? $this->ips($m, $previousTerm->id) : null;

        if ($lastIps === null) {
            return min($maxCeiling, (int) config('academic.package_semester_limit', 20));
        }

        if ($lastIps > 3.50) {
            return $maxCeiling;
        }

        foreach (config('academic.ips_limits', []) as $rule) {
            if ($lastIps >= (float) $rule['min']) {
                return min($maxCeiling, max(1, (int) $rule['max_sks']));
            }
        }

        return min($maxCeiling, 15);
    }

    public function grade(float $score): array
    {
        foreach (config('academic.grades') as $g) {
            if ($score >= $g['min']) {
                return ['grade' => $g['grade'], 'bobot' => $g['points']];
            }
        }

        return ['grade' => 'E', 'bobot' => 0];
    }

    /**
     * Eligibility for the two academic milestones requested by the program:
     * Seminar Proposal and Skripsi/Tugas Akhir.
     *
     * TA eligibility counts the configured TA course credits as part of the
     * 144-credit threshold, but does not count unrelated future courses.
     */
    public function milestoneEligibility(Mahasiswa $m): array
    {
        $summary = $this->summary($m);
        $passed = $this->passedIds($m);
        $rows = app(CurriculumService::class)->query($m)->with('mataKuliah')->get();

        $sempro = $this->findMilestoneRow(
            $rows,
            (array) config('academic.milestones.sempro_codes', ['CSF701']),
            (array) config('academic.milestones.sempro_names', ['Seminar Proposal'])
        );
        $ta = $this->findMilestoneRow(
            $rows,
            (array) config('academic.milestones.ta_codes', ['CSF801']),
            (array) config('academic.milestones.ta_names', ['Skripsi', 'Tugas Akhir'])
        );

        $semproMinSemester = (int) config('academic.milestones.sempro_min_semester', 7);
        $semproMinCredits = (int) config('academic.milestones.sempro_min_credits', 120);
        $taTargetCredits = (int) config('academic.milestones.ta_target_credits', 144);
        $taCredits = (int) ($ta?->mataKuliah?->sks ?? config('academic.milestones.ta_sks_fallback', 6));
        $taPassed = $ta ? in_array((int) $ta->mata_kuliah_id, $passed, true) : false;
        $taProjectedCredits = (int) $summary['sks'] + ($taPassed ? 0 : $taCredits);

        $semesterOk = (int) $m->semester >= $semproMinSemester;
        $semproCreditsOk = (int) $summary['sks'] >= $semproMinCredits;
        $semproReasons = [];
        if (! $semesterOk) {
            $semproReasons[] = 'Minimal semester ' . $semproMinSemester . '.';
        }
        if (! $semproCreditsOk) {
            $semproReasons[] = 'Minimal ' . $semproMinCredits . ' SKS lulus; saat ini ' . $summary['sks'] . ' SKS.';
        }

        return [
            'earned_credits' => (int) $summary['sks'],
            'sempro' => [
                'eligible' => $semesterOk && $semproCreditsOk,
                'semester' => (int) $m->semester,
                'minimum_semester' => $semproMinSemester,
                'semester_ok' => $semesterOk,
                'credits' => (int) $summary['sks'],
                'minimum_credits' => $semproMinCredits,
                'credits_ok' => $semproCreditsOk,
                'course_id' => $sempro?->mata_kuliah_id,
                'course_found' => (bool) $sempro,
                'passed' => $sempro ? in_array((int) $sempro->mata_kuliah_id, $passed, true) : false,
                'reason' => $semproReasons ? implode(' ', $semproReasons) : 'Persyaratan Seminar Proposal terpenuhi.',
            ],
            'ta' => [
                'eligible' => $taProjectedCredits >= $taTargetCredits,
                'credits' => (int) $summary['sks'],
                'course_credits' => $taCredits,
                'projected_credits' => $taProjectedCredits,
                'target_credits' => $taTargetCredits,
                'course_id' => $ta?->mata_kuliah_id,
                'course_found' => (bool) $ta,
                'passed' => $taPassed,
                'reason' => $taProjectedCredits >= $taTargetCredits
                    ? 'Persyaratan SKS Tugas Akhir terpenuhi jika SKS mata kuliah Tugas Akhir ikut dihitung.'
                    : 'SKS lulus saat ini ' . $summary['sks'] . '. Dengan ' . $taCredits . ' SKS Tugas Akhir, proyeksi menjadi ' . $taProjectedCredits . ' dari ' . $taTargetCredits . ' SKS.',
            ],
        ];
    }

    /** Return the rule for a special milestone course, or an unrestricted result for ordinary courses. */
    public function courseEligibility(
        Mahasiswa $m,
        string $code,
        string $name,
        int $courseCredits,
        ?array $milestones = null
    ): array {
        $milestones ??= $this->milestoneEligibility($m);
        $code = strtoupper(trim($code));
        $semproCodes = array_map('strtoupper', (array) config('academic.milestones.sempro_codes', ['CSF701']));
        $taCodes = array_map('strtoupper', (array) config('academic.milestones.ta_codes', ['CSF801']));
        $isSempro = in_array($code, $semproCodes, true) || stripos($name, 'seminar proposal') !== false;
        $isTa = in_array($code, $taCodes, true) || preg_match('/\b(skripsi|tugas akhir)\b/i', $name) === 1;

        if ($isSempro) {
            return [
                'eligible' => (bool) $milestones['sempro']['eligible'],
                'reason' => $milestones['sempro']['eligible'] ? null : $milestones['sempro']['reason'],
                'milestone' => 'sempro',
            ];
        }

        if ($isTa) {
            $alreadyPassed = (bool) $milestones['ta']['passed'];
            $projected = (int) $milestones['earned_credits'] + ($alreadyPassed ? 0 : $courseCredits);
            $eligible = $projected >= (int) $milestones['ta']['target_credits'];

            return [
                'eligible' => $eligible,
                'reason' => $eligible ? null : 'SKS lulus ' . $milestones['earned_credits'] . ' + ' . $courseCredits . ' SKS Tugas Akhir = ' . $projected . '. Minimum ' . $milestones['ta']['target_credits'] . ' SKS.',
                'milestone' => 'ta',
            ];
        }

        return ['eligible' => true, 'reason' => null, 'milestone' => null];
    }

    /**
     * A compact priority model for the student dashboard and planner.
     * The model uses only the active curriculum, published grades and admin-entered prerequisites.
     */
    public function priorityMap(Mahasiswa $m): array
    {
        $passed = $this->passedIds($m);
        $passedLookup = array_fill_keys($passed, true);
        $preferences = $m->planner_preferences ?? [];
        $curriculum = app(CurriculumService::class);
        if (empty($preferences['religion_course_id'])) {
            $religionRows = $curriculum->query($m)->where('choice_group', 'agama')->get();
            $chosenReligion = $religionRows->first(fn ($row) => isset($passedLookup[(int) $row->mata_kuliah_id])) ?? $religionRows->first();
            if ($chosenReligion) {
                $preferences['religion_course_id'] = (int) $chosenReligion->mata_kuliah_id;
            }
        }
        $milestones = $this->milestoneEligibility($m);
        $rows = $curriculum->effectiveRows($m, $preferences);
        $items = [];

        foreach ($rows as $row) {
            $course = $row->mataKuliah;
            if (! $course) {
                continue;
            }

            $id = (int) $row->mata_kuliah_id;
            $isPassed = isset($passedLookup[$id]);
            $selected = in_array($id, array_map('intval', (array) ($preferences['elective_ids'] ?? [])), true);
            $required = (bool) $row->status_wajib || $selected;
            $missing = $course->prasyarat->filter(fn ($prerequisite) => ! isset($passedLookup[(int) $prerequisite->id]))
                ->map(fn ($prerequisite) => ['kode' => $prerequisite->kode, 'nama' => $prerequisite->nama])->values()->all();
            $eligibility = $this->courseEligibility($m, $course->kode, $course->nama, (int) $course->sks, $milestones);

            if ($isPassed) {
                $status = 'passed';
                $statusLabel = 'Sudah lulus';
                $priority = 5;
            } elseif (! $required) {
                $status = 'elective';
                $statusLabel = 'Pilihan belum dipilih';
                $priority = 4;
            } elseif (! $eligibility['eligible']) {
                $status = 'blocked';
                $statusLabel = 'Syarat akademik belum terpenuhi';
                $priority = 2;
            } elseif ($missing) {
                $status = 'blocked';
                $statusLabel = 'Menunggu prasyarat';
                $priority = 2;
            } elseif ((int) $row->semester > (int) $m->semester) {
                $status = 'upcoming';
                $statusLabel = 'Semester anjuran berikutnya';
                $priority = 3;
            } else {
                $status = 'ready';
                $statusLabel = 'Siap diprioritaskan';
                $priority = 1;
            }

            $items[] = [
                'id' => $id,
                'kode' => $course->kode,
                'nama' => $course->nama,
                'sks' => (int) $course->sks,
                'semester' => (int) $row->semester,
                'required' => (bool) $row->status_wajib,
                'selected' => $selected,
                'status' => $status,
                'status_label' => $statusLabel,
                'priority' => $priority,
                'missing_prerequisites' => $missing,
                'eligibility_reason' => $eligibility['reason'],
            ];
        }

        usort($items, fn ($a, $b) => [$a['priority'], $a['semester'], $a['kode']] <=> [$b['priority'], $b['semester'], $b['kode']]);
        $definitions = [
            ['key' => 'ready', 'label' => 'Siap diambil'],
            ['key' => 'blocked', 'label' => 'Terblokir syarat'],
            ['key' => 'upcoming', 'label' => 'Semester berikutnya'],
            ['key' => 'passed', 'label' => 'Sudah lulus'],
            ['key' => 'elective', 'label' => 'Pilihan belum dipilih'],
        ];
        $counts = [];
        foreach ($definitions as $definition) {
            $counts[$definition['key']] = count(array_filter($items, fn ($item) => $item['status'] === $definition['key']));
        }
        $maximum = max(1, ...array_values($counts));
        $chart = array_map(fn ($definition) => $definition + [
            'count' => $counts[$definition['key']],
            'width' => (int) round(($counts[$definition['key']] / $maximum) * 100),
        ], $definitions);

        return [
            'chart' => $chart,
            'items' => $items,
            'top' => array_values(array_filter($items, fn ($item) => in_array($item['status'], ['ready', 'blocked', 'upcoming'], true))),
            'counts' => $counts,
        ];
    }

    private function findMilestoneRow(Collection $rows, array $codes, array $names): mixed
    {
        $codes = array_map('strtoupper', $codes);
        $byCode = $rows->first(fn ($row) => in_array(strtoupper((string) $row->mataKuliah?->kode), $codes, true));
        if ($byCode) {
            return $byCode;
        }

        return $rows->first(function ($row) use ($names) {
            $courseName = (string) $row->mataKuliah?->nama;
            foreach ($names as $name) {
                if (stripos($courseName, (string) $name) !== false) {
                    return true;
                }
            }

            return false;
        });
    }

    public function activeTerm(): SemesterAkademik
    {
        $terms = SemesterAkademik::where('aktif', true)->limit(2)->get();
        if ($terms->count() !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['semester' => 'Semester akademik belum siap. Admin perlu menetapkan tepat satu semester aktif.']);
        }

        return $terms->first();
    }
}