<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\EnsureStaffReportAccess;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentLedgerCalculationTest extends TestCase
{
    protected array $createdStudentIds = [];
    protected array $createdDueChartIds = [];
    protected array $createdTotalNextYearIds = [];
    protected array $createdChallanIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckMenuPermission::class, EnsureStaffReportAccess::class]);
        Config::set('database.connections.dynamic.database', '2025_2026');
        DB::purge('dynamic');
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdChallanIds)) {
            DB::connection('dynamic')->table('feesreceiptchallan')->whereIn('id', $this->createdChallanIds)->delete();
        }
        if (!empty($this->createdTotalNextYearIds)) {
            DB::connection('dynamic')->table('totalnextyear')->whereIn('id', $this->createdTotalNextYearIds)->delete();
        }
        if (!empty($this->createdDueChartIds)) {
            DB::connection('dynamic')->table('generate_duechartstatus')->whereIn('id', $this->createdDueChartIds)->delete();
        }
        if (!empty($this->createdStudentIds)) {
            DB::connection('dynamic')->table('student_registration')->whereIn('id', $this->createdStudentIds)->delete();
        }

        parent::tearDown();
    }

    public function test_ledger_excludes_duplicate_duecharts_caution_in_cr_and_future_term_mismatch(): void
    {
        Carbon::setTestNow('2026-12-14 12:00:00');

        try {
            $admin = User::where('type', 'a')->first() ?? User::first();
            if (!$admin) {
                $this->markTestSkipped('Admin user fixture missing.');
            }
            $this->actingAs($admin);

            $scholarNo = 'TLED_' . rand(100000, 999999);
            $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
                'scholar_no' => $scholarNo,
                'student_name' => 'Ledger Accuracy Test Student',
                'class_name' => '01',
                'section_name' => 'Aryabhatta',
                'json_str' => json_encode(['batch' => '2026_2027', 'scholar_no' => $scholarNo]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->createdStudentIds[] = $studentId;

            // Old class due chart (should NOT stack on top of current class 01 due chart)
            $this->createdDueChartIds[] = DB::connection('dynamic')->table('generate_duechartstatus')->insertGetId([
                'student_id' => $studentId,
                'class_name' => 'KG2',
                'status' => 'g',
                'amount' => 66800,
                'session_name' => '"2025_2026"',
                'json_str' => json_encode([[
                    'json_str' => json_encode([
                        'fees_date' => ['01-04-2025'],
                        'account_name' => ['TUITION FEES'],
                        'fees' => ['66800'],
                        'due_date' => ['05-05-2025'],
                        'term' => ['1st'],
                    ]),
                ]]),
            ]);

            // Current class 01 due chart = 50,000 (including 4th installment dated 01-01-2027)
            $this->createdDueChartIds[] = DB::connection('dynamic')->table('generate_duechartstatus')->insertGetId([
                'student_id' => $studentId,
                'class_name' => '01',
                'status' => 'g',
                'amount' => 50000,
                'session_name' => '"2026_2027"',
                'json_str' => json_encode([[
                    'json_str' => json_encode([
                        'fees_date' => ['01-04-2026', '01-07-2026', '01-10-2026', '01-01-2027'],
                        'account_name' => ['TUITION FEES', 'TUITION FEES', 'TUITION FEES', 'TUITION FEES'],
                        'fees' => ['14000', '14000', '14000', '8000'],
                        'due_date' => ['05-05-2026', '05-08-2026', '05-11-2026', '05-02-2027'],
                        'term' => ['1st', '2nd', '3rd', '4th'],
                    ]),
                ]]),
            ]);

            // Admission receipt in totalnextyear: 15,000 Admission + 1,000 Alumni + 3,000 Caution Money = 19,000
            $this->createdTotalNextYearIds[] = DB::connection('dynamic')->table('totalnextyear')->insertGetId([
                'scholar_no' => $scholarNo,
                'fees_date' => '2026-03-10',
                'due_date' => '2026-03-31',
                'totalnextyear' => 19000,
                'account_name' => 'ADMISSION FEES',
                'fees' => 15000,
                'receipt_number' => '209',
            ]);
            $this->createdTotalNextYearIds[] = DB::connection('dynamic')->table('totalnextyear')->insertGetId([
                'scholar_no' => $scholarNo,
                'fees_date' => '2026-03-10',
                'due_date' => '2026-03-31',
                'totalnextyear' => 19000,
                'account_name' => 'ALUMNI FEES',
                'fees' => 1000,
                'receipt_number' => '209',
            ]);
            $this->createdTotalNextYearIds[] = DB::connection('dynamic')->table('totalnextyear')->insertGetId([
                'scholar_no' => $scholarNo,
                'fees_date' => '2026-03-10',
                'due_date' => '2026-03-31',
                'totalnextyear' => 19000,
                'account_name' => 'CUATION MONEY',
                'fees' => 3000,
                'receipt_number' => '209',
            ]);

            // Early NEFT payment on 05-12-2026 for 05-02-2027 due
            $this->createdChallanIds[] = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
                'student_id' => $studentId,
                'due_upto' => '05-02-2027',
                'is_delete' => 0,
                'str_json' => json_encode([
                    'payment_date' => '2026-12-05',
                    'sub_total_received' => 5000,
                    'head_name' => 'TUITION FEES',
                    'head_rec_ammount' => '5000',
                    'term_str' => '4th',
                    'payment_by_select' => 'NEFT',
                    'from_employee' => '',
                ]),
            ]);

            $response = $this->withSession(['db_names' => '2025_2026'])
                ->post('/search-student-ledger', [
                    'student_id' => $studentId,
                    'scholar_number' => $scholarNo,
                ]);

            $response->assertStatus(200);
            // Total Dr = 50,000 (Tuition) + 16,000 (Admission+Alumni) = 66,000.00
            // Total Cr = 16,000 (Admission+Alumni) + 5,000 (NEFT) = 21,000.00 (Caution 3,000 must NOT be added to Cr)
            // Fee Due = 66,000 - 21,000 = 45,000.00
            // Refundable Cr = 3,000.00
            $response->assertSee('66,000.00');
            $response->assertSee('21,000.00');
            $response->assertSee('Fee Due: ₹45,000.00');
            $response->assertSee('Caution Money Outstanding: ₹3,000.00');
            $response->assertDontSee('-140,000.00');
            $response->assertDontSee('66,800.00');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scholar_8135_ledger_has_positive_balanced_totals(): void
    {
        $admin = User::where('type', 'a')->first() ?? User::first();
        $student8135 = DB::connection('dynamic')->table('student_registration')->where('scholar_no', '8135')->first();

        if (!$admin || !$student8135) {
            $this->markTestSkipped('Scholar 8135 or admin user missing in 2025_2026.');
        }

        $response = $this->actingAs($admin)
            ->withSession(['db_names' => '2025_2026'])
            ->post('/search-student-ledger', [
                'student_id' => $student8135->id,
                'scholar_number' => '8135',
            ]);

        $response->assertStatus(200);
        // 50,000 due chart + 16,000 Admission/Alumni = 66,000 Dr; 16,000 Cr; 50,000 Fee Due; 3,000 Caution
        $response->assertSee('66,000.00');
        $response->assertSee('16,000.00');
        $response->assertSee('Fee Due: ₹50,000.00');
        $response->assertSee('Caution Money Outstanding: ₹3,000.00');
        $response->assertDontSee('-140,000.00');
    }
}
