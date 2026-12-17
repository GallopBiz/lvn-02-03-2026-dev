<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('student_fee_adjustment_logs')) {
            Schema::create('student_fee_adjustment_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('adjustment_id')->index();
                $table->unsignedBigInteger('student_id')->index();
                $table->string('action', 30);
                $table->text('before_payload')->nullable();
                $table->text('after_payload')->nullable();
                $table->string('remarks', 500)->nullable();
                $table->unsignedBigInteger('acted_by')->nullable();
                $table->string('acted_by_name', 120)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_fee_adjustment_logs');
    }
};
