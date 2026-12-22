<?php

namespace Tests\Feature;

use App\Models\Student_registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerViewReceiptConsistencyTest extends TestCase
{
    protected $adminUser;
    protected $student;
    protected $createdDueChartIds = [];
    protected $createdChallanIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('type', 'a')->first() ?? User::first();
        if (!$this->adminUser) {
            $this->adminUser = User::create([
                'student_name' => 'Admin Fee Tester',
                'form_number' => 'ADMIN_FEE_' . time(),
                'password' => bcrypt('password'),
                'type' => 'a',
                'role' => 'admin',
            ]);
        }

        $this->student = Student_registration::create([
            'form_number' => 'TEST_BUS_' . time(),
            'scholar_no' => 'T5967_' . rand(100, 999),
            'student_name' => 'Bus Fee Consistency Student',
            'class_name' => '08',
            'section_name' => 'Aryabhatta',
            'registration_date' => '2025-04-01',
            'is_delete' => 0,
            'json_str' => json_encode([
                'studentname' => 'Bus Fee Consistency Student',
                'fathername' => 'Test Father',
                'classname' => '08',
                'scholar_no' => '5967',
            ]),
        ]);

        $structure = [
            'fees_date' => ['2025-04-01', '2025-04-01', '2025-04-01'],
            'account_name' => ['LUNCH FEES', 'TUITION FEES', 'BUS FEES'],
            'fees' => ['4000', '10000', '18000'],
            'due_date' => ['2025-05-05', '2025-05-05', '2025-05-05'],
            'term' => ['1st', '1st', '1st'],
        ];

        $outerJson = json_encode([
            [
                'id' => 1,
                'class_name' => '08',
                'json_str' => json_encode($structure),
            ],
        ]);

        $dueId = DB::connection('dynamic')->table('generate_duechartstatus')->insertGetId([
            'student_id' => $this->student->id,
            'class_name' => '08',
            'session_name' => '2025_2026',
            'status' => 'g',
            'amount' => 32000,
            'json_str' => $outerJson,
        ]);
        $this->createdDueChartIds[] = $dueId;

        // Challan 1 (due_upto = 05-05-2025): Lunch 4000 + Tuition 10000 + Bus 6000 = 20000
        $challan1Id = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $this->student->id,
            'due_upto' => '05-05-2025',
            'name_student' => $this->student->student_name,
            'is_delete' => 0,
            'str_json' => json_encode([
                'head_name' => 'LUNCH FEES,TUITION FEES,BUS FEES',
                'head_due_amount' => '4000,10000,18000',
                'head_rec_ammount' => '4000,10000,6000',
                'term_str' => '1st,1st,1st',
                'head_to_date' => '2025-04-01,2025-04-01,2025-04-01',
                'head_due_date' => '2025-05-05,2025-05-05,2025-05-05',
                'by_cash' => '20000',
                'sub_total_due' => '32000',
                'sub_total_received' => '20000',
                'total_received' => '20000',
                'balance_f' => '12000',
                'grand_total_due' => '32000',
                'grand_total_received' => '20000',
                'balance_due' => '12000',
                'payment_by_select' => 'Cash',
                'from_employee' => 'Admin',
                'payment_date' => '2025-05-05',
                'advance_received' => 0,
                'discount' => [],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdChallanIds[] = $challan1Id;

        // Challan 2 (different due_upto = 05-08-2025): only BUS FEES at index 0 -> paid 6000 (total Bus paid = 12000, remaining = 6000)
        $challan2Id = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $this->student->id,
            'due_upto' => '05-08-2025',
            'name_student' => $this->student->student_name,
            'is_delete' => 0,
            'str_json' => json_encode([
                'head_name' => 'BUS FEES',
                'head_due_amount' => '12000',
                'head_rec_ammount' => '6000',
                'term_str' => '1st',
                'head_to_date' => '2025-04-01',
                'head_due_date' => '2025-05-05',
                'by_cash' => '6000',
                'sub_total_due' => '12000',
                'sub_total_received' => '6000',
                'total_received' => '6000',
                'balance_f' => '',
                'grand_total_due' => '12000',
                'grand_total_received' => '6000',
                'balance_due' => '',
                'payment_by_select' => 'ONLINE',
                'from_employee' => 'RAZORPAY',
                'payment_date' => '2025-08-05',
                'advance_received' => 0,
                'discount' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdChallanIds[] = $challan2Id;

        // Deleted Challan (must be ignored even for the same due_upto)
        $deletedChallanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $this->student->id,
            'due_upto' => '05-08-2025',
            'name_student' => $this->student->student_name,
            'is_delete' => 1,
            'str_json' => json_encode([
                'head_name' => 'BUS FEES',
                'head_due_amount' => '6000',
                'head_rec_ammount' => '6000',
                'term_str' => '1st',
                'head_to_date' => '2025-04-01',
                'head_due_date' => '2025-05-05',
                'by_cash' => '6000',
                'sub_total_due' => '6000',
                'sub_total_received' => '6000',
                'payment_by_select' => 'Cash',
                'payment_date' => '2025-08-10',
                'advance_received' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdChallanIds[] = $deletedChallanId;
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdChallanIds)) {
            DB::connection('dynamic')->table('feesreceiptchallan')
                ->whereIn('id', $this->createdChallanIds)
                ->delete();
        }
        if (!empty($this->createdDueChartIds)) {
            DB::connection('dynamic')->table('generate_duechartstatus')
                ->whereIn('id', $this->createdDueChartIds)
                ->delete();
        }
        if ($this->student) {
            DB::connection('dynamic')->table('student_registration')
                ->where('id', $this->student->id)
                ->delete();
        }

        parent::tearDown();
    }

    public function test_ledger_view_receipt_matches_frontend_remaining_bus_fee()
    {
        $challan2Id = $this->createdChallanIds[1];

        // 1. Frontend receipt/challan endpoint (get_student_fees_struct)
        $frontendResp = $this->actingAs($this->adminUser)->post('/get_student_fees_struct', [
            'student_id' => $this->student->id,
            'date' => '05-08-2025',
        ]);
        $frontendResp->assertStatus(200);
        $frontendJson = json_decode($frontendResp->getContent(), true);
        $frontendBus = collect($frontendJson['due_chart_data'])->firstWhere('head_name', 'BUS FEES');

        $this->assertNotNull($frontendBus);
        $this->assertEquals(18000, (float) $frontendBus['head_due_amount']);
        $this->assertEquals(12000, (float) $frontendBus['head_rec_ammount']);
        $this->assertEquals(6000, (float) $frontendBus['head_due_amount'] - (float) $frontendBus['head_rec_ammount']);

        // 2. Ledger View Receipt endpoint (get_student_fees_struct_view)
        $ledgerViewResp = $this->actingAs($this->adminUser)->post('/get_student_fees_struct_view', [
            'student_id' => $this->student->id,
            'date' => '05-08-2025',
            'challan_id' => $challan2Id,
        ]);
        $ledgerViewResp->assertStatus(200);
        $ledgerJson = json_decode($ledgerViewResp->getContent(), true);
        $ledgerBus = collect($ledgerJson['due_chart_data'])->firstWhere('head_name', 'BUS FEES');

        $this->assertNotNull($ledgerBus);
        $this->assertEquals(18000, (float) $ledgerBus['head_total_amount']);
        $this->assertEquals(6000, (float) $ledgerBus['head_due_amount']);
        $this->assertEquals(6000, (float) $ledgerBus['head_rec_ammount']);
        $this->assertEquals(12000, (float) $ledgerBus['cumulative_paid']);
        $this->assertEquals(6000, (float) $ledgerBus['remaining_amount']);
        $this->assertEquals(6000, (float) $ledgerJson['all_value']['balance_f']);
        $this->assertEquals(6000, (float) $ledgerJson['all_value']['balance_due']);
        $this->assertEquals(6000, (float) $ledgerJson['all_value']['sub_total_due']);
        $this->assertEquals(6000, (float) $ledgerJson['all_value']['grand_total_due']);
        $this->assertEquals('6000', (string) $ledgerJson['all_value']['by_cash']);

        // 3. Search Student Ledger View button passes challan_id and View Receipt keeps original 6-column design
        $ledgerPageResp = $this->actingAs($this->adminUser)->post('/search-student-ledger', [
            'student_id' => $this->student->id,
        ]);
        $ledgerPageResp->assertStatus(200);
        $ledgerPageResp->assertSee('name="challan_id" value="' . $challan2Id . '"', false);

        $viewReceiptPageResp = $this->actingAs($this->adminUser)->post('/student-ledger-receipt-challan', [
            'student_id' => $this->student->id,
            'class_name' => '08',
            'due_upto' => '05-08-2025',
            'challan_id' => $challan2Id,
        ]);
        $viewReceiptPageResp->assertStatus(200);
        $viewReceiptPageResp->assertSee('Due Ammount');
        $viewReceiptPageResp->assertDontSee('Remaining Amount');
        $viewReceiptPageResp->assertSee('id="challan_id_led" class="disabled" value="' . $challan2Id . '"', false);
    }

    public function test_ledger_view_receipt_preserves_submitted_fees_not_in_due_chart()
    {
        // Simulate a student whose promoted due chart removed BUS FEES, while challan already paid BUS FEES & LATE FEES
        $promotedStructure = [
            'fees_date' => ['2025-04-01'],
            'account_name' => ['TUITION FEES'],
            'fees' => ['10000'],
            'due_date' => ['2025-05-05'],
            'term' => ['1st'],
        ];
        $dueId = DB::connection('dynamic')->table('generate_duechartstatus')->insertGetId([
            'student_id' => $this->student->id,
            'class_name' => '08',
            'session_name' => '2025_2026',
            'status' => 'g',
            'amount' => 10000,
            'json_str' => json_encode([['id' => 2, 'class_name' => '08', 'json_str' => json_encode($promotedStructure)]]),
        ]);
        $this->createdDueChartIds[] = $dueId;

        $lateChallanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $this->student->id,
            'due_upto' => '05-11-2025',
            'name_student' => $this->student->student_name,
            'is_delete' => 0,
            'str_json' => json_encode([
                'head_name' => 'LATE FEES',
                'head_due_amount' => '250',
                'head_rec_ammount' => '250',
                'term_str' => '1st',
                'head_to_date' => '',
                'head_due_date' => '',
                'by_cash' => '250',
                'sub_total_due' => '250',
                'sub_total_received' => '250',
                'payment_by_select' => 'Cash',
                'from_employee' => 'Admin',
                'payment_date' => '2025-11-05',
                'advance_received' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdChallanIds[] = $lateChallanId;

        $resp = $this->actingAs($this->adminUser)->post('/get_student_fees_struct_view', [
            'student_id' => $this->student->id,
            'date' => '05-11-2025',
            'challan_id' => $lateChallanId,
        ]);
        $resp->assertStatus(200);
        $json = json_decode($resp->getContent(), true);

        $lateRow = collect($json['due_chart_data'])->firstWhere('head_name', 'LATE FEES');
        $this->assertNotNull($lateRow);
        $this->assertEquals(250, (float) $lateRow['head_rec_ammount']);
        $this->assertEquals(0, (float) $lateRow['remaining_amount']);
        $this->assertEquals(6000, (float) $json['all_value']['balance_f']);

        // Verify get_student_info safely handles missing fathername / json_str
        DB::connection('dynamic')->table('student_registration')
            ->where('id', $this->student->id)
            ->update(['json_str' => null]);
        $infoResp = $this->actingAs($this->adminUser)->post('/get_student_info', [
            'student_id' => $this->student->id,
        ]);
        $infoResp->assertStatus(200);
        $infoJson = json_decode($infoResp->getContent(), true);
        $this->assertIsArray($infoJson);
        $this->assertEquals($this->student->student_name, $infoJson['student_name']);
    }
}
