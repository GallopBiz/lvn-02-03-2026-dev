<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['mysql', 'dynamic'] as $conn) {
            try {
                $this->migrateConnection($conn);
            } catch (\Throwable $e) {
                // Ignore if connection is unavailable or lacks schema
            }
        }

        try {
            $databases = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($databases as $dbObj) {
                $dbName = array_values((array) $dbObj)[0] ?? null;
                if ($dbName) {
                    $this->migrateDatabase($dbName);
                }
            }
        } catch (\Throwable $e) {
            // Ignore if SHOW DATABASES is restricted
        }
    }

    public function down(): void
    {
        foreach (['mysql', 'dynamic'] as $conn) {
            try {
                $this->rollbackConnection($conn);
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        try {
            $databases = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($databases as $dbObj) {
                $dbName = array_values((array) $dbObj)[0] ?? null;
                if ($dbName) {
                    $this->rollbackDatabase($dbName);
                }
            }
        } catch (\Throwable $e) {
            // Ignore
        }
    }

    protected function migrateConnection(string $conn): void
    {
        $schema = Schema::connection($conn);

        if ($schema->hasTable('academic_exam_subject_marks')) {
            $schema->table('academic_exam_subject_marks', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('academic_exam_subject_marks', 'class_id')) {
                    $table->unsignedBigInteger('class_id')->nullable()->after('exam_id')->index();
                }
                if (!$schema->hasColumn('academic_exam_subject_marks', 'max_marks_theory')) {
                    $table->decimal('max_marks_theory', 8, 2)->nullable()->after('min_marks');
                }
                if (!$schema->hasColumn('academic_exam_subject_marks', 'max_marks_practical')) {
                    $table->decimal('max_marks_practical', 8, 2)->nullable()->after('max_marks_theory');
                }
            });

            if (DB::connection($conn)->getDriverName() === 'mysql') {
                DB::connection($conn)->statement('ALTER TABLE `academic_exam_subject_marks` MODIFY `min_marks` INT NULL DEFAULT 0');
                DB::connection($conn)->statement('ALTER TABLE `academic_exam_subject_marks` MODIFY `max_marks` DECIMAL(8,2) NULL DEFAULT 0');
            }
        }

        if ($schema->hasTable('previosly_saved_marks_entry')) {
            $schema->table('previosly_saved_marks_entry', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('previosly_saved_marks_entry', 'max_marks_theory')) {
                    $table->decimal('max_marks_theory', 8, 2)->nullable()->after('subject_id');
                }
                if (!$schema->hasColumn('previosly_saved_marks_entry', 'max_marks_practical')) {
                    $table->decimal('max_marks_practical', 8, 2)->nullable()->after('max_marks_theory');
                }
                if (!$schema->hasColumn('previosly_saved_marks_entry', 'max_marks')) {
                    $table->decimal('max_marks', 8, 2)->nullable()->after('max_marks_practical');
                }
            });
        }
    }

    protected function rollbackConnection(string $conn): void
    {
        $schema = Schema::connection($conn);

        if ($schema->hasTable('academic_exam_subject_marks')) {
            $schema->table('academic_exam_subject_marks', function (Blueprint $table) use ($schema) {
                foreach (['max_marks_practical', 'max_marks_theory', 'class_id'] as $col) {
                    if ($schema->hasColumn('academic_exam_subject_marks', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('previosly_saved_marks_entry')) {
            $schema->table('previosly_saved_marks_entry', function (Blueprint $table) use ($schema) {
                foreach (['max_marks', 'max_marks_practical', 'max_marks_theory'] as $col) {
                    if ($schema->hasColumn('previosly_saved_marks_entry', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }

    protected function migrateDatabase(string $dbName): void
    {
        $original = Config::get('database.connections.dynamic.database');
        try {
            Config::set('database.connections.dynamic.database', $dbName);
            DB::purge('dynamic');
            $this->migrateConnection('dynamic');
        } catch (\Throwable $e) {
            // Ignore database errors
        } finally {
            Config::set('database.connections.dynamic.database', $original);
            DB::purge('dynamic');
        }
    }

    protected function rollbackDatabase(string $dbName): void
    {
        $original = Config::get('database.connections.dynamic.database');
        try {
            Config::set('database.connections.dynamic.database', $dbName);
            DB::purge('dynamic');
            $this->rollbackConnection('dynamic');
        } catch (\Throwable $e) {
            // Ignore database errors
        } finally {
            Config::set('database.connections.dynamic.database', $original);
            DB::purge('dynamic');
        }
    }
};
