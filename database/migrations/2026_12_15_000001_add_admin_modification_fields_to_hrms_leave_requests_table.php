<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hrms_leave_requests')) {
            return;
        }

        Schema::table('hrms_leave_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('hrms_leave_requests', 'is_admin_modified')) {
                $table->boolean('is_admin_modified')->default(false)->after('rollback_done');
            }
            if (!Schema::hasColumn('hrms_leave_requests', 'modified_by')) {
                $table->unsignedBigInteger('modified_by')->nullable()->after('is_admin_modified');
            }
            if (!Schema::hasColumn('hrms_leave_requests', 'modified_at')) {
                $table->timestamp('modified_at')->nullable()->after('modified_by');
            }
            if (!Schema::hasColumn('hrms_leave_requests', 'admin_modification_note')) {
                $table->text('admin_modification_note')->nullable()->after('modified_at');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('hrms_leave_requests')) {
            return;
        }

        Schema::table('hrms_leave_requests', function (Blueprint $table) {
            $dropCols = array_values(array_filter([
                Schema::hasColumn('hrms_leave_requests', 'is_admin_modified') ? 'is_admin_modified' : null,
                Schema::hasColumn('hrms_leave_requests', 'modified_by') ? 'modified_by' : null,
                Schema::hasColumn('hrms_leave_requests', 'modified_at') ? 'modified_at' : null,
                Schema::hasColumn('hrms_leave_requests', 'admin_modification_note') ? 'admin_modification_note' : null,
            ]));

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
