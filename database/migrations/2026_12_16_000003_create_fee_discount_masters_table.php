<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fee_discount_masters')) {
            Schema::create('fee_discount_masters', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('code', 80)->nullable()->index();
                $table->string('head_name', 500);
                $table->string('term_str', 20)->default('ALL');
                $table->string('adjustment_category', 40)->default('custom_discount');
                $table->string('calculation_mode', 30)->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->string('description', 500)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->integer('display_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('student_fee_adjustments') && !Schema::hasColumn('student_fee_adjustments', 'discount_master_id')) {
            Schema::table('student_fee_adjustments', function (Blueprint $table) {
                $table->unsignedBigInteger('discount_master_id')->nullable()->after('student_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_fee_adjustments') && Schema::hasColumn('student_fee_adjustments', 'discount_master_id')) {
            Schema::table('student_fee_adjustments', function (Blueprint $table) {
                $table->dropColumn('discount_master_id');
            });
        }
        Schema::dropIfExists('fee_discount_masters');
    }
};
