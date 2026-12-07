<?php

namespace App\Services;

use App\Models\{Kelas, Krs, KrsDetail, Mahasiswa, Roadmap, SemesterAkademik, User};
use App\Notifications\StudyWorkflowNotification;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KrsService
{
    public function __construct(private AcademicService $academic, private PlannerService $planner) {}

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['krs' => $message]);
    }

    public function validateSelection(Mahasiswa $m, SemesterAkademik $term, array $ids, ?int $exclude = null, bool $requireOpen = true): Collection
    {
        if (! $term->aktif || ($requireOpen && ! $term->isOpen())) {
            $this->fail('Periode pengisian KRS belum dibuka atau sudah ditutup.');
        }
        if ($m->status !== 'aktif') {
            $this->fail('Mahasiswa tidak berstatus aktif.');
        }
        if (! $ids || count($ids) !== count(array_unique($ids))) {
            $this->fail('Pilih kelas tanpa duplikasi.');
        }

        $classes = Kelas::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->with('mataKuliah.prasyarat')->get();
        if ($classes->count() !== count($ids)) {
            $this->fail('Kelas tidak ditemukan.');
        }
        if ($classes->pluck('mata_kuliah_id')->unique()->count() !== count($ids)) {
            $this->fail('Satu mata kuliah hanya boleh dipilih satu kali.');
        }

        $passed = $this->academic->passedIds($m);
        $priorPassed = $this->academic->passedIds($m, $term);
        $curriculumRows = app(CurriculumService::class)->effectiveRows($m);
        $curriculumByCourse = $curriculumRows->keyBy('mata_kuliah_id');
        $curriculum = $curriculumRows->pluck('mata_kuliah_id')->all();

        $studentSemester = (int) $m->semester;
        $studentParity = $studentSemester % 2; // 1 = Ganjil, 0 = Genap

        $packageCourseIds = $studentSemester <= 2
            ? $curriculumRows->where('semester', $studentSemester)->pluck('mata_kuliah_id')->all()
            : [];

        $milestones = $this->academic->milestoneEligibility($m);
        $limit = $this->academic->limit($m, $term);

        if ($classes->sum(fn ($c) => $c->mataKuliah->sks) > $limit) {
            $this->fail('Jumlah SKS melebihi batas maksimum '.$limit.' SKS per semester berdasarkan IPS sebelumnya.');
        }

        foreach ($classes as $c) {
            if ($c->semester_akademik_id !== $term->id || ! in_array($c->mata_kuliah_id, $curriculum, true)) {
                $this->fail('Kelas tidak sesuai semester aktif atau kurikulum.');
            }

            $courseRow = $curriculumByCourse->get($c->mata_kuliah_id);
            $courseSemester = (int) ($courseRow?->semester ?? 0);

            // 1. Semester 1 & 2 wajib mengikuti paket kurikulum semester tersebut
            if ($studentSemester <= 2 && ! in_array($c->mata_kuliah_id, $packageCourseIds, true)) {
                $this->fail('Mahasiswa semester '.$studentSemester.' wajib mengambil mata kuliah paket kurikulum semester '.$studentSemester.'.');
            }

            // 2. Semester 3 ke atas wajib mengikuti kesesuaian Ganjil-Ganjil / Genap-Genap
            if ($studentSemester >= 3 && $courseSemester > 0 && ($courseSemester % 2) !== $studentParity) {
                $parityLabel = $studentParity === 1 ? 'Ganjil' : 'Genap';
                $this->fail('Mata kuliah '.$c->mataKuliah->nama.' (Semester '.$courseSemester.') tidak sesuai dengan semester '.$parityLabel.' saat ini.');
            }

            if (in_array($c->mata_kuliah_id, $passed, true)) {
                $this->fail($c->mataKuliah->nama.' sudah lulus.');
            }

            $eligibility = $this->academic->courseEligibility($m, (string) $c->mataKuliah->kode, (string) $c->mataKuliah->nama, (int) $c->mataKuliah->sks, $milestones);
            if (! $eligibility['eligible']) {
                $this->fail($eligibility['reason'] ?? 'Persyaratan akademik mata kuliah belum terpenuhi.');
            }

            if (array_diff($c->mataKuliah->prasyarat->pluck('id')->all(), $priorPassed)) {
                $this->fail('Prasyarat '.$c->mataKuliah->nama.' harus lulus pada semester sebelumnya.');
            }

            $occupied = KrsDetail::where('kelas_id', $c->id)->whereHas('krs', fn ($q) => $q->whereIn('status', ['submitted', 'approved'])->when($exclude, fn ($q) => $q->where('id', '!=', $exclude)))->count();
            if ($occupied >= $c->kapasitas) {
                $this->fail('Kelas '.$c->mataKuliah->nama.' sudah penuh.');
            }
        }

        // Cek bentrok jadwal
        foreach ($classes as $i => $a) {
            foreach ($classes as $j => $b) {
                if ($j > $i && $a->hari === $b->hari && $a->mulai < $b->selesai && $a->selesai > $b->mulai) {
                    $this->fail('Jadwal '.$a->mataKuliah->nama.' bentrok dengan '.$b->mataKuliah->nama.'.');
                }
            }
        }

        // 3. Prioritas MK Wajib: tidak boleh ambil MK pilihan / MK semester atas jika ada MK wajib semester berjalan yang tersedia & muat SKS-nya
        $selectedCourseIds = $classes->pluck('mata_kuliah_id')->all();
        $hasOptionalOrUpperCourse = $classes->contains(function ($c) use ($curriculumByCourse, $studentSemester) {
            $row = $curriculumByCourse->get($c->mata_kuliah_id);

            return ! ($row?->status_wajib) || (int) ($row?->semester ?? 0) > $studentSemester;
        });

        if ($hasOptionalOrUpperCourse) {
            $remainingSks = $limit - $classes->sum(fn ($c) => $c->mataKuliah->sks);

            $requiredCandidates = $curriculumRows->filter(function ($row) use ($studentSemester, $studentParity, $passed, $selectedCourseIds, $priorPassed, $m, $milestones, $remainingSks) {
                $course = $row->mataKuliah;
                if (! $course || ! $row->status_wajib) {
                    return false;
                }
                if ((int) $row->semester > $studentSemester) {
                    return false;
                }
                if ($studentSemester >= 3 && ((int) $row->semester % 2) !== $studentParity) {
                    return false;
                }
                if (in_array((int) $row->mata_kuliah_id, $passed, true) || in_array((int) $row->mata_kuliah_id, $selectedCourseIds, true)) {
                    return false;
                }
                if ((int) $course->sks > $remainingSks) {
                    return false;
                }
                if (array_diff($course->prasyarat->pluck('id')->all(), $priorPassed)) {
                    return false;
                }
                $eligibility = $this->academic->courseEligibility($m, (string) $course->kode, (string) $course->nama, (int) $course->sks, $milestones);

                return (bool) $eligibility['eligible'];
            });

            foreach ($requiredCandidates as $reqRow) {
                $availableClasses = Kelas::where('semester_akademik_id', $term->id)
                    ->where('mata_kuliah_id', $reqRow->mata_kuliah_id)
                    ->get();

                foreach ($availableClasses as $avail) {
                    $occupied = KrsDetail::where('kelas_id', $avail->id)
                        ->whereHas('krs', fn ($q) => $q->whereIn('status', ['submitted', 'approved'])->when($exclude, fn ($q) => $q->where('id', '!=', $exclude)))
                        ->count();
                    if ($occupied >= $avail->kapasitas) {
                        continue;
                    }

                    $clashes = $classes->contains(fn ($chosen) => $chosen->hari === $avail->hari && $chosen->mulai < $avail->selesai && $chosen->selesai > $avail->mulai);
                    if (! $clashes) {
                        $this->fail('Mata kuliah wajib '.$reqRow->mataKuliah->nama.' harus diprioritaskan sebelum mengambil mata kuliah pilihan atau semester atas.');
                    }
                }
            }
        }

        return $classes;
    }

    private function validateRoadmap(?Roadmap $roadmap, Mahasiswa $m, SemesterAkademik $term, Collection $classes): void
    {
        if (! $roadmap || $roadmap->status !== 'approved') {
            $this->fail('Roadmap terbaru harus disetujui Dosen PA sebelum pengajuan KRS.');
        }
        if (! $this->planner->isFresh($roadmap, $m, $term)) {
            $this->fail('Roadmap tidak lagi sesuai data akademik. Buat dan ajukan rencana baru.');
        }
        $recommended = $roadmap->details()->where('semester_target', $m->semester)->pluck('mata_kuliah_id')->all();
        if (array_diff($classes->pluck('mata_kuliah_id')->all(), $recommended)) {
            $this->fail('Pilihan KRS harus sesuai roadmap yang disetujui. Buat roadmap baru bila rencana berubah.');
        }
    }

    public function save(Mahasiswa $student, array $ids, bool $submit): Krs
    {
        return DB::transaction(function () use ($student, $ids, $submit) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($student->id);
            $term = $this->academic->activeTerm();
            $krs = Krs::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->lockForUpdate()->first();
            if ($krs && ! in_array($krs->status, ['draft', 'rejected'], true)) {
                $this->fail('KRS sudah diajukan atau disetujui. Tarik pengajuan yang masih menunggu review sebelum mengedit.');
            }
            $classes = $this->validateSelection($m, $term, $ids, $krs?->id);
            $roadmap = null;
            if ($submit) {
                if (! $m->dosen_pa_id) {
                    $this->fail('Dosen PA belum ditetapkan. Hubungi admin akademik.');
                }
                $roadmap = Roadmap::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->latest('id')->first();
                $this->validateRoadmap($roadmap, $m, $term, $classes);
            }
            $krs ??= new Krs(['mahasiswa_id' => $m->id, 'semester_akademik_id' => $term->id]);
            $krs->fill([
                'semester' => $m->semester, 'tahun_akademik' => $term->tahun_akademik,
                'roadmap_id' => $roadmap?->id, 'status' => $submit ? 'submitted' : 'draft',
                'submitted_at' => $submit ? now() : null,
                'catatan' => null, 'approved_by' => null, 'approved_at' => null,
            ])->save();
            $krs->details()->delete();
            $krs->details()->createMany($classes->map(fn ($c) => ['kelas_id' => $c->id, 'mata_kuliah_id' => $c->mata_kuliah_id])->all());
            Audit::record($submit ? 'krs.submitted' : 'krs.saved', $krs, ['roadmap_id' => $roadmap?->id]);
            if ($submit) {
                $m->loadMissing('dosenPA.user');
                $m->dosenPA?->user?->notify(new StudyWorkflowNotification(
                    'krs.submitted', 'Pengajuan KRS baru',
                    $m->nama.' mengajukan KRS untuk semester '.$krs->semester.'.',
                    route('krs.show', $krs), 'krs', $krs->id,
                ));
            }

            return $krs;
        }, 3);
    }

    /** Copy only an approved current roadmap. Do not overwrite a student's different draft. */
    public function fromRoadmap(User $user, Roadmap $record): Krs
    {
        return DB::transaction(function () use ($user, $record) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            abort_unless($user->role === 'mahasiswa' && $m->user_id === $user->id, 403);
            $r = Roadmap::lockForUpdate()->findOrFail($record->id);
            $term = $this->academic->activeTerm();
            $latest = Roadmap::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->max('id');
            if ($r->status !== 'approved' || (int) $latest !== $r->id || ! $this->planner->isFresh($r, $m, $term)) {
                $this->fail('Gunakan roadmap terbaru yang masih sesuai dan sudah disetujui PA.');
            }
            $details = $r->details()->where('semester_target', $m->semester)->get();
            if ($details->isEmpty() || $details->contains(fn ($d) => ! $d->kelas_id)) {
                $this->fail('Roadmap tidak memiliki rekomendasi kelas semester aktif yang lengkap. Buat rencana baru setelah penawaran kelas tersedia.');
            }
            $this->planner->validateCurrentOfferings($r, $m, $term);
            $ids = $details->pluck('kelas_id')->sort()->values()->all();
            $existing = Krs::where('mahasiswa_id', $m->id)->where('semester_akademik_id', $term->id)->lockForUpdate()->first();
            if ($existing) {
                if (! in_array($existing->status, ['draft', 'rejected'], true)) {
                    $this->fail('KRS sudah diajukan atau final. Draft tidak dapat menimpa KRS tersebut.');
                }
                if ($existing->details()->pluck('kelas_id')->sort()->values()->all() === $ids) {
                    $this->validateSelection($m, $term, $ids, $existing->id);

                    return $existing;
                }
                $this->fail('Draft KRS sudah berisi pilihan berbeda. Periksa dan ubah melalui halaman KRS; draft Anda tidak ditimpa otomatis.');
            }
            $krs = $this->save($m, $ids, false);
            $krs->update(['roadmap_id' => $r->id]);
            Audit::record('krs.from_roadmap', $krs, ['roadmap_id' => $r->id]);

            return $krs;
        }, 3);
    }

    public function review(User $user, Krs $record, string $status, ?string $note): void
    {
        DB::transaction(function () use ($user, $record, $status, $note) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            Access::advise($user, $m);
            $krs = Krs::lockForUpdate()->findOrFail($record->id);
            if (! in_array($status, ['approved', 'rejected'], true)) {
                $this->fail('Keputusan review tidak valid.');
            }
            if ($status === 'rejected' && ! trim($note ?? '')) {
                $this->fail('Catatan wajib untuk mengembalikan KRS.');
            }
            if ($krs->status !== 'submitted') {
                $this->fail('KRS tidak sedang menunggu persetujuan.');
            }
            if ($status === 'approved') {
                if ((int) $krs->semester !== (int) $m->semester) {
                    $this->fail('Semester mahasiswa telah berubah. Kembalikan KRS untuk revisi.');
                }
                $classes = $this->validateSelection($m, $krs->term, $krs->details()->pluck('kelas_id')->all(), $krs->id, false);
                $this->validateRoadmap($krs->roadmap, $m, $krs->term, $classes);
            }
            $krs->update(['status' => $status, 'catatan' => $note, 'approved_by' => $user->id, 'approved_at' => now()]);
            Audit::record('krs.'.$status, $krs);
            $m->loadMissing('user');
            $message = $status === 'approved'
                ? 'KRS Anda telah disetujui dan menjadi KRS final.'
                : 'KRS Anda perlu diperbaiki. Catatan Dosen PA: '.trim((string) $note);
            $m->user?->notify(new StudyWorkflowNotification(
                'krs.'.$status, $status === 'approved' ? 'KRS disetujui' : 'KRS perlu revisi',
                $message, route('krs.show', $krs), 'krs', $krs->id,
            ));

            if ($status === 'approved') {
                User::where('role', 'kaprodi')
                    ->where(fn ($q) => $q->where('prodi_id', $m->prodi_id)->orWhereNull('prodi_id'))
                    ->get()
                    ->each(fn (User $kaprodi) => $kaprodi->notify(new StudyWorkflowNotification(
                        'krs.approved',
                        'KRS mahasiswa disetujui PA',
                        'Dosen PA '.$user->name.' menyetujui KRS semester '.$krs->semester.' untuk '.$m->nama.' ('.$m->nim.').',
                        route('krs.show', $krs),
                        'krs',
                        $krs->id,
                    )));
            }
        }, 3);
    }

    public function withdraw(User $user, Krs $record): void
    {
        DB::transaction(function () use ($user, $record) {
            $m = Mahasiswa::lockForUpdate()->findOrFail($record->mahasiswa_id);
            abort_unless($user->role === 'mahasiswa' && $m->user_id === $user->id, 403);
            $krs = Krs::lockForUpdate()->findOrFail($record->id);
            if ($krs->status !== 'submitted') {
                $this->fail('Hanya KRS yang masih menunggu persetujuan yang dapat ditarik. KRS final tidak dapat diubah.');
            }
            $krs->update(['status' => 'draft', 'roadmap_id' => null, 'catatan' => null, 'approved_by' => null, 'approved_at' => null, 'submitted_at' => null]);
            Audit::record('krs.withdrawn', $krs);
            $m->loadMissing('dosenPA.user');
            $m->dosenPA?->user?->notify(new StudyWorkflowNotification(
                'krs.withdrawn', 'Pengajuan KRS ditarik',
                $m->nama.' menarik pengajuan KRS yang sebelumnya menunggu review.',
                route('krs.show', $krs), 'krs', $krs->id,
            ));
        }, 3);
    }
}