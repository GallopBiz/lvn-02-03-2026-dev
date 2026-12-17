<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeePayrollController;
use Tests\TestCase;

class EsicRoundingTest extends TestCase
{
    public function test_esic_calculation_rounds_any_decimal_up_to_next_whole_number(): void
    {
        // 15880 * 0.75% = 119.10 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEsicAmount(15880.0));

        // 15933.33 * 0.75% = 119.50 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEsicAmount(15933.33));

        // 15868 * 0.75% = 119.01 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEsicAmount(15868.0));

        // Exact whole number stays unchanged: 16000 * 0.75% = 120.00 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEsicAmount(16000.0));

        // Zero or negative salary -> 0
        $this->assertSame(0, EmployeePayrollController::calculateEsicAmount(0.0));
        $this->assertSame(0, EmployeePayrollController::calculateEsicAmount(-500.0));
    }

    public function test_pf_calculation_rounds_half_up_to_nearest_whole_number(): void
    {
        // 995.8333... * 12% = 119.50 -> 120
        $this->assertSame(120, EmployeePayrollController::calculatePfAmount(119.5 / 0.12));

        // 995.00 * 12% = 119.40 -> 119
        $this->assertSame(119, EmployeePayrollController::calculatePfAmount(995.0));

        // 995.75 * 12% = 119.49 -> 119
        $this->assertSame(119, EmployeePayrollController::calculatePfAmount(995.75));

        // 1000.00 * 12% = 120.00 -> 120
        $this->assertSame(120, EmployeePayrollController::calculatePfAmount(1000.0));

        // Cap at 3000 when > 25000
        $this->assertSame(3000, EmployeePayrollController::calculatePfAmount(25001.0));
        $this->assertSame(3000, EmployeePayrollController::calculatePfAmount(25000.0));
    }

    public function test_earned_salary_rounds_half_up_to_nearest_whole_number(): void
    {
        // 119.5 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEarnedSalary(119.5, 1.0));

        // 119.4 -> 119
        $this->assertSame(119, EmployeePayrollController::calculateEarnedSalary(119.4, 1.0));

        // 119.49 -> 119
        $this->assertSame(119, EmployeePayrollController::calculateEarnedSalary(238.98, 0.5));

        // Exact 0.5 from fraction: 239 * 0.5 = 119.5 -> 120
        $this->assertSame(120, EmployeePayrollController::calculateEarnedSalary(239.0, 0.5));
    }
}
