<?php

namespace Tests\Feature;

use App\Models\HrmsBasicDeduction;
use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeDeduction;
use App\Models\HrmsSalary;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalariesListFilterExportTest extends TestCase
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
            ->where('first_name', 'like', 'ZZTest%')
            ->pluck('id');

        if ($empIds->isNotEmpty()) {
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

        DB::connection('mysql')->table('hrms_basic_deductions')
            ->where('name', 'like', 'ZZTest %')
            ->delete();
    }

    private function createSalaryFixture(): array
    {
        $empZara = HrmsEmployee::create([
            'first_name' => 'ZZTestZara',
            'last_name' => 'Alpha',
            'employee_status' => 'active',
        ]);

        $empAaron = HrmsEmployee::create([
            'first_name' => 'zztestaaron',
            'last_name' => 'Beta',
            'employee_status' => 'active',
        ]);

        $empMeera = HrmsEmployee::create([
            'first_name' => 'ZZTestMeera',
            'last_name' => 'Gamma',
            'employee_status' => 'active',
        ]);

        $pf = HrmsBasicDeduction::create([
            'name' => 'ZZTest PF',
            'amount' => 1800,
        ]);

        $esic = HrmsBasicDeduction::create([
            'name' => 'ZZTest ESIC',
            'amount' => 250,
        ]);

        $salaryZara = new HrmsSalary([
            'employee_id' => $empZara->id,
            'basic_salary' => 40000,
            'effective_date' => '2099-03-10',
            'is_active' => 1,
        ]);
        $salaryZara->save();

        $salaryAaron = new HrmsSalary([
            'employee_id' => $empAaron->id,
            'basic_salary' => 30000,
            'effective_date' => '2099-01-15',
            'is_active' => 0,
        ]);
        $salaryAaron->save();

        $salaryMeera = new HrmsSalary([
            'employee_id' => $empMeera->id,
            'basic_salary' => 35000,
            'effective_date' => '2099-02-20',
            'is_active' => 1,
        ]);
        $salaryMeera->save();

        HrmsEmployeeDeduction::create([
            'employee_id' => $empZara->id,
            'basic_deduction_id' => $pf->id,
            'employee_salary_id' => $salaryZara->id,
            'manual_amount' => 1900,
        ]);

        HrmsEmployeeDeduction::create([
            'employee_id' => $empAaron->id,
            'basic_deduction_id' => $esic->id,
            'employee_salary_id' => $salaryAaron->id,
            'manual_amount' => 250,
        ]);

        HrmsEmployeeDeduction::create([
            'employee_id' => $empMeera->id,
            'basic_deduction_id' => $pf->id,
            'employee_salary_id' => $salaryMeera->id,
            'manual_amount' => 1800,
        ]);

        return compact('empZara', 'empAaron', 'empMeera', 'pf', 'esic', 'salaryZara', 'salaryAaron', 'salaryMeera');
    }

    private function extractSalariesTableHtml(string $html): string
    {
        preg_match('/<table[^>]*id="deafult_ordering_table_wrapper"[^>]*>.*?<\/table>/s', $html, $matches);
        $this->assertNotEmpty($matches, 'Expected #deafult_ordering_table_wrapper table in response');
        return $matches[0];
    }

    public function test_salaries_page_sorts_alphabetically_by_employee_name(): void
    {
        $this->createSalaryFixture();

        $response = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('salaries', ['search' => 'ZZTest']));

        $response->assertStatus(200);
        $tableHtml = $this->extractSalariesTableHtml($response->getContent());

        $posAaron = stripos($tableHtml, 'zztestaaron');
        $posMeera = stripos($tableHtml, 'ZZTestMeera');
        $posZara = stripos($tableHtml, 'ZZTestZara');

        $this->assertNotFalse($posAaron);
        $this->assertNotFalse($posMeera);
        $this->assertNotFalse($posZara);
        $this->assertTrue($posAaron < $posMeera && $posMeera < $posZara, 'Employees should be sorted alphabetically (Aaron < Meera < Zara)');
    }

    public function test_salaries_view_edit_page_also_preserves_alphabetical_order(): void
    {
        $data = $this->createSalaryFixture();

        $response = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(url('view-salaries/' . $data['salaryZara']->id) . '?search=ZZTest');

        $response->assertStatus(200);
        $tableHtml = $this->extractSalariesTableHtml($response->getContent());

        $posAaron = stripos($tableHtml, 'zztestaaron');
        $posMeera = stripos($tableHtml, 'ZZTestMeera');
        $posZara = stripos($tableHtml, 'ZZTestZara');

        $this->assertNotFalse($posAaron);
        $this->assertNotFalse($posMeera);
        $this->assertNotFalse($posZara);
        $this->assertTrue($posAaron < $posMeera && $posMeera < $posZara);
    }

    public function test_salaries_filters_by_status_deduction_and_effective_date(): void
    {
        $data = $this->createSalaryFixture();

        // Status = Active (1) + search
        $activeResponse = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('salaries', ['search' => 'ZZTest', 'status' => '1']));
        $activeResponse->assertStatus(200);
        $activeTable = $this->extractSalariesTableHtml($activeResponse->getContent());
        $this->assertStringContainsString('ZZTestZara', $activeTable);
        $this->assertStringContainsString('ZZTestMeera', $activeTable);
        $this->assertStringNotContainsString('zztestaaron', $activeTable);

        // Deduction filter
        $deductionResponse = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('salaries', ['search' => 'ZZTest', 'deduction_id' => $data['esic']->id]));
        $deductionResponse->assertStatus(200);
        $deductionTable = $this->extractSalariesTableHtml($deductionResponse->getContent());
        $this->assertStringContainsString('zztestaaron', $deductionTable);
        $this->assertStringNotContainsString('ZZTestZara', $deductionTable);
        $this->assertStringNotContainsString('ZZTestMeera', $deductionTable);

        // Date range filter
        $dateResponse = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('salaries', [
                'search' => 'ZZTest',
                'from_date' => '2099-02-01',
                'to_date' => '2099-02-28',
            ]));
        $dateResponse->assertStatus(200);
        $dateTable = $this->extractSalariesTableHtml($dateResponse->getContent());
        $this->assertStringContainsString('ZZTestMeera', $dateTable);
        $this->assertStringNotContainsString('zztestaaron', $dateTable);
        $this->assertStringNotContainsString('ZZTestZara', $dateTable);
    }

    public function test_salaries_csv_export_respects_filters_and_alphabetical_order(): void
    {
        $data = $this->createSalaryFixture();

        $response = $this->withSession(['selectedYear' => '2025_2026'])
            ->get(route('salaries.export', [
                'search' => 'ZZTest',
                'deduction_id' => $data['pf']->id,
            ]));

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csvContent = $response->streamedContent();
        $csvWithoutBom = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent);

        $lines = array_values(array_filter(explode("\n", trim($csvWithoutBom)), fn ($line) => trim($line) !== ''));
        $this->assertCount(3, $lines); // Header + Meera + Zara

        $header = str_getcsv($lines[0]);
        $row1 = str_getcsv($lines[1]);
        $row2 = str_getcsv($lines[2]);

        $this->assertSame(['Sr.', 'Employee Name', 'Gross Amount', 'Effective Date', 'Deductions', 'Status'], $header);
        $this->assertSame('1', $row1[0]);
        $this->assertSame('ZZTestMeera Gamma', $row1[1]);
        $this->assertSame('20-02-2099', $row1[3]);
        $this->assertStringContainsString('ZZTest PF (1800)', $row1[4]);
        $this->assertSame('Yes', $row1[5]);

        $this->assertSame('2', $row2[0]);
        $this->assertSame('ZZTestZara Alpha', $row2[1]);
        $this->assertSame('10-03-2099', $row2[3]);
        $this->assertStringContainsString('ZZTest PF (1900)', $row2[4]);
        $this->assertSame('Yes', $row2[5]);
    }
}
