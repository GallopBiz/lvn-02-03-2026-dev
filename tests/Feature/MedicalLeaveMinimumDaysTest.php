<?php

namespace Tests\Feature;

use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLeaveBalance;
use App\Models\HrmsLeaveRequest;
use App\Models\HrmsLeaveType;
use App\Models\Staff;
use App\Models\User;
use Tests\TestCase;

class MedicalLeaveMinimumDaysTest extends TestCase
{
    protected $adminUser;
    protected $staffUser;
    protected $employee;
    protected $clType;
    protected $mlType;
    protected $createdEmployeeIds = [];
    protected $createdAdminUserIds = [];
    protected $createdStaffUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('type', 'a')->first() ?? User::first();
        if (!$this->adminUser) {
            $this->adminUser = User::create([
                'student_name' => 'Admin ML Test',
                'form_number' => 'ADMIN_ML_' . time(),
                'password' => bcrypt('password'),
                'type' => 'a',
                'role' => 'admin',
            ]);
            $this->createdAdminUserIds[] = $this->adminUser->id;
        }

        $this->clType = HrmsLeaveType::firstOrCreate(
            ['id' => 1],
            ['name' => 'Casual Leave - P', 'is_paid' => 1, 'annual_entitlement' => 13]
        );
        $this->mlType = HrmsLeaveType::firstOrCreate(
            ['id' => 3],
            ['name' => 'Medical Leave', 'is_paid' => 1, 'annual_entitlement' => 10]
        );

        $this->employee = HrmsEmployee::create([
            'first_name' => 'Medical',
            'last_name' => 'Tester_' . rand(1000, 9999),
            'email' => 'med_test_' . time() . rand(100, 999) . '@example.com',
            'employee_status' => 'active',
            'staff_type_id' => 1,
            'confirmation_date' => '2025-01-01',
            'is_delete' => 0,
        ]);
        $this->createdEmployeeIds[] = $this->employee->id;

        HrmsEmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $this->employee->id, 'leave_type_id' => $this->clType->id],
            ['balance' => 10.0]
        );
        HrmsEmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $this->employee->id, 'leave_type_id' => $this->mlType->id],
            ['balance' => 10.0]
        );

        $staff = new Staff();
        $staff->name = 'Staff ML Tester';
        $staff->email = 'staff_ml_' . time() . rand(100, 999) . '@example.com';
        $staff->password = bcrypt('password');
        $staff->role = 'staff';
        $staff->employee_id = $this->employee->id;
        $staff->save();
        $this->staffUser = $staff;
        $this->createdStaffUserIds[] = $staff->id;
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdEmployeeIds)) {
            HrmsEmployeeLeaveBalance::whereIn('employee_id', $this->createdEmployeeIds)->delete();
            HrmsLeaveRequest::whereIn('employee_id', $this->createdEmployeeIds)->forceDelete();
            HrmsEmployee::whereIn('id', $this->createdEmployeeIds)->delete();
        }

        if (!empty($this->createdAdminUserIds)) {
            User::whereIn('id', $this->createdAdminUserIds)->delete();
        }

        if (!empty($this->createdStaffUserIds)) {
            Staff::whereIn('id', $this->createdStaffUserIds)->delete();
        }

        parent::tearDown();
    }

    public function test_staff_cannot_submit_medical_leave_for_one_or_two_days(): void
    {
        // 1 day Medical Leave
        $oneDayResp = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->mlType->id,
                'start_date' => '2027-01-11',
                'end_date' => '2027-01-11',
                'reason' => 'Fever for one day',
            ]);

        $oneDayResp->assertRedirect(route('leaverequests.staff'));
        $oneDayResp->assertSessionHas('error', 'Medical leave must be requested for a minimum of 3 days.');

        // 2 days Medical Leave
        $twoDaysResp = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->mlType->id,
                'start_date' => '2027-01-11',
                'end_date' => '2027-01-12',
                'reason' => 'Fever for two days',
            ]);

        $twoDaysResp->assertRedirect(route('leaverequests.staff'));
        $twoDaysResp->assertSessionHas('error', 'Medical leave must be requested for a minimum of 3 days.');

        // Half-day Medical Leave
        $halfDayResp = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->mlType->id,
                'start_date' => '2027-01-11',
                'end_date' => '2027-01-11',
                'is_half_day' => 'on',
                'half_day_type' => 'first',
                'reason' => 'Doctor checkup',
            ]);

        $halfDayResp->assertRedirect(route('leaverequests.staff'));
        $halfDayResp->assertSessionHas('error', 'Medical leave must be requested for a minimum of 3 days.');

        $this->assertDatabaseMissing('hrms_leave_requests', [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->mlType->id,
        ]);

        // Medical Leave balance remains 10.0
        $mlBalance = HrmsEmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $this->mlType->id)
            ->value('balance');
        $this->assertEquals(10.0, (float) $mlBalance);
    }

    public function test_staff_can_submit_medical_leave_for_three_or_more_days(): void
    {
        $response = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->mlType->id,
                'start_date' => '2027-01-11', // Monday
                'end_date' => '2027-01-13',   // Wednesday (3 days)
                'reason' => 'Hospital rest',
            ]);

        $response->assertRedirect(route('leaverequests.staff'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('hrms_leave_requests', [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->mlType->id,
            'start_date' => '2027-01-11',
            'end_date' => '2027-01-13',
        ]);

        $mlBalance = HrmsEmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $this->mlType->id)
            ->value('balance');
        $this->assertEquals(7.0, (float) $mlBalance);
    }

    public function test_other_leave_types_still_allow_fewer_than_three_days(): void
    {
        $response = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->clType->id,
                'start_date' => '2027-01-18',
                'end_date' => '2027-01-18',
                'reason' => 'Personal work',
            ]);

        $response->assertRedirect(route('leaverequests.staff'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('hrms_leave_requests', [
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->clType->id,
            'start_date' => '2027-01-18',
            'end_date' => '2027-01-18',
        ]);
    }

    public function test_leave_request_pages_render_medical_leave_minimum_days_alert_script(): void
    {
        $staffPage = $this->actingAs($this->staffUser, 'staff')->get(route('leaverequests.staff'));
        $staffPage->assertStatus(200);
        $staffPage->assertSee('Medical leave must be requested for a minimum of 3 days.');

        $adminPage = $this->actingAs($this->adminUser)->get(route('leaverequests'));
        $adminPage->assertStatus(200);
        $adminPage->assertSee('Medical leave must be requested for a minimum of 3 days.');
    }
}
