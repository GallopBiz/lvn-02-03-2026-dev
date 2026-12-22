<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeePayrollController;
use App\Models\Holidays;
use App\Models\HrmsAttendanceLock;
use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLeaveBalance;
use App\Models\HrmsLeaveRequest;
use App\Models\HrmsLeaveStaffAllocation;
use App\Models\HrmsLeaveType;
use App\Models\HrmsPayroll;
use App\Models\HrmsSalary;
use App\Models\HrmsStaffType;
use App\Models\PayrollAttendanceConfiguration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConsecutiveLeaveOverFiveDaysTest extends TestCase
{
    protected $adminUser;
    protected $permStaffType;
    protected $tempStaffType;
    protected $clPermType;
    protected $clTempType;
    protected $lwpType;
    protected $createdEmployeeIds = [];
    protected $createdHolidayIds = [];
    protected $originalBioConfig;
    protected $originalLock;

    protected function setUp(): void
    {
        parent::setUp();

        $_COOKIE['selectedYear'] = '2025_2026';
        Config::set('database.connections.dynamic.database', '2025_2026');
        Config::set('database.connections.mysql.database', '2025_2026');
        DB::purge('dynamic');
        DB::purge('mysql');

        $this->adminUser = User::where('type', 'a')->first() ?? new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool
            {
                return true;
            }
        };

        $this->permStaffType = HrmsStaffType::find(1) ?? HrmsStaffType::create(['id' => 1, 'staff_type_name' => 'Permanent']);
        $this->tempStaffType = HrmsStaffType::find(2) ?? HrmsStaffType::create(['id' => 2, 'staff_type_name' => 'Temporary']);

        $this->clPermType = HrmsLeaveType::firstOrCreate(['id' => 1], ['name' => 'Casual Leave - P', 'is_paid' => 1, 'annual_entitlement' => 13]);
        $this->clTempType = HrmsLeaveType::firstOrCreate(['id' => 5], ['name' => 'CL - T', 'is_paid' => 1, 'annual_entitlement' => 11]);
        $this->lwpType = HrmsLeaveType::firstOrCreate(['id' => 6], ['name' => 'Leave Application', 'is_paid' => 0, 'annual_entitlement' => 20]);

        HrmsLeaveStaffAllocation::firstOrCreate(['hrms_staff_type_id' => $this->tempStaffType->id, 'leave_type_id' => $this->clTempType->id]);
        HrmsLeaveStaffAllocation::firstOrCreate(['hrms_staff_type_id' => $this->tempStaffType->id, 'leave_type_id' => $this->lwpType->id]);

        $this->originalBioConfig = PayrollAttendanceConfiguration::where('month_number', 11)->first()?->biometric_required;
        PayrollAttendanceConfiguration::updateOrCreate(['month_number' => 11], ['biometric_required' => 1]);

        $this->originalLock = HrmsAttendanceLock::where('year', 2026)->where('month', 11)->first()?->toArray();
        HrmsAttendanceLock::updateOrCreate(
            ['year' => 2026, 'month' => 11],
            ['is_locked' => true]
        );
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdHolidayIds)) {
            Holidays::whereIn('HolidayID', $this->createdHolidayIds)->forceDelete();
        }
        if (!empty($this->createdEmployeeIds)) {
            $codes = DB::table('hrms_employee_biometric_details')->whereIn('employee_id', $this->createdEmployeeIds)->pluck('ess_emp_code')->filter()->all();
            if (!empty($codes)) {
                DB::table('hrms_employee_attendance')->whereIn('ess_emp_code', $codes)->delete();
            }
            DB::table('hrms_employee_biometric_details')->whereIn('employee_id', $this->createdEmployeeIds)->delete();
            HrmsEmployeeLeaveBalance::whereIn('employee_id', $this->createdEmployeeIds)->delete();
            HrmsLeaveRequest::whereIn('employee_id', $this->createdEmployeeIds)->forceDelete();
            HrmsPayroll::whereIn('employee_id', $this->createdEmployeeIds)->forceDelete();
            HrmsSalary::whereIn('employee_id', $this->createdEmployeeIds)->forceDelete();
            HrmsEmployee::whereIn('id', $this->createdEmployeeIds)->delete();
        }

        if ($this->originalBioConfig !== null) {
            PayrollAttendanceConfiguration::where('month_number', 11)->update(['biometric_required' => $this->originalBioConfig]);
        }
        if ($this->originalLock) {
            HrmsAttendanceLock::updateOrCreate(
                ['year' => 2026, 'month' => 11],
                ['is_locked' => $this->originalLock['is_locked']]
            );
        } else {
            HrmsAttendanceLock::where('year', 2026)->where('month', 11)->delete();
        }

        parent::tearDown();
    }

    private function createTestEmployee(int $staffTypeId, float $clBalance, array $absentDates = []): HrmsEmployee
    {
        $rand = rand(10000, 99999);
        $emp = HrmsEmployee::create([
            'first_name' => 'ZZConsTest_' . $rand,
            'last_name' => $staffTypeId === 2 ? 'Temp' : 'Perm',
            'email' => 'cons_' . $rand . '_' . uniqid() . '@example.com',
            'employee_status' => 'active',
            'staff_type_id' => $staffTypeId,
            'is_delete' => 0,
        ]);
        $this->createdEmployeeIds[] = $emp->id;

        HrmsSalary::create([
            'employee_id' => $emp->id,
            'basic_salary' => 30000, // gross = 15000 + 9000 + 6000 = 30000 -> Rs 1000/day in 30-day Nov 2026
            'is_active' => 1,
            'effective_date' => '2026-01-01',
        ]);

        $clTypeId = $staffTypeId === 2 ? $this->clTempType->id : $this->clPermType->id;
        HrmsEmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $emp->id, 'leave_type_id' => $clTypeId],
            ['balance' => $clBalance]
        );
        HrmsEmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $emp->id, 'leave_type_id' => $this->lwpType->id],
            ['balance' => 20.0]
        );

        $code = 'ZZBIO_' . $emp->id . '_' . $rand;
        DB::table('hrms_employee_biometric_details')->insert([
            'employee_id' => $emp->id,
            'ess_emp_code' => $code,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Populate present attendance logs for all Nov 2026 dates except Sundays and $absentDates
        $absentSet = array_flip($absentDates);
        for ($d = Carbon::create(2026, 11, 1); $d->lte(Carbon::create(2026, 11, 30)); $d->addDay()) {
            $dStr = $d->format('Y-m-d');
            if ($d->dayOfWeek === Carbon::SUNDAY || isset($absentSet[$dStr])) {
                continue;
            }
            DB::table('hrms_employee_attendance')->insert([
                'ess_emp_code' => $code,
                'log_date' => $dStr,
                'in_time' => '09:00:00',
                'out_time' => '17:00:00',
                'status' => 'Present',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $emp;
    }

    public function test_permanent_staff_up_to_5_days_keeps_weekly_off_paid_and_uses_cl_for_unapplied_leave(): void
    {
        // Case A: 4-day continuous approved leave spanning Sunday (Nov 6 Fri, Nov 7 Sat, [Nov 8 Sun], Nov 9 Mon) <= 5 days
        $empA = $this->createTestEmployee(1, 10.0, ['2026-11-06', '2026-11-07', '2026-11-09']);
        HrmsLeaveRequest::create([
            'employee_id' => $empA->id,
            'leave_type_id' => $this->clPermType->id,
            'start_date' => '2026-11-06',
            'end_date' => '2026-11-09',
            'reason' => '4-day leave',
            'status' => 'approved',
            'is_half_day' => '0',
        ]);

        $ctrl = app(EmployeePayrollController::class);
        $jsonA = $ctrl->GenerateJson(new Request([
            'employee_ids' => [$empA->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]))->getData(true);

        $this->assertEquals(0.0, (float) $jsonA['payroll'][0]['lwp'], '<=5 days permanent approved leave keeps Sunday paid');

        // Case B: Permanent staff absent 4 working days without leave application, CL balance = 2.0
        // Expected: deduct 2.0 from CL, remaining 2.0 becomes LWP, idempotent on re-run
        $empB = $this->createTestEmployee(1, 2.0, ['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19']);
        $ctrl->Generate(new Request([
            'employee_ids' => [$empB->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));

        $payrollB = HrmsPayroll::where('employee_id', $empB->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        $balB = (float) HrmsEmployeeLeaveBalance::where('employee_id', $empB->id)->where('leave_type_id', $this->clPermType->id)->value('balance');

        $this->assertEquals(0.0, $balB, '2.0 CL balance should be exhausted to 0.0');
        $this->assertEquals(2.0, (float) $payrollB->lwp_days, '4 unapplied days minus 2.0 CL = 2.0 LWP');

        // Re-running payroll for same month must NOT deduct twice
        $ctrl->Generate(new Request([
            'employee_ids' => [$empB->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));
        $payrollB2 = HrmsPayroll::where('employee_id', $empB->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        $this->assertEquals(2.0, (float) $payrollB2->lwp_days, 'Re-running payroll must keep LWP = 2.0 without double deduction');
        $this->assertSame(
            0.0,
            (float) HrmsEmployeeLeaveBalance::where('employee_id', $empB->id)->where('leave_type_id', $this->clPermType->id)->value('balance')
        );
    }

    public function test_permanent_staff_over_5_days_treats_intervening_holiday_and_sunday_as_unpaid_without_double_deduction(): void
    {
        // Festival Holiday on Nov 7 (Sat); Nov 8 is Sunday.
        $holiday = Holidays::create([
            'HolidayName' => 'Test Festival',
            'HolidayStartDate' => '2026-11-07',
            'HolidayEndDate' => '2026-11-07',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);
        $this->createdHolidayIds[] = $holiday->HolidayID;

        // Approved leave Nov 5 (Thu), Nov 6 (Fri) and Nov 9 (Mon), Nov 10 (Tue) = 6 continuous calendar days (> 5)
        $emp = $this->createTestEmployee(1, 10.0, ['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-09', '2026-11-10']);
        HrmsLeaveRequest::create([
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clPermType->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-06',
            'reason' => 'Before festival',
            'status' => 'approved',
            'is_half_day' => '0',
            'cl_days_deducted' => 2.0,
        ]);
        HrmsLeaveRequest::create([
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clPermType->id,
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-10',
            'reason' => 'After weekly off',
            'status' => 'approved',
            'is_half_day' => '0',
            'cl_days_deducted' => 2.0,
        ]);

        $ctrl = app(EmployeePayrollController::class);
        $ctrl->Generate(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));

        $payroll = HrmsPayroll::where('employee_id', $emp->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        // Only Nov 7 (Holiday) + Nov 8 (Sunday) = 2 unpaid days; the 4 approved leave working days stay paid (no double deduction)
        $this->assertEquals(2.0, (float) $payroll->lwp_days);
        $this->assertEquals(4.0, (float) $payroll->approved_leaves);
        $this->assertEquals(28000, (int) $payroll->earn_salary); // 30000 * 28/30

        // Verify salary slip shows Paid Days = 28, LWP = 2, Approved Leaves = 4
        $slipResp = $this->actingAs($this->adminUser)->get(route('salary.slip.print', $payroll->id));
        $slipResp->assertStatus(200);
        $slipResp->assertViewHas('paidDays', 28.0);
        $slipResp->assertViewHas('lwpDays', 2.0);
        $slipResp->assertViewHas('approvedLeaves', 4.0);
    }

    public function test_permanent_staff_unapplied_leave_over_5_days_deducts_cl_for_working_days_and_makes_holidays_lwp(): void
    {
        $holiday = Holidays::create([
            'HolidayName' => 'Test Holiday Perm',
            'HolidayStartDate' => '2026-11-07',
            'HolidayEndDate' => '2026-11-07',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);
        $this->createdHolidayIds[] = $holiday->HolidayID;

        // Absent Nov 5..Nov 10 without any leave application (4 working days + Sat holiday + Sun weekly off = 6 days > 5), CL balance = 3
        $emp = $this->createTestEmployee(1, 3.0, ['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-09', '2026-11-10']);

        $ctrl = app(EmployeePayrollController::class);
        $ctrl->Generate(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));

        $payroll = HrmsPayroll::where('employee_id', $emp->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        $bal = (float) HrmsEmployeeLeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $this->clPermType->id)->value('balance');

        // 3 working days adjusted from CL (3->0), 1 remaining working day = LWP, 2 intervening holidays/weekends = LWP -> Total LWP = 3
        $this->assertEquals(0.0, $bal);
        $this->assertEquals(3.0, (float) $payroll->lwp_days);
        $this->assertEquals(27000, (int) $payroll->earn_salary);
    }

    public function test_temporary_staff_over_5_days_submission_allows_only_1_paid_day_and_rest_lwp(): void
    {
        // Temporary staff with 6.0 CL-T balance submits 6 consecutive days (Nov 5..Nov 10, including Nov 7 holiday + Nov 8 Sunday)
        $holiday = Holidays::create([
            'HolidayName' => 'Temp Test Holiday',
            'HolidayStartDate' => '2026-11-07',
            'HolidayEndDate' => '2026-11-07',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);
        $this->createdHolidayIds[] = $holiday->HolidayID;

        $emp = $this->createTestEmployee(2, 6.0, ['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-09', '2026-11-10']);

        // 1. Submit leave via LeaverequestsController
        $resp = $this->actingAs($this->adminUser)->post('/save-leaverequests', [
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clTempType->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-10',
            'reason' => 'Continuous 6 days leave',
        ]);
        $resp->assertSessionHas('success');

        // Only 1 paid leave day must be deducted from accumulated CL-T balance (6.0 -> 5.0)
        $balAfterSubmit = (float) HrmsEmployeeLeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $this->clTempType->id)->value('balance');
        $this->assertEquals(5.0, $balAfterSubmit);

        $leaveReq = HrmsLeaveRequest::where('employee_id', $emp->id)->firstOrFail();
        $this->assertEquals(1.0, (float) $leaveReq->cl_days_deducted);
        $leaveReq->status = 'approved';
        $leaveReq->save();

        // 2. Run payroll
        $ctrl = app(EmployeePayrollController::class);
        $ctrl->Generate(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));

        $payroll = HrmsPayroll::where('employee_id', $emp->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        // 6 total continuous days -> 1 paid day, 5 LWP days (including holiday & Sunday)
        $this->assertEquals(5.0, (float) $payroll->lwp_days);
        $this->assertEquals(1.0, (float) $payroll->approved_leaves);
        $this->assertEquals(25000, (int) $payroll->earn_salary); // 30000 * 25/30

        // Re-running payroll must not double-deduct balance or LWP
        $ctrl->Generate(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));
        $balAfterRerun = (float) HrmsEmployeeLeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $this->clTempType->id)->value('balance');
        $payroll2 = HrmsPayroll::where('employee_id', $emp->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        $this->assertEquals(5.0, $balAfterRerun);
        $this->assertEquals(5.0, (float) $payroll2->lwp_days);
    }

    public function test_temporary_staff_over_5_days_zero_balance_treats_all_days_including_holidays_as_lwp(): void
    {
        $holiday = Holidays::create([
            'HolidayName' => 'Zero Bal Holiday',
            'HolidayStartDate' => '2026-11-07',
            'HolidayEndDate' => '2026-11-07',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);
        $this->createdHolidayIds[] = $holiday->HolidayID;

        $emp = $this->createTestEmployee(2, 0.0, ['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-09', '2026-11-10']);

        $ctrl = app(EmployeePayrollController::class);
        $ctrl->Generate(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]));

        $payroll = HrmsPayroll::where('employee_id', $emp->id)->where('month', 11)->where('year', 2026)->latest('id')->first();
        $this->assertEquals(6.0, (float) $payroll->lwp_days);
        $this->assertEquals(24000, (int) $payroll->earn_salary); // 30000 * 24/30
    }

    public function test_temporary_staff_rejecting_over_5_day_leave_refunds_only_1_deducted_day(): void
    {
        $emp = $this->createTestEmployee(2, 4.0, []);
        $this->actingAs($this->adminUser)->post('/save-leaverequests', [
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clTempType->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-10',
            'reason' => 'Reject refund check',
        ])->assertSessionHas('success');

        $this->assertEquals(3.0, (float) HrmsEmployeeLeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $this->clTempType->id)->value('balance'));

        $req = HrmsLeaveRequest::where('employee_id', $emp->id)->firstOrFail();
        $this->actingAs($this->adminUser)->post(route('employeeleaves.update', $req->id), [
            'status' => 'rejected',
        ])->assertRedirect();

        $this->assertEquals(4.0, (float) HrmsEmployeeLeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $this->clTempType->id)->value('balance'));
    }

    public function test_temporary_staff_up_to_5_days_retains_existing_sandwich_rule(): void
    {
        // Nov 6 (Fri) Leave, Nov 7 (Sat Holiday), Nov 8 (Sun Weekly off), Nov 9 (Mon) Leave = 4 days (<= 5)
        $holiday = Holidays::create([
            'HolidayName' => 'Short Sandwich Holiday',
            'HolidayStartDate' => '2026-11-07',
            'HolidayEndDate' => '2026-11-07',
            'for_hrms' => 1,
            'for_academic' => 1,
        ]);
        $this->createdHolidayIds[] = $holiday->HolidayID;

        $emp = $this->createTestEmployee(2, 6.0, ['2026-11-06', '2026-11-07', '2026-11-09']);
        HrmsLeaveRequest::create([
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clTempType->id,
            'start_date' => '2026-11-06',
            'end_date' => '2026-11-06',
            'reason' => 'Fri leave',
            'status' => 'approved',
            'is_half_day' => '0',
        ]);
        HrmsLeaveRequest::create([
            'employee_id' => $emp->id,
            'leave_type_id' => $this->clTempType->id,
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-09',
            'reason' => 'Mon leave',
            'status' => 'approved',
            'is_half_day' => '0',
        ]);

        $ctrl = app(EmployeePayrollController::class);
        $json = $ctrl->GenerateJson(new Request([
            'employee_ids' => [$emp->id],
            'month' => 11,
            'year' => 2026,
            'skip_late_coming' => 1,
            'skip_late_coming_type' => 'entire_month',
        ]))->getData(true);

        // Existing rule: 4 sandwich days covered by CL balance (6 >= 4), so 0 LWP and sandwich_days = 4
        $this->assertEquals(0.0, (float) $json['payroll'][0]['lwp']);
        $this->assertEquals(4, (int) $json['payroll'][0]['sandwich_days']);
        $this->assertSame('Yes', $json['payroll'][0]['sandwich_applied']);
    }
}
