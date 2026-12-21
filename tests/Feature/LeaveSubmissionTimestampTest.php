<?php

namespace Tests\Feature;

use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLeaveBalance;
use App\Models\HrmsLeaveRequest;
use App\Models\HrmsLeaveType;
use App\Models\Staff;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveSubmissionTimestampTest extends TestCase
{
    protected $adminUser;
    protected $staffUser;
    protected $employee;
    protected $clType;
    protected $createdEmployeeIds = [];
    protected $createdAdminUserIds = [];
    protected $createdStaffUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::where('type', 'a')->first() ?? User::first();
        if (!$this->adminUser) {
            $this->adminUser = User::create([
                'student_name' => 'Admin Timestamp Test',
                'form_number' => 'ADMIN_TS_' . time(),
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

        $this->employee = HrmsEmployee::create([
            'first_name' => 'Timestamp',
            'last_name' => 'Tester_' . rand(1000, 9999),
            'email' => 'ts_test_' . time() . rand(100, 999) . '@example.com',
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

        $staff = new Staff();
        $staff->name = 'Staff TS Tester';
        $staff->email = 'staff_ts_' . time() . rand(100, 999) . '@example.com';
        $staff->password = bcrypt('password');
        $staff->role = 'staff';
        $staff->employee_id = $this->employee->id;
        $staff->save();
        $this->staffUser = $staff;
        $this->createdStaffUserIds[] = $staff->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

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

    public function test_staff_leave_request_captures_and_displays_submission_date_and_time()
    {
        $frozenTime = Carbon::create(2026, 9, 10, 14, 35, 0);
        Carbon::setTestNow($frozenTime);

        $leaveDate = Carbon::create(2026, 9, 15)->toDateString();

        $postResponse = $this->actingAs($this->staffUser, 'staff')
            ->from(route('leaverequests.staff'))
            ->post(route('save-leaverequests.staff'), [
                'leave_type_id' => $this->clType->id,
                'start_date' => $leaveDate,
                'end_date' => $leaveDate,
                'reason' => 'Unique timestamp test leave ' . $frozenTime->timestamp,
            ]);

        $postResponse->assertRedirect(route('leaverequests.staff'));

        $leaveRequest = HrmsLeaveRequest::where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($leaveRequest);
        $this->assertEquals('10-09-2026 02:35 PM', $leaveRequest->created_at->format('d-m-Y h:i A'));

        $staffView = $this->actingAs($this->staffUser, 'staff')->get(route('leaverequests.staff'));
        $staffView->assertStatus(200);
        $staffView->assertSee('Request Submitted Date');
        $staffView->assertSee('10-09-2026 02:35 PM');
    }

    public function test_admin_views_and_export_display_submission_date_and_time()
    {
        $frozenTime = Carbon::create(2026, 9, 10, 14, 35, 0);
        Carbon::setTestNow($frozenTime);

        $leaveDate = Carbon::create(2026, 9, 16)->toDateString();

        $postResponse = $this->actingAs($this->adminUser)
            ->from(route('leaverequests'))
            ->post('/save-leaverequests', [
                'employee_id' => $this->employee->id,
                'leave_type_id' => $this->clType->id,
                'start_date' => $leaveDate,
                'end_date' => $leaveDate,
                'reason' => 'Admin submission timestamp test ' . $frozenTime->timestamp,
            ]);

        $postResponse->assertRedirect(route('leaverequests'));

        $adminLeaveRequestsView = $this->actingAs($this->adminUser)->get(route('leaverequests'));
        $adminLeaveRequestsView->assertStatus(200);
        $adminLeaveRequestsView->assertSee('Request Submitted Date');
        $adminLeaveRequestsView->assertSee('10-09-2026 02:35 PM');

        $employeeLeavesView = $this->actingAs($this->adminUser)->get(route('employeeleaves', [
            'employee_id' => $this->employee->id,
        ]));
        $employeeLeavesView->assertStatus(200);
        $employeeLeavesView->assertSee('Leave Submitted Date & Time', false);
        $employeeLeavesView->assertSee('10-09-2026 02:35 PM');

        $exportResponse = $this->actingAs($this->adminUser)->get(route('employeeleaves.export', [
            'employee_id' => $this->employee->id,
        ]));
        $exportResponse->assertStatus(200);
        $csvContent = $exportResponse->streamedContent();
        $this->assertStringContainsString('Leave Submitted Date & Time', $csvContent);
        $this->assertStringContainsString('10-09-2026 02:35 PM', $csvContent);
    }
}
