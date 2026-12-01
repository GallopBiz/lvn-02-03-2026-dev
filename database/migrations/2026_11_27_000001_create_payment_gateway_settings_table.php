<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connections = ['mysql', 'dynamic'];
        foreach ($connections as $conn) {
            try {
                $this->createTableOnConnection($conn);
            } catch (\Throwable $e) {
                // Ignore connection errors if connection not configured
            }
        }

        // Migrate across active session databases (e.g., 2025_2026, 2026_2027)
        try {
            $databases = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($databases as $dbObj) {
                $dbName = array_values((array) $dbObj)[0];
                try {
                    $this->createTableOnDatabase($dbName);
                } catch (\Throwable $e) {
                    // Ignore database errors
                }
            }
        } catch (\Throwable $e) {
            // Ignore if SHOW DATABASES not permitted
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $connections = ['mysql', 'dynamic'];
        foreach ($connections as $conn) {
            try {
                Schema::connection($conn)->dropIfExists('payment_gateway_settings');
                if (Schema::connection($conn)->hasColumn('student_online_fee_payments', 'order_id')) {
                    Schema::connection($conn)->table('student_online_fee_payments', function (Blueprint $table) {
                        $table->dropColumn('order_id');
                    });
                }
            } catch (\Throwable $e) {
                // Ignore
            }
        }
    }

    protected function createTableOnConnection(string $conn): void
    {
        if (!Schema::connection($conn)->hasTable('payment_gateway_settings')) {
            Schema::connection($conn)->create('payment_gateway_settings', function (Blueprint $table) {
                $table->id();
                $table->string('gateway', 30)->index();
                $table->string('key_name', 60);
                $table->text('key_value')->nullable();
                $table->boolean('is_secret')->default(true);
                $table->timestamps();

                $table->unique(['gateway', 'key_name']);
            });
        }

        if (Schema::connection($conn)->hasTable('student_online_fee_payments')) {
            if (!Schema::connection($conn)->hasColumn('student_online_fee_payments', 'order_id')) {
                Schema::connection($conn)->table('student_online_fee_payments', function (Blueprint $table) {
                    $table->string('order_id', 100)->nullable()->after('transaction_id')->index();
                });
            }
        }
    }

    protected function createTableOnDatabase(string $dbName): void
    {
        $originalDynamicDb = Config::get('database.connections.dynamic.database');
        try {
            Config::set('database.connections.dynamic.database', $dbName);
            DB::purge('dynamic');
            $this->createTableOnConnection('dynamic');
        } finally {
            Config::set('database.connections.dynamic.database', $originalDynamicDb);
            DB::purge('dynamic');
        }
    }
};
