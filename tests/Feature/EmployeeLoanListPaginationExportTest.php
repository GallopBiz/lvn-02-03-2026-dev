<?php

namespace Tests\Feature;

use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLoan;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeLoanListPaginationExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $_COOKIE['selectedYear'] = '2025_2026';
        Config::set('database.connections.dynamic.database', '2025_2026');
        Config::set('database.connections.mysql.database', '2025_2026');
        DB::purge('dynamic');
        DB::purge('mysql');
        $this->cleanupTestFixtures();

        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');
    }

    protected function tearDown(): void
    {
        $this->cleanupTestFixtures();
        parent::tearDown();
    }

    private function cleanupTestFixtures(): void
    {
        $empIds = DB::connection('dynamic')->table('hrms_employees')
            ->where('first_name', 'like', 'ZZLoan%')
            ->pluck('id');

        if ($empIds->isNotEmpty()) {
            $loanIds = DB::connection('mysql')->table('hrms_employee_loans')
                ->whereIn('employee_id', $empIds)
                ->pluck('id');

            DB::connection('mysql')->table('hrms_employee_loan_emis')
                ->whereIn('loan_id', $loanIds)
                ->delete();

            DB::connection('mysql')->table('hrms_employee_loans')
                ->whereIn('id', $loanIds)
                ->delete();

            DB::connection('dynamic')->table('hrms_employees')
                ->whereIn('id', $empIds)
                ->delete();
        }
    }

    private function extractLoansTableHtml(string $html): string
    {
        preg_match('/<table[^>]*id="deafult_ordering_table_wrapper"[^>]*>.*?<\/table>/s', $html, $matches);
        $this->assertNotEmpty($matches, 'Expected #deafult_ordering_table_wrapper table in response');
        return $matches[0];
    }

    private function createLoanFixtures(): array
    {
        $empZara = HrmsEmployee::create([
            'first_name' => 'ZZLoanZara',
            'last_name' => 'Alpha',
            'employee_status' => 'active',
        ]);

        $empAaron = HrmsEmployee::create([
            'first_name' => 'zzloanaaron',
            'last_name' => 'Beta',
            'employee_status' => 'active',
        ]);

        $empMeera = HrmsEmployee::create([
            'first_name' => 'ZZLoanMeera',
            'last_name' => 'Gamma',
            'employee_status' => 'active',
        ]);

        $loanZara = HrmsEmployeeLoan::create([
            'employee_id' => $empZara->id,
            'loan_amount' => 15000,
            'emi_amount' => 1500,
            'interest_rate' => 0,
            'start_date' => '2099-03-01',
            'duration_months' => 10,
            'original_duration_months' => 10,
            'status' => 'pending',
            'is_active' => 1,
        ]);

        $loanAaron = HrmsEmployeeLoan::create([
            'employee_id' => $empAaron->id,
            'loan_amount' => 10000,
            'emi_amount' => 1000,
            'interest_rate' => 0,
            'start_date' => '2099-01-01',
            'duration_months' => 10,
            'original_duration_months' => 10,
            'status' => 'pending',
            'is_active' => 1,
        ]);

        $loanMeera = HrmsEmployeeLoan::create([
            'employee_id' => $empMeera->id,
            'loan_amount' => 12000,
            'emi_amount' => 0,
            'interest_rate' => 0,
            'start_date' => '2099-02-01',
            'duration_months' => 0,
            'original_duration_months' => 0,
            'status' => 'completed',
            'is_active' => 0,
        ]);

        return compact('empZara', 'empAaron', 'empMeera', 'loanZara', 'loanAaron', 'loanMeera');
    }

    public function test_employeeloan_sorts_alphabetically_on_index_and_view(): void
    {
        $data = $this->createLoanFixtures();

        $indexResponse = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('employeeloan', ['search' => 'ZZLoan', 'per_page' => '25']));
        $indexResponse->assertStatus(200);
        $indexTable = $this->extractLoansTableHtml($indexResponse->getContent());

        $posAaron = stripos($indexTable, 'zzloanaaron');
        $posMeera = stripos($indexTable, 'ZZLoanMeera');
        $posZara = stripos($indexTable, 'ZZLoanZara');

        $this->assertNotFalse($posAaron);
        $this->assertNotFalse($posMeera);
        $this->assertNotFalse($posZara);
        $this->assertTrue($posAaron < $posMeera && $posMeera < $posZara);

        $viewResponse = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(url('view-loan/' . $data['loanZara']->id) . '?search=ZZLoan');
        $viewResponse->assertStatus(200);
        $viewTable = $this->extractLoansTableHtml($viewResponse->getContent());

        $vPosAaron = stripos($viewTable, 'zzloanaaron');
        $vPosMeera = stripos($viewTable, 'ZZLoanMeera');
        $vPosZara = stripos($viewTable, 'ZZLoanZara');

        $this->assertTrue($vPosAaron < $vPosMeera && $vPosMeera < $vPosZara);
    }

    public function test_employeeloan_supports_server_side_pagination(): void
    {
        $this->createLoanFixtures();

        $page1 = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('employeeloan', ['search' => 'ZZLoan', 'per_page' => '10']));
        $page1->assertStatus(200);

        // Request explicitly with 2 per page via paginator-compatible query isn't whitelisted (min 10),
        // so create 9 more entries or verify custom per_page=10 + pagination metadata with 11 records total.
        for ($idx = 1; $idx <= 9; $idx++) {
            $emp = HrmsEmployee::create([
                'first_name' => 'ZZLoanExtra' . str_pad((string) $idx, 2, '0', STR_PAD_LEFT),
                'last_name' => 'Member',
                'employee_status' => 'active',
            ]);
            HrmsEmployeeLoan::create([
                'employee_id' => $emp->id,
                'loan_amount' => 5000,
                'emi_amount' => 500,
                'interest_rate' => 0,
                'start_date' => '2099-04-01',
                'duration_months' => 10,
                'original_duration_months' => 10,
                'status' => 'pending',
                'is_active' => 1,
            ]);
        }

        $firstPage = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('employeeloan', ['search' => 'ZZLoan', 'per_page' => '10', 'page' => 1]));
        $firstPage->assertStatus(200);
        $firstPage->assertSee('Showing 1 to 10 of 12 entries');
        $firstTable = $this->extractLoansTableHtml($firstPage->getContent());
        $this->assertStringContainsString('zzloanaaron', $firstTable);
        $this->assertStringNotContainsString('ZZLoanZara', $firstTable);

        $secondPage = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('employeeloan', ['search' => 'ZZLoan', 'per_page' => '10', 'page' => 2]));
        $secondPage->assertStatus(200);
        $secondPage->assertSee('Showing 11 to 12 of 12 entries');
        $secondTable = $this->extractLoansTableHtml($secondPage->getContent());
        $this->assertStringContainsString('<td>11</td>', $secondTable);
        $this->assertStringContainsString('ZZLoanZara', $secondTable);
        $this->assertStringNotContainsString('zzloanaaron', $secondTable);
    }

    public function test_employeeloan_csv_export_respects_search_and_alphabetical_order(): void
    {
        $this->createLoanFixtures();

        $response = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('employeeloan.export', ['search' => 'ZZLoan']));

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csvContent = preg_replace('/^\xEF\xBB\xBF/', '', $response->streamedContent());
        $lines = array_values(array_filter(explode("\n", trim($csvContent)), fn ($line) => trim($line) !== ''));
        $this->assertCount(4, $lines);

        $header = str_getcsv($lines[0]);
        $row1 = str_getcsv($lines[1]);
        $row2 = str_getcsv($lines[2]);
        $row3 = str_getcsv($lines[3]);

        $this->assertSame([
            'Sr.',
            'Employee Name',
            'Security Deposit Amount',
            'EMI Amount',
            'Start Date',
            'Is Active',
            'Status',
        ], $header);

        $this->assertSame('1', $row1[0]);
        $this->assertSame('zzloanaaron Beta', $row1[1]);
        $this->assertSame('Yes', $row1[5]);
        $this->assertSame('Pending', $row1[6]);

        $this->assertSame('2', $row2[0]);
        $this->assertSame('ZZLoanMeera Gamma', $row2[1]);
        $this->assertSame('No', $row2[5]);
        $this->assertSame('Completed', $row2[6]);

        $this->assertSame('3', $row3[0]);
        $this->assertSame('ZZLoanZara Alpha', $row3[1]);
    }
}
