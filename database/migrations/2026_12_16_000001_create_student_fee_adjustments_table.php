<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('student_fee_adjustments')) {
            Schema::create('student_fee_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_id')->index();
                $table->string('scholar_no', 64)->nullable()->index();
                $table->string('session_name', 32)->index();
                $table->string('head_name', 500);
                $table->string('term_str', 20)->default('ALL');
                $table->string('adjustment_category', 40);
                $table->string('calculation_mode', 30);
                $table->decimal('input_value', 10, 2)->default(0);
                $table->date('facility_start_date')->nullable();
                $table->date('facility_end_date')->nullable();
                $table->decimal('total_units', 6, 2)->nullable();
                $table->decimal('billable_units', 6, 2)->nullable();
                $table->decimal('base_amount', 10, 2)->default(0);
                $table->decimal('computed_adjustment_amount', 10, 2)->default(0);
                $table->string('reason', 500);
                $table->string('reference_code', 100)->nullable();
                $table->string('status', 20)->default('active')->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoked_by_name', 120)->nullable();
                $table->string('revoked_reason', 500)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_fee_adjustments');
    }
};
