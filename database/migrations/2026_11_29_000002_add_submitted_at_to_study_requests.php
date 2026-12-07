<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['roadmap', 'krs'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'submitted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->timestamp('submitted_at')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['roadmap', 'krs'] as $tableName) {
            if (Schema::hasColumn($tableName, 'submitted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropIndex($tableName.'_submitted_at_index');
                    $table->dropColumn('submitted_at');
                });
            }
        }
    }
};
