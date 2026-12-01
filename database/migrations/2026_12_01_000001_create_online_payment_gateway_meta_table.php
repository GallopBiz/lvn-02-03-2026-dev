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
                $this->createMetaTableOnConnection($conn);
            } catch (\Throwable $e) {
                // Ignore if connection is unavailable
            }
        }

        try {
            $databases = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($databases as $dbObj) {
                $dbName = array_values((array) $dbObj)[0];
                try {
                    $this->createMetaTableOnDatabase($dbName);
                } catch (\Throwable $e) {
                    // Ignore database errors
                }
            }
        } catch (\Throwable $e) {
            // Ignore if SHOW DATABASES is restricted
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
                Schema::connection($conn)->dropIfExists('online_payment_gateway_meta');
            } catch (\Throwable $e) {
                // Ignore
            }
        }
    }

    protected function createMetaTableOnConnection(string $conn): void
    {
        if (!Schema::connection($conn)->hasTable('online_payment_gateway_meta')) {
            Schema::connection($conn)->create('online_payment_gateway_meta', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_id', 255)->unique();
                $table->string('razorpay_payment_id', 150)->nullable()->index();
                $table->string('razorpay_order_id', 150)->nullable()->index();
                $table->string('gateway_status', 40)->nullable()->index();
                $table->string('payment_method', 40)->nullable()->index();
                $table->string('method_detail', 150)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('contact', 40)->nullable();
                $table->decimal('razorpay_fee', 10, 2)->nullable();
                $table->decimal('razorpay_tax', 10, 2)->nullable();
                $table->decimal('amount_refunded', 10, 2)->nullable();
                $table->string('error_code', 100)->nullable();
                $table->text('error_description')->nullable();
                $table->longText('raw_payload')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function createMetaTableOnDatabase(string $dbName): void
    {
        $originalDynamicDb = Config::get('database.connections.dynamic.database');
        try {
            Config::set('database.connections.dynamic.database', $dbName);
            DB::purge('dynamic');
            $this->createMetaTableOnConnection('dynamic');
        } finally {
            Config::set('database.connections.dynamic.database', $originalDynamicDb);
            DB::purge('dynamic');
        }
    }
};
