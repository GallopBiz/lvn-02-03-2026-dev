<?php

namespace Tests\Feature;

use App\Models\HrmsAttendanceLock;
use App\Models\HrmsBasicDeduction;
use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeDeduction;
use App\Models\HrmsSalary;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollCsvExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $_COOKIE['selectedYear'] = '2025_2026';
        Config::set('database.connections.dynamic.database', '2025_2026');
        Config::set('database.connections.mysql.database', '2025_2026');
        DB::purge('dynamic');
        DB::purge('mysql');
        $this->cleanupFixtures();

        $user = User::where('type', 'a')->first() ?? new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool
            {
                return true;
            }
        };
        $this->actingAs($user, 'web');
    }

    protected function tearDown(): void
    {
        $this->cleanupFixtures();
        parent::tearDown();
    }

    private function cleanupFixtures(): void
    {
        $empIds = DB::connection('dynamic')->table('hrms_employees')
            ->where('first_name', 'like', 'ZZPay%')
            ->pluck('id');

        if ($empIds->isNotEmpty()) {
            DB::connection('mysql')->table('hrms_payrolls')
                ->whereIn('employee_id', $empIds)
                ->delete();

            $salIds = DB::connection('mysql')->table('hrms_employee_salaries')
                ->whereIn('employee_id', $empIds)
                ->pluck('id');

            DB::connection('mysql')->table('hrms_employee_deductions')
                ->whereIn('employee_salary_id', $salIds)
                ->orWhereIn('employee_id', $empIds)
                ->delete();

            DB::connection('mysql')->table('hrms_employee_salaries')
                ->whereIn('id', $salIds)
                ->delete();

            DB::connection('dynamic')->table('hrms_employees')
                ->whereIn('id', $empIds)
                ->delete();
        }

        HrmsAttendanceLock::where('year', 2099)->where('month', 11)->delete();
    }

    public function test_payroll_csv_export_sorts_employees_alphabetically_and_includes_pt_column(): void
    {
        $ptDeduction = HrmsBasicDeduction::whereRaw('LOWER(name) = ?', ['professional tax'])->first()
            ?? HrmsBasicDeduction::create(['name' => 'Professional Tax', 'amount' => 200]);

        $otherDeduction = HrmsBasicDeduction::whereRaw('LOWER(name) = ?', ['lunch'])->first()
            ?? HrmsBasicDeduction::create(['name' => 'Lunch', 'amount' => 900]);

        // Create in reverse alphabetical order intentionally (Zara, Meera, aaron)
        $empZara = HrmsEmployee::create([
            'first_name' => 'ZZPayZara',
            'last_name' => 'Sharma',
            'employee_status' => 'active',
        ]);
        $empMeera = HrmsEmployee::create([
            'first_name' => 'ZZPayMeera',
            'last_name' => 'Patel',
            'employee_status' => 'active',
        ]);
        $empAaron = HrmsEmployee::create([
            'first_name' => 'zzpayaaron',
            'last_name' => 'Verma',
            'employee_status' => 'active',
        ]);

        foreach ([
            [$empZara, 30000, 200],
            [$empMeera, 25000, 150],
            [$empAaron, 20000, 0],
        ] as [$emp, $basic, $ptAmt]) {
            $sal = HrmsSalary::create([
                'employee_id' => $emp->id,
                'basic_salary' => $basic,
                'effective_date' => '2025-04-01',
                'is_active' => 1,
            ]);

            if ($ptAmt > 0) {
                HrmsEmployeeDeduction::create([
                    'employee_id' => $emp->id,
                    'basic_deduction_id' => $ptDeduction->id,
                    'employee_salary_id' => $sal->id,
                    'manual_amount' => $ptAmt,
                ]);
            }

            HrmsEmployeeDeduction::create([
                'employee_id' => $emp->id,
                'basic_deduction_id' => $otherDeduction->id,
                'employee_salary_id' => $sal->id,
                'manual_amount' => 500,
            ]);
        }

        HrmsAttendanceLock::updateOrCreate(
            ['year' => 2099, 'month' => 11],
            ['is_locked' => true, 'locked_at' => now()]
        );

        $response = $this->withoutMiddleware(\App\Http\Middleware\SetDynamicDatabaseConnectionFromCookie::class)
            ->post(route('payroll.generate'), [
                'employee_ids' => [$empZara->id, $empMeera->id, $empAaron->id],
                'month' => 11,
                'year' => 2099,
                'skip_late_coming' => 1,
                'skip_late_coming_type' => 'entire_month',
            ]);

        $response->assertStatus(200);
        $csv = $response->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv)), fn ($l) => trim($l) !== ''));

        $this->assertCount(4, $lines);

        $header = str_getcsv($lines[0]);
        $row1 = str_getcsv($lines[1]);
        $row2 = str_getcsv($lines[2]);
        $row3 = str_getcsv($lines[3]);

        $nameIdx = array_search('Employee Name', $header, true);
        $ptIdx = array_search('PT', $header, true);
        $esicIdx = array_search('ESIC', $header, true);
        $totalDedIdx = array_search('Total Deductions', $header, true);

        $this->assertNotFalse($nameIdx);
        $this->assertNotFalse($ptIdx);
        $this->assertSame($esicIdx + 1, $ptIdx);
        $this->assertSame($ptIdx + 1, $totalDedIdx);

        // Alphabetical order: zzpayaaron Verma -> ZZPayMeera Patel -> ZZPayZara Sharma
        $this->assertSame('zzpayaaron Verma', $row1[$nameIdx]);
        $this->assertSame('0', $row1[$ptIdx]);
        $this->assertSame('500', $row1[$totalDedIdx]);

        $this->assertSame('ZZPayMeera Patel', $row2[$nameIdx]);
        $this->assertSame('150', $row2[$ptIdx]);
        $this->assertSame('650', $row2[$totalDedIdx]);

        $this->assertSame('ZZPayZara Sharma', $row3[$nameIdx]);
        $this->assertSame('200', $row3[$ptIdx]);
        $this->assertSame('700', $row3[$totalDedIdx]);

        // Mark empAaron inactive -> must be excluded from both /employee-salary-report and Excel export
        $empAaron->update(['employee_status' => 'inactive']);

        // Verify /employee-salary-report renders PT (Professional Tax) column, sticky header CSS, pagination, active-only, and Excel export
        $reportResponse = $this->withoutMiddleware(\App\Http\Middleware\SetDynamicDatabaseConnectionFromCookie::class)
            ->get('/employee-salary-report?month=11&year=2099&search=ZZPay&per_page=10&page=1');

        $reportResponse->assertStatus(200);
        $reportResponse->assertSee('<th>PT (Professional Tax)</th>', false);
        $reportResponse->assertSee('position: sticky;', false);
        $reportResponse->assertSee('Showing 1 to 2 of 2 entries');
        $reportResponse->assertSee('colspan="19"', false);
        $reportResponse->assertSee('ZZPayZara Sharma');
        $reportResponse->assertSee('ZZPayMeera Patel');
        $reportResponse->assertDontSee('zzpayaaron Verma');
        $reportResponse->assertSee('200.00');
        $reportResponse->assertSee('Export Excel');

        // Verify Excel export returns .xls with all columns including PT (Professional Tax) and only active employees
        $excelResponse = $this->withoutMiddleware(\App\Http\Middleware\SetDynamicDatabaseConnectionFromCookie::class)
            ->get(route('employee.salary.report.export', [
                'month' => 11,
                'year' => 2099,
                'search' => 'ZZPay',
            ]));

        $excelResponse->assertStatus(200);
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $excelResponse->headers->get('Content-Type'));
        $excelBody = (string) $excelResponse->getContent();
        $this->assertStringContainsString('PT (Professional Tax)', $excelBody);
        $this->assertStringContainsString('ZZPayZara Sharma', $excelBody);
        $this->assertStringContainsString('ZZPayMeera Patel', $excelBody);
        $this->assertStringNotContainsString('zzpayaaron Verma', $excelBody);
        $this->assertStringContainsString('200.00', $excelBody);
        $this->assertStringContainsString('150.00', $excelBody);
    }
}
