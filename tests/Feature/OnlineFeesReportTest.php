<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnlineFeesReportTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['mysql', 'dynamic'];
    protected string $activeDb = '2025_2026';
    protected array $pgSettingsBackup = [];

    protected function setUp(): void
    {
        $this->afterApplicationCreated(function () {
            Config::set('database.connections.mysql.database', $this->activeDb);
            Config::set('database.connections.dynamic.database', $this->activeDb);
            DB::purge('mysql');
            DB::purge('dynamic');

            foreach (['2025_2026', '2026_2027'] as $db) {
                $this->pgSettingsBackup[$db] = DB::table("{$db}.payment_gateway_settings")
                    ->get()
                    ->map(fn($r) => (array) $r)
                    ->all();
            }
        });

        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach (['2025_2026', '2026_2027'] as $db) {
            DB::table("{$db}.online_payment_gateway_meta")
                ->where('transaction_id', 'like', 'txn_rpt_%')
                ->orWhereIn('razorpay_payment_id', ['pay_fail_777', 'pay_flt_99', 'pay_rpt_111'])
                ->delete();
            DB::table("{$db}.feesreceiptchallan")
                ->where('recpt_chain', 'REC-2026-9001')
                ->orWhere('old_fee_rec_no', 'like', 'txn_rpt_%')
                ->delete();
            DB::table("{$db}.student_online_fee_payments")
                ->where('transaction_id', 'like', 'txn_rpt_%')
                ->orWhere('transaction_id', 'like', 'txn_old_route_%')
                ->delete();
            DB::table("{$db}.student_registration")
                ->where('scholar_no', 'like', 'RPT_SCH_%')
                ->orWhere('scholar_no', 'like', 'OLD_RPT_%')
                ->orWhere('scholar_no', 'like', 'ADM_RPT_%')
                ->delete();

            if (isset($this->pgSettingsBackup[$db])) {
                DB::table("{$db}.payment_gateway_settings")->delete();
                if (!empty($this->pgSettingsBackup[$db])) {
                    DB::table("{$db}.payment_gateway_settings")->insert($this->pgSettingsBackup[$db]);
                }
            }
        }

        parent::tearDown();
    }

    protected function createAdminUser(): User
    {
        $existing = User::where('type', 'a')->first();
        if ($existing) {
            return $existing;
        }

        $id = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'type' => 'a',
            'scholar_no' => 'ADM_RPT_' . uniqid(),
            'student_name' => 'Report Admin',
            'password' => bcrypt('secret123'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    public function test_unauthenticated_user_cannot_access_online_fees_report()
    {
        $response = $this->get(route('online-fees-report'));
        $response->assertStatus(302);
    }

    public function test_report_aggregates_multi_item_transaction_without_duplicates_and_calculates_summary()
    {
        $admin = $this->createAdminUser();

        $scholarNo = 'RPT_SCH_101_' . uniqid();
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Aarav Sharma',
            'class_name' => '05',
            'section_name' => 'Kautilya',
            'session_name' => '2025_2026',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paidTxn = 'txn_rpt_paid_' . uniqid();
        $pendingTxn = 'txn_rpt_pend_' . uniqid();

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            [
                'transaction_id' => $paidTxn,
                'order_id' => 'order_rpt_1',
                'student_id' => $studentId,
                'fee_term' => '1st',
                'fee_account' => 'TUITION FEES',
                'fees_due' => 12000,
                'allocated_amount' => 12000,
                'remaining_amount' => 0,
                'status' => 'paid',
                'payment_date' => '2026-11-15 10:30:00',
                'payment_gateway_transaction_id' => 'pay_rpt_111',
                'created_at' => '2026-11-15 10:29:00',
                'updated_at' => now(),
                'late_fee' => 0,
                'discount' => 0,
                'lumsum' => 0,
            ],
            [
                'transaction_id' => $paidTxn,
                'order_id' => 'order_rpt_1',
                'student_id' => $studentId,
                'fee_term' => '1st',
                'fee_account' => 'BUS FEES',
                'fees_due' => 4500,
                'allocated_amount' => 4500,
                'remaining_amount' => 0,
                'status' => 'paid',
                'payment_date' => '2026-11-15 10:30:00',
                'payment_gateway_transaction_id' => 'pay_rpt_111',
                'created_at' => '2026-11-15 10:29:00',
                'updated_at' => now(),
                'late_fee' => 0,
                'discount' => 0,
                'lumsum' => 0,
            ],
            [
                'transaction_id' => $pendingTxn,
                'order_id' => 'order_rpt_2',
                'student_id' => $studentId,
                'fee_term' => '2nd',
                'fee_account' => 'TUITION FEES',
                'fees_due' => 12000,
                'allocated_amount' => 12000,
                'remaining_amount' => 0,
                'status' => 'pending',
                'payment_date' => null,
                'payment_gateway_transaction_id' => '',
                'created_at' => '2026-11-16 11:00:00',
                'updated_at' => now(),
                'late_fee' => 0,
                'discount' => 0,
                'lumsum' => 0,
            ],
        ]);

        DB::connection('dynamic')->table('feesreceiptchallan')->insert([
            'student_id' => $studentId,
            'name_student' => 'Aarav Sharma',
            'old_fee_rec_no' => $paidTxn . '__pay_rpt_111',
            'recpt_chain' => 'REC-2026-9001',
            'str_json' => json_encode(['payment_by_select' => 'ONLINE', 'challan_id' => $paidTxn]),
            'is_delete' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('online-fees-report', [
            'session' => $this->activeDb,
            'admission_no' => $scholarNo,
        ]));

        $response->assertStatus(200);
        $response->assertViewIs('backend.online_fees_report.index');
        $response->assertViewHas('summary', function ($summary) {
            return $summary['total_transactions'] === 2
                && $summary['successful_count'] === 1
                && abs($summary['total_collection'] - 16500.0) < 0.01
                && $summary['pending_count'] === 1
                && abs($summary['pending_amount'] - 12000.0) < 0.01;
        });

        $response->assertSee('Aarav Sharma');
        $response->assertSee('REC-2026-9001');
        $response->assertSee('16,500.00');
        $response->assertSee('btn-toggle-breakdown');
        $response->assertSee('Fee Components Breakdown');
        $response->assertSee($paidTxn);
        $response->assertSee('Scholar No.:');
        $response->assertDontSee('Ord:');
    }

    public function test_combined_filters_and_csv_export()
    {
        $admin = $this->createAdminUser();

        $scholarNo = 'RPT_SCH_202_' . uniqid();
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Meera Joshi',
            'class_name' => '08',
            'section_name' => 'Aryabhatta',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $txn = 'txn_rpt_flt_' . uniqid();
        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => $txn,
            'order_id' => 'order_flt_99',
            'student_id' => $studentId,
            'fee_term' => '3rd',
            'fee_account' => 'LUNCH FEES',
            'fees_due' => 4000,
            'allocated_amount' => 4000,
            'remaining_amount' => 0,
            'status' => 'paid',
            'payment_date' => '2026-11-20 14:15:00',
            'payment_gateway_transaction_id' => 'pay_flt_99',
            'created_at' => '2026-11-20 14:14:00',
            'updated_at' => now(),
            'late_fee' => 0,
            'discount' => 0,
            'lumsum' => 0,
        ]);

        DB::connection('dynamic')->table('online_payment_gateway_meta')->insert([
            'transaction_id' => $txn,
            'razorpay_payment_id' => 'pay_flt_99',
            'razorpay_order_id' => 'order_flt_99',
            'gateway_status' => 'captured',
            'payment_method' => 'upi',
            'method_detail' => 'meera@okicici',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->actingAs($admin)->get(route('online-fees-report', [
            'session' => $this->activeDb,
            'from_date' => '2026-11-19',
            'to_date' => '2026-11-21',
            'class_name' => '08',
            'section_name' => 'Aryabhatta',
            'student_name' => 'Meera',
            'admission_no' => $scholarNo,
            'status' => 'paid',
            'payment_method' => 'upi',
            'search_txn' => 'pay_flt_99',
        ]));

        $res->assertStatus(200);
        $res->assertViewHas('summary', fn($s) => $s['total_transactions'] === 1 && abs($s['total_collection'] - 4000.0) < 0.01);

        $resMiss = $this->actingAs($admin)->get(route('online-fees-report', [
            'session' => $this->activeDb,
            'admission_no' => $scholarNo,
            'payment_method' => 'card',
        ]));
        $resMiss->assertStatus(200);
        $resMiss->assertViewHas('summary', fn($s) => $s['total_transactions'] === 0);

        $csvResponse = $this->actingAs($admin)->get(route('online-fees-report.export', [
            'session' => $this->activeDb,
            'admission_no' => $scholarNo,
        ]));
        $csvResponse->assertStatus(200);
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Meera Joshi', $csvContent);
        $this->assertStringContainsString('pay_flt_99', $csvContent);
        $this->assertStringContainsString('UPI', $csvContent);
    }

    public function test_transaction_details_and_gateway_sync_detects_failed_payment()
    {
        $admin = $this->createAdminUser();

        $gatewayService = app(PaymentGatewayService::class);
        $gatewayService->setSetting('razorpay', 'mode', 'live', false);
        $gatewayService->setSetting('razorpay', 'live_key_id', 'rzp_live_rpt_key', false);
        $gatewayService->setSetting('razorpay', 'live_key_secret', 'rzp_live_rpt_secret', true);

        $scholarNo = 'RPT_SCH_303_' . uniqid();
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Rohan Verma',
            'class_name' => '10',
            'section_name' => 'Ramanujan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $failedTxn = 'txn_rpt_fail_' . uniqid();
        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => $failedTxn,
            'order_id' => 'order_fail_777',
            'student_id' => $studentId,
            'fee_term' => '1st',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 8000,
            'allocated_amount' => 8000,
            'remaining_amount' => 0,
            'status' => 'pending',
            'payment_date' => null,
            'payment_gateway_transaction_id' => '',
            'created_at' => now(),
            'updated_at' => now(),
            'late_fee' => 0,
            'discount' => 0,
            'lumsum' => 0,
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders/order_fail_777/payments' => Http::response([
                'items' => [
                    [
                        'id' => 'pay_fail_777',
                        'order_id' => 'order_fail_777',
                        'status' => 'failed',
                        'method' => 'card',
                        'card' => ['network' => 'Visa', 'type' => 'debit', 'last4' => '4242'],
                        'email' => 'parent@example.com',
                        'contact' => '+919876543210',
                        'error_code' => 'BAD_REQUEST_ERROR',
                        'error_description' => 'Payment failed due to insufficient funds.',
                    ],
                ],
            ], 200),
        ]);

        $detailRes = $this->actingAs($admin)->getJson(route('online-fees-report.details', [
            'transactionId' => $failedTxn,
            'session' => $this->activeDb,
        ]));

        $detailRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.student.name', 'Rohan Verma')
            ->assertJsonPath('data.payment.status', 'failed')
            ->assertJsonPath('data.payment.method.code', 'card')
            ->assertJsonPath('data.payment.error_description', 'Payment failed due to insufficient funds.');

        $reportRes = $this->actingAs($admin)->get(route('online-fees-report', [
            'session' => $this->activeDb,
            'admission_no' => $scholarNo,
            'status' => 'failed',
        ]));
        $reportRes->assertStatus(200);
        $reportRes->assertViewHas('summary', fn($s) => $s['failed_count'] === 1 && abs($s['failed_amount'] - 8000.0) < 0.01);
    }

    public function test_existing_student_online_fees_uses_dynamic_db_and_full_date_range()
    {
        $admin = $this->createAdminUser();

        $scholarNo = 'OLD_RPT_' . uniqid();
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Legacy Route Student',
            'class_name' => '06',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => 'txn_old_route_' . uniqid(),
            'student_id' => $studentId,
            'fee_term' => '1st',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 5000,
            'allocated_amount' => 5000,
            'remaining_amount' => 0,
            'status' => 'pending',
            'payment_date' => null,
            'payment_gateway_transaction_id' => '',
            'created_at' => '2026-11-30 18:15:00',
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->withUnencryptedCookie('selectedYear', $this->activeDb)
            ->get(route('student-online-fees', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
                'status' => 'all',
                'search' => 'search',
            ]));

        $response->assertStatus(200);
        $response->assertSee('Legacy Route Student');
    }
}
