<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyCollectionReportTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['mysql', 'dynamic'];

    protected function setUp(): void
    {
        $this->afterApplicationCreated(function () {
            Config::set('database.connections.dynamic.database', '2025_2026');
            DB::purge('dynamic');
        });

        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach (['2025_2026', '2026_2027'] as $db) {
            try {
                DB::table("{$db}.feesreceiptchallan")
                    ->where('str_json', 'like', '%DC_SCH_%')
                    ->delete();
                DB::table("{$db}.student_registration")
                    ->where('scholar_no', 'like', 'DC_SCH_%')
                    ->delete();
            } catch (\Throwable $e) {
                // Ignore cleanup error
            }
        }

        parent::tearDown();
    }

    public function test_unauthenticated_user_cannot_access_daily_collection_endpoints()
    {
        $this->get(route('backend.dailycollection.index'))
            ->assertRedirect('/login');

        $this->get(route('backend.dailycollection.receiptDetails', ['id' => 1]))
            ->assertRedirect('/login');

        $this->get(route('backend.dailycollection.printReceipt', ['id' => 1]))
            ->assertRedirect('/login');
    }

    public function test_daily_collection_renders_kpi_cards_filters_and_roman_classes()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $scholarNo = uniqid('DC_SCH_');
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Aarav Sharma',
            'class_name' => '05',
            'section_name' => 'Ramanujan',
            'created_at' => now(),
        ]);

        $challanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $studentId,
            'name_student' => 'Aarav Sharma',
            'old_fee_rec_no' => 'txn_dc_test_01__pay_dc_test_01',
            'is_delete' => 0,
            'str_json' => json_encode([
                'challan_id' => 'txn_dc_test_01',
                'head_name' => 'TUITION FEES,BUS FEES',
                'head_due_amount' => '3000,1500',
                'head_rec_ammount' => '3000,1500',
                'term_str' => '1st,1st',
                'name_father' => '"Mr." "Rajesh Sharma"',
                'name_classsection' => '05 "Ramanujan"',
                'name_scholarno' => $scholarNo,
                'total_dueamount' => 4500,
                'sub_total_received' => 4500,
                'payment_by_select' => 'ONLINE',
                'from_employee' => 'RAZORPAY',
                'payment_date' => '2026-12-01 11:30:00',
            ]),
        ]);

        $deletedChallanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $studentId,
            'name_student' => 'Deleted Receipt Row',
            'old_fee_rec_no' => '0',
            'is_delete' => 1,
            'str_json' => json_encode([
                'head_name' => 'TUITION FEES',
                'head_rec_ammount' => '9999',
                'name_classsection' => '05 "Ramanujan"',
                'name_scholarno' => $scholarNo,
                'sub_total_received' => 9999,
                'payment_by_select' => 'Cash',
                'payment_date' => '2026-12-01',
            ]),
        ]);

        // Test datetime string matching exact single-day filter
        $response = $this->get(route('backend.dailycollection.index', [
            'session' => '2025_2026',
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-01',
            'search' => $scholarNo,
        ]));

        $response->assertStatus(200)
            ->assertSee('Daily Collection Report')
            ->assertSee('#' . $challanId)
            ->assertSee('Aarav Sharma')
            ->assertSee($scholarNo)
            ->assertSee('V')
            ->assertSee('Ramanujan')
            ->assertSee('4,500.00')
            ->assertDontSee('Deleted Receipt Row')
            ->assertDontSee('#' . $deletedChallanId);
    }

    public function test_receipt_details_and_print_receipt_and_csv_export_work_cleanly()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $scholarNo = uniqid('DC_SCH_');
        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'scholar_no' => $scholarNo,
            'student_name' => 'Ananya Verma',
            'class_name' => '10',
            'section_name' => 'Kautilya',
            'created_at' => now(),
        ]);

        $challanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $studentId,
            'name_student' => 'Ananya Verma',
            'old_fee_rec_no' => '0',
            'is_delete' => 0,
            'str_json' => json_encode([
                'head_name' => 'TUITION FEES',
                'head_due_amount' => '8000',
                'head_rec_ammount' => '8000',
                'term_str' => '2nd',
                'name_father' => '"Mr." "Suresh Verma"',
                'name_classsection' => '10 "Kautilya"',
                'name_scholarno' => $scholarNo,
                'total_dueamount' => 8000,
                'sub_total_received' => 8000,
                'late_fees_rate_received' => 250,
                'grand_total_received' => 8250,
                'payment_by_select' => 'Cash',
                'payment_date' => '2026-11-20',
            ]),
        ]);

        // 1. Receipt Details JSON modal endpoint
        $detailsRes = $this->getJson(route('backend.dailycollection.receiptDetails', [
            'id' => $challanId,
            'session' => '2025_2026',
        ]));
        $detailsRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $challanId,
                    'student' => [
                        'name' => 'Ananya Verma',
                        'scholar_no' => $scholarNo,
                        'class_roman' => 'X',
                        'section' => 'Kautilya',
                        'class_section' => 'X - Kautilya',
                        'father_name' => 'Mr. Suresh Verma',
                    ],
                    'totals' => [
                        'amount_received' => 8250,
                    ],
                ],
            ]);

        // 2. Standalone Print Receipt page
        $printRes = $this->get(route('backend.dailycollection.printReceipt', [
            'id' => $challanId,
            'session' => '2025_2026',
        ]));
        $printRes->assertStatus(200)
            ->assertSee('Ananya Verma')
            ->assertSee($scholarNo)
            ->assertSee('X - Kautilya')
            ->assertSee('Mr. Suresh Verma')
            ->assertSee('LATE FEES')
            ->assertSee('8,250.00')
            ->assertSee('Eight Thousand Two Hundred Fifty Rupees Only');

        // 3. CSV export
        $csvRes = $this->get(route('backend.dailycollection.export', [
            'session' => '2025_2026',
            'from_date' => '2026-11-20',
            'to_date' => '2026-11-20',
            'search' => $scholarNo,
        ]));
        $csvRes->assertStatus(200);
        $csvBody = $csvRes->streamedContent();
        $this->assertStringContainsString($scholarNo, $csvBody);
        $this->assertStringContainsString('Ananya Verma', $csvBody);
        $this->assertStringContainsString(',X,Kautilya,', $csvBody);
        $this->assertStringContainsString('8250.00', $csvBody);
    }
}
