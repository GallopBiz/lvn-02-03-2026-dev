<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicPageClassResolutionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'database.connections.dynamic' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('mysql');
        DB::purge('dynamic');

        $this->createPublicSchema('mysql');
        $this->createPublicSchema('dynamic');
    }

    private function createPublicSchema(string $conn): void
    {
        Schema::connection($conn)->create('student_registration', function (Blueprint $t) {
            $t->increments('id');
            $t->string('scholar_no')->nullable();
            $t->string('student_name')->nullable();
            $t->string('class_name')->nullable();
            $t->string('session_name')->nullable();
            $t->text('json_str')->nullable();
        });

        Schema::connection($conn)->create('generate_duechartstatus', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->string('class_name')->nullable();
            $t->string('amount')->nullable();
            $t->text('json_str')->nullable();
        });

        Schema::connection($conn)->create('feesreceiptchallan', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->text('str_json')->nullable();
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('late_fees_master', function (Blueprint $t) {
            $t->increments('id');
            $t->decimal('late_fees_amount', 10, 2)->default(0);
            $t->integer('from_amount')->nullable();
            $t->integer('to_amount')->nullable();
            $t->string('upto')->nullable();
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('student_late_fee_adjustments', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->string('term_str')->nullable();
            $t->decimal('waive_amount', 10, 2)->default(0);
            $t->string('status')->default('active');
        });

        Schema::connection($conn)->create('account_annual_defaulter_student', function (Blueprint $t) {
            $t->increments('id');
            $t->string('scholar_no')->nullable();
            $t->string('status')->nullable();
            $t->decimal('total', 10, 2)->default(0);
        });

        DB::connection($conn)->table('late_fees_master')->insert([
            'id' => 1,
            'late_fees_amount' => 0,
            'from_amount' => 0,
            'to_amount' => 0,
            'is_delete' => 0,
        ]);
    }

    public function test_public_page_prefers_current_session_class_and_ignores_stale_due_chart_class_across_desktop_and_mobile(): void
    {
        $subJson = [
            'fees_date' => ['2026-04-01'],
            'account_name' => ['TUITION FEES'],
            'fees' => ['9000'],
            'orig_fees' => ['9000'],
            'due_date' => ['2099-05-05'],
            'term' => ['1st'],
        ];

        // Legacy session (dynamic) still holds KG2
        DB::connection('dynamic')->table('student_registration')->insert([
            'id' => 10143,
            'scholar_no' => '7354',
            'student_name' => 'Swara Majrekar',
            'class_name' => 'KG2',
            'session_name' => '2025_2026',
            'json_str' => json_encode([]),
        ]);
        DB::connection('dynamic')->table('generate_duechartstatus')->insert([
            'id' => 92,
            'student_id' => 10143,
            'class_name' => 'KG2',
            'amount' => '9000',
            'json_str' => json_encode([[
                'id' => 92,
                'class_name' => 'KG2',
                'json_str' => json_encode($subJson),
            ]]),
        ]);

        // Active current session (mysql) has Swara in 1st (01), even with stale KG2 + 01 rows in due chart
        DB::connection('mysql')->table('student_registration')->insert([
            'id' => 20143,
            'scholar_no' => '7354',
            'student_name' => 'Swara Majrekar',
            'class_name' => '01',
            'session_name' => '2026_2027',
            'json_str' => json_encode([]),
        ]);
        DB::connection('mysql')->table('generate_duechartstatus')->insert([
            [
                'id' => 1,
                'student_id' => 20143,
                'class_name' => 'KG2',
                'amount' => '9000',
                'json_str' => json_encode([[
                    'id' => 1,
                    'class_name' => 'KG2',
                    'json_str' => json_encode($subJson),
                ]]),
            ],
            [
                'id' => 2,
                'student_id' => 20143,
                'class_name' => '01',
                'amount' => '9000',
                'json_str' => json_encode([[
                    'id' => 2,
                    'class_name' => '01',
                    'json_str' => json_encode($subJson),
                ]]),
            ],
        ]);

        // Desktop User-Agent
        $desktopRes = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/126.0.0.0',
        ])->post('/public-page', ['scholar_id' => '7354']);

        $desktopRes->assertOk()
            ->assertSee('Swara Majrekar')
            ->assertSee('<h3>I</h3>', false)
            ->assertDontSee('KG-II');

        // Mobile User-Agent
        $mobileRes = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36',
        ])->post('/public-page', ['scholar_id' => '7354']);

        $mobileRes->assertOk()
            ->assertSee('Swara Majrekar')
            ->assertSee('<h3>I</h3>', false)
            ->assertDontSee('KG-II');

        $this->assertSame(1, substr_count($mobileRes->getContent(), '<span class="meta-label">Class</span>'));
    }
}
