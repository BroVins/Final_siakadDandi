<?php

namespace App\Services;

use App\Models\{Kelas, Krs, Mahasiswa, Roadmap, SemesterAkademik, User};
use App\Notifications\StudyWorkflowNotification;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlannerService
{
    public function __construct(private AcademicService $academic, private PlannerEngine $engine, private CurriculumService $curriculum) {}

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['roadmap' => $message]);
    }

    private function canonicalizeForHash(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalizeForHash($item);
        }

        return $value;
    }

    public function fingerprint(Mahasiswa $student, SemesterAkademik $term): string
    {
        $student->load('prodi');

        $courses = $this->curriculum
            ->query($student)
            ->with('mataKuliah.prasyarat')
            ->orderBy('mata_kuliah_id')
            ->get()
            ->map(fn ($k) => [
                (int) $k->mata_kuliah_id,
                (int) $k->semester,
                (bool) $k->status_wajib,
                (int) $k->mataKuliah->sks,
                (string) $k->mataKuliah->kode,
                (string) $k->mataKuliah->nama,
                $k->choice_group,
                $k->mataKuliah->prasyarat
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->sort(SORT_NUMERIC)
                    ->values()
                    ->all(),
            ])
            ->all();

        $passed = array_map(
            'intval',
            $this->academic->passedIds($student)
        );

        $prior = array_map(
            'intval',
            $this->academic->passedIds($student, $term)
        );

        sort($passed, SORT_NUMERIC);
        sort($prior, SORT_NUMERIC);

        $payload = [
            'student' => [
                (int) $student->id,
                (int) $student->prodi_id,
                (int) $student->semester,
                (int) $student->kurikulum_tahun,
            ],
            'program' => [
                (int) $student->prodi->sks_lulus,
                (int) $student->prodi->batas_semester,
            ],
            'term' => [
                (int) $term->id,
                (string) $term->tahun_akademik,
                (string) $term->periode,
                $term->krs_mulai->toDateString(),
            ],
            'curriculum' => $courses,
            'passed' => $passed,
            'prior_passed' => $prior,
            'limit' => (int) $this->academic->limit($student, $term),
            'preferences' => $student->planner_preferences,
            'future_limit' => config('academic.max_sks_per_semester', 24),
            'milestones' => config('academic.milestones'),
            'passing_points' => config('academic.passing_points'),
        ];

        return hash(
            'sha256',
            json_encode($this->canonicalizeForHash($payload), JSON_THROW_ON_ERROR)
        );
    }

    public function isFresh(
        Roadmap $roadmap,
        Mahasiswa $student,
        SemesterAkademik $term
    ): bool {
        return (int) $roadmap->semester_akademik_id === (int) $term->id
            && (int) $roadmap->semester_mulai === (int) $student->semester
            && is_string($roadmap->context_hash)
            && hash_equals(
                $roadmap->context_hash,
                $this->fingerprint($student, $term)
            );
    }

    public function classOptions(
        Mahasiswa $student,
        SemesterAkademik $term,
        ?Krs $registered = null
    ): array {
        $fixed = $registered
            ? $registered->details()
                ->pluck('kelas_id', 'mata_kuliah_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $classes = Kelas::where('semester_akademik_id', $term->id)
            ->whereIn(
                'mata_kuliah_id',
                $this->curriculum->query($student)->select('mata_kuliah_id')
            )
            ->withCount([
                'enrollments as reserved_count' => fn ($q) =>
                    $q->whereHas(
                        'krs',
                        fn ($q) => $q->whereIn('status', [
                            'submitted',
                            'approved',
                        ])->where('mahasiswa_id', '!=', $student->id)
                    ),
            ])
            ->orderBy('id')
            ->get();

        $options = [];

        foreach ($classes as $class) {
            $classId = (int) $class->id;
            $courseId = (int) $class->mata_kuliah_id;
            $reservedCount = (int) $class->reserved_count;
            $capacity = (int) $class->kapasitas;

            if ($reservedCount >= $capacity) {
                continue;
            }

            if (
                isset($fixed[$courseId])
                && $fixed[$courseId] !== $classId
            ) {
                continue;
            }

            $options[$courseId][] = [
                'id' => $classId,
                'hari' => $class->hari,
                'mulai' => $class->mulai,
                'selesai' => $class->selesai,
            ];
        }

        return $options;
    }

    public function validateCurrentOfferings(Roadmap $roadmap, Mahasiswa $student, SemesterAkademik $term): void
    {
        $registered = Krs::where('mahasiswa_id', $student->id)->where('semester_akademik_id', $term->id)->whereIn('status', ['submitted', 'approved'])->first();
        $details = $roadmap->details()->where('semester_target', $student->semester)->get();
        $options = $this->classOptions($student, $term, $registered);
        $snapshots = collect($roadmap->plan_snapshot ?? [])->keyBy('mata_kuliah_id');
        $classes = Kelas::whereIn('id', $details->pluck('kelas_id')->filter())->get()->keyBy('id');
        foreach ($details as $detail) {
            $snapshot = $snapshots->get($detail->mata_kuliah_id);
            $class = $classes->get($detail->kelas_id);
            if ($snapshot && $detail->kelas_id) {
                if (! $class) {
                    $this->fail('Kelas rekomendasi tidak tersedia. Buat roadmap baru.');
                }
                foreach (['class_label' => 'nama', 'class_day' => 'hari', 'class_start' => 'mulai', 'class_end' => 'selesai', 'class_room' => 'ruang'] as $key => $field) {
                    $old = $snapshot[$key] ?? null;
                    $current = $class->$field;
                    if (in_array($field, ['mulai', 'selesai'], true)) {
                        $old = substr((string) $old, 0, 5);
                        $current = substr((string) $current, 0, 5);
                    }
                    if ($old !== $current) {
                        $this->fail('Detail atau jadwal kelas berubah setelah simulasi. Buat roadmap baru agar kelas yang ditinjau tetap sesuai.');
                    }
                }
            }
        }
        foreach ($details as $detail) {
            if ($detail->kelas_id) {
                $options[$detail->mata_kuliah_id] = array_values(array_filter($options[$detail->mata_kuliah_id] ?? [], fn ($slot) => $slot['id'] === $detail->kelas_id));
            }
        }
        if (Timetable::choose($details->pluck('mata_kuliah_id')->all(), $options) === null) {
            $this->fail('Ketersediaan atau jadwal kelas berubah. Buat roadmap baru sebelum pengajuan atau persetujuan.');
        }
    }

    public function generate(Mahasiswa $student, int $target, array $preferences = [], ?string $requestKey = null): Roadmap
    {
        return DB::transaction(function () use ($student, $target, $preferences, $requestKey) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($student->id);
            $term = $this->academic->activeTerm();
            if ($m->status !== 'aktif') {
                $this->fail('Hanya mahasiswa aktif yang dapat membuat roadmap.');
            }
            if ($target < $m->semester || $target > $m->prodi->batas_semester) {
                throw ValidationException::withMessages(['target_lulus' => 'Target harus antara semester aktif dan batas masa studi program studi.']);
            }
            $passed = $this->academic->passedIds($m);
            $preferences = $this->curriculum->normalizePreferences($m, $preferences, $passed);
            $m->setAttribute('planner_preferences', $preferences);
            if ($requestKey !== null && ! Str::isUuid($requestKey)) {
                $this->fail('Kunci permintaan tidak valid. Muat ulang halaman.');
            }
            $requestPayload = [
                'target' => (int) $target,
                'preferences' => $preferences,
                'curriculum_year' => (int) $m->kurikulum_tahun,
            ];

            $requestHash = hash(
                'sha256',
                json_encode($this->canonicalizeForHash($requestPayload), JSON_THROW_ON_ERROR)
            );

            $legacyRequestHash = hash(
                'sha256',
                json_encode([$target, $preferences, $m->kurikulum_tahun], JSON_THROW_ON_ERROR)
            );

            if ($requestKey && ($existing = Roadmap::where('mahasiswa_id', $m->id)
                ->where('request_key', $requestKey)
                ->first())) {
                $storedRequestHash = $existing->request_hash ?? '';

                if (
                    ! hash_equals($storedRequestHash, $requestHash)
                    && ! hash_equals($storedRequestHash, $legacyRequestHash)
                ) {
                    $this->fail('Permintaan ini sudah dipakai untuk preferensi lain. Muat ulang halaman sebelum membuat rencana baru.');
                }

                return $existing;
            }
            if (Roadmap::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->where('status', 'submitted')->exists()) {
                $this->fail('Roadmap semester aktif masih menunggu review. Tarik pengajuan sebelum mengubah rencana.');
            }
            $rows = $this->curriculum->effectiveRows($m, $preferences);
            $milestones = $this->academic->milestoneEligibility($m);
            $courses = $rows->map(function ($k) use ($m, $preferences, $milestones) {
                $eligibility = $this->academic->courseEligibility(
                    $m,
                    (string) $k->mataKuliah->kode,
                    (string) $k->mataKuliah->nama,
                    (int) $k->mataKuliah->sks,
                    $milestones
                );

                return [
                    'id' => (int) $k->mata_kuliah_id, 'kode' => $k->mataKuliah->kode, 'sks' => (int) $k->mataKuliah->sks,
                    'semester' => (int) $k->semester, 'required' => (bool) $k->status_wajib,
                    'selected' => in_array((int) $k->mata_kuliah_id, $preferences['elective_ids'], true),
                    'prerequisites' => $k->mataKuliah->prasyarat->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    'eligible' => $eligibility['eligible'], 'eligibility_reason' => $eligibility['reason'], 'milestone' => $eligibility['milestone'],
                ];
            })->all();
            $registered = Krs::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->whereIn('status', ['submitted', 'approved'])->first();
            $fixedCurrent = $registered?->details()->pluck('mata_kuliah_id')->all();
            if (array_diff($fixedCurrent ?? [], $rows->pluck('mata_kuliah_id')->all())) {
                $this->fail('KRS yang sudah diajukan/final tidak sesuai pilihan kurikulum. Selesaikan proses KRS bersama PA terlebih dahulu.');
            }
            $options = $this->classOptions($m, $term, $registered);
            $summary = $this->academic->summary($m);
            $result = $this->engine->plan($courses, $passed, $summary['sks'], $m->prodi->sks_lulus, $m->semester, $target,
                $this->academic->limit($m, $term), $preferences['future_limit'], $term->periode, array_keys($options), $fixedCurrent, $options,
                $this->academic->passedIds($m, $term), $preferences + ['fill_electives' => $m->kurikulum_tahun !== 2026]);
            if ($summary['unmapped_count']) {
                $result['warnings'][] = $summary['unmapped_count'].' mata kuliah lulus di luar kurikulum aktif belum dihitung. Minta prodi memverifikasi ekivalensi; sistem tidak menebak padanan.';
            }
            if (! $result['semesters'][$m->semester]['course_count']) {
                $result['warnings'][] = 'Tidak ada rekomendasi kelas untuk semester aktif. Periksa penawaran, kelulusan, prasyarat, dan batas SKS; roadmap tidak otomatis menghasilkan KRS.';
            }
            $byId = $rows->keyBy('mata_kuliah_id');
            $classes = Kelas::whereIn('id', array_filter(array_column($result['details'], 'kelas_id')))->get()->keyBy('id');
            $snapshot = array_map(function ($d) use ($byId, $classes) {
                $row = $byId[$d['mata_kuliah_id']];
                $c = $classes[$d['kelas_id'] ?? 0] ?? null;

                return $d + ['kode' => $row->mataKuliah->kode, 'nama' => $row->mataKuliah->nama, 'sks' => $row->mataKuliah->sks, 'sifat' => $row->status_wajib ? 'Wajib' : 'Pilihan', 'source_page' => $row->source_page,
                    'class_label' => $c?->nama, 'class_day' => $c?->hari, 'class_start' => $c?->mulai, 'class_end' => $c?->selesai, 'class_room' => $c?->ruang];
            }, $result['details']);
            $metrics = array_diff_key($result, ['details' => true, 'warnings' => true]) + [
                'curriculum_year' => $m->kurikulum_tahun, 'earned_credits' => $summary['sks'], 'required_credits' => $m->prodi->sks_lulus,
                'assumptions' => $this->curriculum->assumptions($m, $preferences), 'milestones' => $milestones, 'algorithm_version' => '2026.2',
            ];
            if ($m->kurikulum_tahun === 2026) {
                $metrics['source_sha256'] = app(Curriculum2026Importer::class)->catalog()['source_sha256'];
            }
            $m->update(['planner_preferences' => $preferences]);
            $roadmap = Roadmap::create(['mahasiswa_id' => $m->id, 'semester_akademik_id' => $term->id, 'semester_mulai' => $m->semester,
                'context_hash' => $this->fingerprint($m, $term), 'target_lulus' => $target, 'status' => 'draft', 'warnings' => $result['warnings'],
                'preferences' => $preferences, 'metrics' => $metrics, 'plan_snapshot' => $snapshot, 'request_key' => $requestKey, 'request_hash' => $requestHash]);
            $roadmap->details()->createMany($result['details']);
            Audit::record('roadmap.generated', $roadmap, ['curriculum_year' => $m->kurikulum_tahun, 'feasible' => $result['feasible']]);

            return $roadmap;
        }, 3);
    }

    public function submit(User $user, Roadmap $record): void
    {
        DB::transaction(function () use ($user, $record) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            abort_unless($user->role === 'mahasiswa' && $m->user_id === $user->id, 403);
            $r = Roadmap::lockForUpdate()->findOrFail($record->id);
            $term = $this->academic->activeTerm();
            if ($m->status !== 'aktif') {
                $this->fail('Hanya mahasiswa aktif yang dapat mengajukan roadmap.');
            }
            $latest = Roadmap::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->max('id');
            if ((int) $latest !== $r->id || ! in_array($r->status, ['draft', 'rejected'], true) || ! $r->details()->exists()) {
                $this->fail('Hanya roadmap terbaru yang berisi mata kuliah dan belum diajukan yang dapat dikirim.');
            }
            if (! $m->dosen_pa_id) {
                $this->fail('Dosen PA belum ditetapkan. Hubungi admin akademik.');
            }
            if (! $this->isFresh($r, $m, $term)) {
                $this->fail('Data akademik atau semester telah berubah. Buat roadmap baru sebelum mengajukan.');
            }
            $this->validateCurrentOfferings($r, $m, $term);
            $r->update(['status' => 'submitted', 'submitted_at' => now()]);
            Audit::record('roadmap.submitted', $r);
            $m->loadMissing('dosenPA.user');
            $m->dosenPA?->user?->notify(new StudyWorkflowNotification(
                'roadmap.submitted', 'Pengajuan roadmap baru',
                $m->nama.' mengajukan roadmap studi untuk ditinjau.',
                route('planner.show', $r), 'roadmap', $r->id,
            ));
        }, 3);
    }

    public function review(User $user, Roadmap $record, string $status, ?string $note): void
    {
        DB::transaction(function () use ($user, $record, $status, $note) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            Access::advise($user, $m);
            $r = Roadmap::lockForUpdate()->findOrFail($record->id);
            if (! in_array($status, ['approved', 'rejected'], true)) {
                $this->fail('Keputusan review tidak valid.');
            }
            if ($status === 'rejected' && ! trim($note ?? '')) {
                $this->fail('Catatan wajib untuk mengembalikan roadmap.');
            }
            if ($r->status !== 'submitted') {
                $this->fail('Roadmap tidak sedang menunggu persetujuan.');
            }
            if ($status === 'approved') {
                $term = $this->academic->activeTerm();
                if ($m->status !== 'aktif' || ! $this->isFresh($r, $m, $term)) {
                    $this->fail('Roadmap sudah tidak sesuai data akademik saat ini. Kembalikan untuk revisi agar mahasiswa membuat rencana baru.');
                }
                $this->validateCurrentOfferings($r, $m, $term);
            }
            $r->update(['status' => $status]);
            $r->approvals()->create(['dosen_pa_id' => $user->dosen->id, 'status' => $status, 'catatan' => $note]);
            Audit::record('roadmap.'.$status, $r);
            $m->loadMissing('user');
            $message = $status === 'approved'
                ? 'Roadmap studi Anda telah disetujui Dosen PA. Anda dapat melanjutkan ke penyusunan KRS.'
                : 'Roadmap studi Anda perlu diperbaiki. Catatan Dosen PA: '.trim((string) $note);
            $m->user?->notify(new StudyWorkflowNotification(
                'roadmap.'.$status, $status === 'approved' ? 'Roadmap disetujui' : 'Roadmap perlu revisi',
                $message, route('planner.show', $r), 'roadmap', $r->id,
            ));

            if ($status === 'approved') {
                User::where('role', 'kaprodi')
                    ->where(fn ($q) => $q->where('prodi_id', $m->prodi_id)->orWhereNull('prodi_id'))
                    ->get()
                    ->each(fn (User $kaprodi) => $kaprodi->notify(new StudyWorkflowNotification(
                        'roadmap.approved',
                        'Roadmap mahasiswa disetujui PA',
                        'Dosen PA '.$user->name.' menyetujui roadmap '.$m->nama.' ('.$m->nim.').',
                        route('planner.show', $r),
                        'roadmap',
                        $r->id,
                    )));
            }
        }, 3);
    }

    public function withdraw(User $user, Roadmap $record): void
    {
        DB::transaction(function () use ($user, $record) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            abort_unless($user->role === 'mahasiswa' && $m->user_id === $user->id, 403);
            $r = Roadmap::lockForUpdate()->findOrFail($record->id);
            if ($r->status !== 'submitted') {
                $this->fail('Hanya pengajuan yang masih menunggu review yang dapat ditarik.');
            }
            $r->update(['status' => 'draft', 'submitted_at' => null]);
            Audit::record('roadmap.withdrawn', $r);
            $m->loadMissing('dosenPA.user');
            $m->dosenPA?->user?->notify(new StudyWorkflowNotification(
                'roadmap.withdrawn', 'Pengajuan roadmap ditarik',
                $m->nama.' menarik pengajuan roadmap yang sebelumnya menunggu review.',
                route('planner.show', $r), 'roadmap', $r->id,
            ));
        }, 3);
    }
}