<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Keep a standalone index for the prodi_id foreign key before replacing
        // the old composite UNIQUE index. MariaDB may use that composite index
        // to enforce the FK and refuses to drop it otherwise.
        if (! Schema::hasIndex('kurikulum', 'kurikulum_prodi_id_fk_support')) {
            Schema::table('kurikulum', function (Blueprint $table) {
                $table->index('prodi_id', 'kurikulum_prodi_id_fk_support');
            });
        }

        // This migration may be retried after a previous attempt partially
        // applied DDL. Add only columns that are still missing.
        $curriculumColumns = [
            'tahun' => fn (Blueprint $table) => $table->unsignedSmallInteger('tahun')->default(0),
            'source_page' => fn (Blueprint $table) => $table->unsignedTinyInteger('source_page')->nullable(),
            'source_label' => fn (Blueprint $table) => $table->string('source_label')->nullable(),
            'choice_group' => fn (Blueprint $table) => $table->string('choice_group', 30)->nullable(),
        ];
        foreach ($curriculumColumns as $column => $definition) {
            if (! Schema::hasColumn('kurikulum', $column)) {
                Schema::table('kurikulum', $definition);
            }
        }

        $oldUnique = 'kurikulum_prodi_id_mata_kuliah_id_unique';
        if (Schema::hasIndex('kurikulum', $oldUnique, 'unique')) {
            Schema::table('kurikulum', function (Blueprint $table) use ($oldUnique) {
                $table->dropUnique($oldUnique);
            });
        }
        if (! Schema::hasIndex('kurikulum', 'kurikulum_program_course_year', 'unique')) {
            Schema::table('kurikulum', function (Blueprint $table) {
                $table->unique(
                    ['prodi_id', 'mata_kuliah_id', 'tahun'],
                    'kurikulum_program_course_year'
                );
            });
        }

        $studentColumns = [
            'kurikulum_tahun' => fn (Blueprint $table) => $table->unsignedSmallInteger('kurikulum_tahun')->default(0),
            'planner_preferences' => fn (Blueprint $table) => $table->json('planner_preferences')->nullable(),
        ];
        foreach ($studentColumns as $column => $definition) {
            if (! Schema::hasColumn('mahasiswa', $column)) {
                Schema::table('mahasiswa', $definition);
            }
        }

        $roadmapColumns = [
            'preferences' => fn (Blueprint $table) => $table->json('preferences')->nullable(),
            'metrics' => fn (Blueprint $table) => $table->json('metrics')->nullable(),
            'plan_snapshot' => fn (Blueprint $table) => $table->json('plan_snapshot')->nullable(),
            'request_key' => fn (Blueprint $table) => $table->uuid('request_key')->nullable(),
            'request_hash' => fn (Blueprint $table) => $table->char('request_hash', 64)->nullable(),
        ];
        foreach ($roadmapColumns as $column => $definition) {
            if (! Schema::hasColumn('roadmap', $column)) {
                Schema::table('roadmap', $definition);
            }
        }
        if (! Schema::hasIndex('roadmap', 'roadmap_student_request', 'unique')) {
            Schema::table('roadmap', function (Blueprint $table) {
                $table->unique(['mahasiswa_id', 'request_key'], 'roadmap_student_request');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('kurikulum', 'tahun')
            && DB::table('kurikulum')->where('tahun', '!=', 0)->exists()) {
            throw new RuntimeException(
                'Ekspor/arsipkan kurikulum berversi sebelum rollback; rollback otomatis ditolak agar data tidak hilang.'
            );
        }

        if (Schema::hasIndex('roadmap', 'roadmap_student_request', 'unique')) {
            Schema::table('roadmap', fn (Blueprint $table) => $table->dropUnique('roadmap_student_request'));
        }
        foreach (['preferences', 'metrics', 'plan_snapshot', 'request_key', 'request_hash'] as $column) {
            if (Schema::hasColumn('roadmap', $column)) {
                Schema::table('roadmap', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        foreach (['kurikulum_tahun', 'planner_preferences'] as $column) {
            if (Schema::hasColumn('mahasiswa', $column)) {
                Schema::table('mahasiswa', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        if (Schema::hasIndex('kurikulum', 'kurikulum_program_course_year', 'unique')) {
            Schema::table('kurikulum', fn (Blueprint $table) => $table->dropUnique('kurikulum_program_course_year'));
        }
        foreach (['tahun', 'source_page', 'source_label', 'choice_group'] as $column) {
            if (Schema::hasColumn('kurikulum', $column)) {
                Schema::table('kurikulum', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        if (! Schema::hasIndex('kurikulum', 'kurikulum_prodi_id_mata_kuliah_id_unique', 'unique')) {
            Schema::table('kurikulum', function (Blueprint $table) {
                $table->unique(['prodi_id', 'mata_kuliah_id']);
            });
        }
        if (Schema::hasIndex('kurikulum', 'kurikulum_prodi_id_fk_support')) {
            Schema::table('kurikulum', fn (Blueprint $table) => $table->dropIndex('kurikulum_prodi_id_fk_support'));
        }
    }
};
