
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | 1. Tambahkan soft delete pada tabel kelas
        |--------------------------------------------------------------------------
        */

        if (!Schema::hasColumn('kelas', 'deleted_at')) {
            Schema::table('kelas', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Tambahkan index khusus untuk foreign key semester
        |--------------------------------------------------------------------------
        |
        | Index UNIQUE lama menggunakan semester_akademik_id sebagai
        | kolom pertama. Foreign key masih membutuhkan index tersebut.
        | Karena itu, buat index pengganti sebelum menghapus index lama.
        |
        */

        $semesterFkIndex = 'kelas_semester_akademik_id_index';

        if (!Schema::hasIndex('kelas', $semesterFkIndex)) {
            Schema::table('kelas', function (Blueprint $table) use ($semesterFkIndex) {
                $table->index(
                    'semester_akademik_id',
                    $semesterFkIndex
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 3. Buat generated column untuk identifikasi kelas aktif
        |--------------------------------------------------------------------------
        |
        | Kelas aktif     = 1
        | Kelas terarsip  = NULL
        |
        | MySQL mengizinkan beberapa NULL dalam UNIQUE INDEX.
        | Dengan demikian, nama kelas aktif tetap unik, tetapi nama
        | kelas yang sudah diarsipkan dapat digunakan kembali.
        |
        */

        $activeUniqueColumn = 'active_unique_key';

        if (!Schema::hasColumn('kelas', $activeUniqueColumn)) {
            Schema::table('kelas', function (Blueprint $table) use ($activeUniqueColumn) {
                $table->unsignedTinyInteger($activeUniqueColumn)
                    ->nullable()
                    ->storedAs('IF(deleted_at IS NULL, 1, NULL)');
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 4. Hapus UNIQUE INDEX lama
        |--------------------------------------------------------------------------
        */

        $oldClassUnique = 'kelas_semester_akademik_id_mata_kuliah_id_nama_unique';

        if (Schema::hasIndex('kelas', $oldClassUnique, 'unique')) {
            Schema::table('kelas', function (Blueprint $table) use ($oldClassUnique) {
                $table->dropUnique($oldClassUnique);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 5. Buat UNIQUE INDEX baru untuk kelas aktif
        |--------------------------------------------------------------------------
        */

        $newClassUnique = 'kelas_term_course_active_unique';

        if (!Schema::hasIndex('kelas', $newClassUnique, 'unique')) {
            Schema::table('kelas', function (Blueprint $table) use ($newClassUnique, $activeUniqueColumn) {
                $table->unique(
                    [
                        'semester_akademik_id',
                        'mata_kuliah_id',
                        'nama',
                        $activeUniqueColumn
                    ],
                    $newClassUnique
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Buat tabel konversi magang
        |--------------------------------------------------------------------------
        */

        if (!Schema::hasTable('magang_konversi')) {
            Schema::create('magang_konversi', function (Blueprint $table) {
                $table->id();

                $table->foreignId('mata_kuliah_id')
                    ->unique()
                    ->constrained('mata_kuliah')
                    ->restrictOnDelete();

                $table->unsignedTinyInteger('sks_diakui');

                $table->text('kompetensi');

                $table->text('kriteria');

                $table->text('bukti');

                $table->boolean('aktif')
                    ->default(true)
                    ->index();

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        /*
        |--------------------------------------------------------------------------
        | 1. Hapus tabel konversi magang
        |--------------------------------------------------------------------------
        */

        Schema::dropIfExists('magang_konversi');

        if (!Schema::hasTable('kelas')) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Kembalikan UNIQUE INDEX lama
        |--------------------------------------------------------------------------
        */

        $oldClassUnique = 'kelas_semester_akademik_id_mata_kuliah_id_nama_unique';

        if (!Schema::hasIndex('kelas', $oldClassUnique, 'unique')) {
            Schema::table('kelas', function (Blueprint $table) use ($oldClassUnique) {
                $table->unique(
                    [
                        'semester_akademik_id',
                        'mata_kuliah_id',
                        'nama'
                    ],
                    $oldClassUnique
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 3. Hapus UNIQUE INDEX baru
        |--------------------------------------------------------------------------
        */

        $newClassUnique = 'kelas_term_course_active_unique';

        if (Schema::hasIndex('kelas', $newClassUnique, 'unique')) {
            Schema::table('kelas', function (Blueprint $table) use ($newClassUnique) {
                $table->dropUnique($newClassUnique);
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 4. Hapus generated column
        |--------------------------------------------------------------------------
        */

        if (Schema::hasColumn('kelas', 'active_unique_key')) {
            Schema::table('kelas', function (Blueprint $table) {
                $table->dropColumn('active_unique_key');
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 5. Hapus soft delete
        |--------------------------------------------------------------------------
        */

        if (Schema::hasColumn('kelas', 'deleted_at')) {
            Schema::table('kelas', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }

        // Index semester dipertahankan agar tidak menghapus
        // index yang mungkin sudah digunakan sebelum migration.
    }
};
