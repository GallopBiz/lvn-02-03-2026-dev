<?php

namespace Tests\Feature;

use App\Models\Academic\Attendance;
use App\Models\Academic\AttendanceDetail;
use App\Models\Classes;
use App\Models\Classname;
use App\Models\HrmsEmployee;
use App\Models\Staff;
use App\Models\Student_registration;
use App\Models\TeacherSubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyAttendanceDateRangeAndDeleteTest extends TestCase
{
    protected $reportStudentIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Create test classes
        Classname::updateOrCreate(['id' => 999], ['class_name' => '99', 'is_delete' => 0]);
        Classes::updateOrCreate(['id' => 999], ['class_name' => '99', 'section_name' => 'Aryabhatta', 'is_delete' => 0]);

        // Create teachers
        HrmsEmployee::updateOrCreate(['id' => 201], ['first_name' => 'Teacher', 'last_name' => 'One', 'is_delete' => 0]);
        HrmsEmployee::updateOrCreate(['id' => 202], ['first_name' => 'Teacher', 'last_name' => 'Two', 'is_delete' => 0]);

        TeacherSubject::updateOrCreate(['id' => 901], [
            'teacher_id' => 201,
            'class_id' => 999,
            'section_name' => 'Aryabhatta',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Attendance::whereIn('Teacher_id', [201, 202])->delete();
        if (!empty($this->reportStudentIds)) {
            Student_registration::whereIn('id', $this->reportStudentIds)->delete();
        }
        TeacherSubject::whereIn('id', [901])->delete();
        Classes::where('id', 999)->delete();
        Classname::where('id', 999)->delete();
        HrmsEmployee::whereIn('id', [201, 202])->delete();

        parent::tearDown();
    }

    public function test_date_range_filter_returns_records_within_range()
    {
        $admin = User::first() ?: User::factory()->create();

        $att1 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $att2 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-15',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 9,
            'absent_count' => 1,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $att3 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-20',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 8,
            'absent_count' => 2,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->get(route('dailyattandence', [
            'from_date' => '2026-11-12',
            'to_date' => '2026-11-18',
        ]));

        $response->assertStatus(200);
        $recent = $response->viewData('recentAttendance');
        $recentIds = $recent->pluck('id')->toArray();

        $this->assertContains($att2->id, $recentIds);
        $this->assertNotContains($att1->id, $recentIds);
        $this->assertNotContains($att3->id, $recentIds);
    }

    public function test_class_and_section_filters_return_matching_attendance_records()
    {
        $admin = User::first() ?: User::factory()->create();

        $matchingAttendance = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-11',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 998,
            'class_name' => '98',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-12',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->get(route('dailyattandence', [
            'history_class_id' => 999,
            'history_section_name' => 'Aryabhatta',
        ]));

        $response->assertStatus(200);
        $recentIds = $response->viewData('recentAttendance')->pluck('id')->toArray();
        $this->assertSame([$matchingAttendance->id], $recentIds);
        $this->assertContains('Kautilya', $response->viewData('historySections')->all());
    }

    public function test_april_monthly_report_loads_without_a_previous_period()
    {
        $admin = User::first() ?: User::factory()->create();

        $response = $this->actingAs($admin)->get(route('academic.attendance.monthly-report', [
            'academic_session' => '2025-2026',
            'class_id' => 999,
            'section_name' => 'Aryabhatta',
            'month' => 4,
            'year' => 2026,
        ]));

        $response->assertStatus(200);
        $this->assertNotNull($response->viewData('report'));
    }

    public function test_monthly_report_includes_attendance_saved_with_underscored_session()
    {
        $admin = User::first() ?: User::factory()->create();
        $student = Student_registration::create([
            'form_number' => 'TEST_ATT_SESSION_VARIANT_' . uniqid(),
            'scholar_no' => 'TEST_ATT_SESSION_VARIANT_' . uniqid(),
            'student_name' => 'Session Variant Student',
            'class_name' => '999',
            'section_name' => 'Aryabhatta',
            'registration_date' => '2020-04-01',
        ]);
        $this->reportStudentIds[] = $student->id;
        $attendance = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-18',
            'academic_session' => '2026_2027',
            'total_students' => 1,
            'present_count' => 1,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);
        AttendanceDetail::create([
            'attendance_id' => $attendance->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        $response = $this->actingAs($admin)->get(route('academic.attendance.monthly-report', [
            'academic_session' => '2026-2027',
            'class_id' => 999,
            'section_name' => 'Aryabhatta',
            'month' => 11,
            'year' => 2026,
        ]));

        $response->assertStatus(200);
        $row = $response->viewData('report')['rows']->firstWhere('student_id', $student->id);
        $this->assertNotNull($row, 'The monthly report did not include the test student.');
        $this->assertSame('present', $row['cells'][18]['type']);
    }

    public function test_monthly_report_includes_records_from_multiple_staff_for_same_date()
    {
        $admin = User::first() ?: User::factory()->create();
        $students = collect([
            [
                'form_number' => 'TEST_ATT_DUPLICATE_A_' . uniqid(),
                'scholar_no' => 'TEST_ATT_DUPLICATE_A_' . uniqid(),
                'student_name' => 'First Staff Student',
            ],
            [
                'form_number' => 'TEST_ATT_DUPLICATE_B_' . uniqid(),
                'scholar_no' => 'TEST_ATT_DUPLICATE_B_' . uniqid(),
                'student_name' => 'Second Staff Student',
            ],
        ])->map(function (array $studentData) {
            $student = Student_registration::create(array_merge($studentData, [
                'class_name' => '999',
                'section_name' => 'Kautilya',
                'registration_date' => '2020-04-01',
            ]));
            $this->reportStudentIds[] = $student->id;

            return $student;
        });

        foreach ($students as $index => $student) {
            $attendance = Attendance::create([
                'Teacher_id' => 201 + $index,
                'class_id' => 999,
                'class_name' => '99',
                'section_name' => 'Kautilya',
                'attendance_date' => '2026-04-08',
                'academic_session' => '2025-2026',
                'total_students' => 1,
                'present_count' => 1,
                'absent_count' => 0,
                'leave_count' => 0,
                'is_delete' => 0,
            ]);
            AttendanceDetail::create([
                'attendance_id' => $attendance->id,
                'student_id' => $student->id,
                'status' => 'present',
            ]);
        }

        $response = $this->actingAs($admin)->get(route('academic.attendance.monthly-report', [
            'academic_session' => '2025-2026',
            'class_id' => 999,
            'section_name' => 'Kautilya',
            'month' => 4,
            'year' => 2026,
        ]));

        $response->assertStatus(200);
        foreach ($students as $student) {
            $row = $response->viewData('report')['rows']->firstWhere('student_id', $student->id);
            $this->assertNotNull($row);
            $this->assertSame('present', $row['cells'][8]['type']);
        }
    }

    public function test_single_delete_deletes_unlocked_attendance()
    {
        $admin = User::first() ?: User::factory()->create();

        $att = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->delete(route('dailyattandence.delete', $att->id));
        $response->assertRedirect(route('dailyattandence'));
        $response->assertSessionHas('success');

        $this->assertEquals(1, $att->fresh()->is_delete);
    }

    public function test_single_delete_fails_when_attendance_is_locked()
    {
        $admin = User::first() ?: User::factory()->create();

        $att = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 1,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->delete(route('dailyattandence.delete', $att->id));
        $response->assertRedirect(route('dailyattandence'));
        $response->assertSessionHas('error', 'Attendance for this date is locked and cannot be deleted.');

        $this->assertEquals(0, $att->fresh()->is_delete);
    }

    public function test_bulk_delete_deletes_multiple_unlocked_attendances()
    {
        $admin = User::first() ?: User::factory()->create();

        $att1 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);

        $att2 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-11',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 9,
            'absent_count' => 1,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->post(route('dailyattandence.bulk-delete'), [
            'attendance_ids' => [$att1->id, $att2->id],
        ]);

        $response->assertRedirect(route('dailyattandence'));
        $response->assertSessionHas('success');

        $this->assertEquals(1, $att1->fresh()->is_delete);
        $this->assertEquals(1, $att2->fresh()->is_delete);
    }

    public function test_bulk_delete_fails_if_any_selected_attendance_is_locked()
    {
        $admin = User::first() ?: User::factory()->create();

        $att1 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);

        $att2 = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-11',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 9,
            'absent_count' => 1,
            'leave_count' => 0,
            'is_locked' => 1,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->post(route('dailyattandence.bulk-delete'), [
            'attendance_ids' => [$att1->id, $att2->id],
        ]);

        $response->assertRedirect(route('dailyattandence'));
        $response->assertSessionHas('error', 'Attendance is locked for one or more selected records and cannot be deleted.');

        $this->assertEquals(0, $att1->fresh()->is_delete);
        $this->assertEquals(0, $att2->fresh()->is_delete);
    }

    public function test_monthly_bulk_delete_respects_class_section_and_all_classes_scopes()
    {
        $admin = User::first() ?: User::factory()->create();
        $createAttendance = function (int $classId, string $className, string $section, string $date) {
            return Attendance::create([
                'Teacher_id' => 201,
                'class_id' => $classId,
                'class_name' => $className,
                'section_name' => $section,
                'attendance_date' => $date,
                'academic_session' => '2025-2026',
                'total_students' => 10,
                'present_count' => 10,
                'absent_count' => 0,
                'leave_count' => 0,
                'is_locked' => 0,
                'is_delete' => 0,
            ]);
        };

        $classSectionAttendance = $createAttendance(999, '99', 'Aryabhatta', '1901-02-05');
        $classOtherSectionAttendance = $createAttendance(999, '99', 'Kautilya', '1901-02-06');
        $otherClassAttendance = $createAttendance(998, '98', 'Aryabhatta', '1901-02-07');
        $otherMonthAttendance = $createAttendance(999, '99', 'Aryabhatta', '1901-03-05');

        $this->actingAs($admin)->post(route('dailyattandence.bulk-delete-month'), [
            'month_year' => '1901-02',
            'class_id' => '999',
            'section_name' => 'Aryabhatta',
        ])->assertSessionHas('success');

        $this->assertEquals(1, $classSectionAttendance->fresh()->is_delete);
        $this->assertEquals(0, $classOtherSectionAttendance->fresh()->is_delete);
        $this->assertEquals(0, $otherClassAttendance->fresh()->is_delete);
        $this->assertEquals(0, $otherMonthAttendance->fresh()->is_delete);

        $this->actingAs($admin)->post(route('dailyattandence.bulk-delete-month'), [
            'month_year' => '1901-02',
            'class_id' => '999',
            'section_name' => '',
        ])->assertSessionHas('success');

        $this->assertEquals(1, $classOtherSectionAttendance->fresh()->is_delete);
        $this->assertEquals(0, $otherClassAttendance->fresh()->is_delete);

        $this->actingAs($admin)->post(route('dailyattandence.bulk-delete-month'), [
            'month_year' => '1901-02',
            'class_id' => '',
            'section_name' => '',
        ])->assertSessionHas('success');

        $this->assertEquals(1, $otherClassAttendance->fresh()->is_delete);
        $this->assertEquals(0, $otherMonthAttendance->fresh()->is_delete);
    }

    public function test_monthly_bulk_delete_skips_locked_records_and_reports_them()
    {
        $admin = User::first() ?: User::factory()->create();
        $unlockedAttendance = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '1902-01-05',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);
        $lockedAttendance = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Kautilya',
            'attendance_date' => '1902-01-06',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 1,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->post(route('dailyattandence.bulk-delete-month'), [
            'month_year' => '1902-01',
            'class_id' => '999',
            'section_name' => '',
        ]);

        $response->assertSessionHas('success');
        $response->assertSessionHas('warning', 'Skipped 1 locked attendance record(s). Unlock them if you want to delete them.');
        $this->assertEquals(1, $unlockedAttendance->fresh()->is_delete);
        $this->assertEquals(0, $lockedAttendance->fresh()->is_delete);
    }

    public function test_monthly_bulk_delete_warns_when_all_matching_records_are_locked()
    {
        $admin = User::first() ?: User::factory()->create();
        $lockedAttendance = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '1903-01-05',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 1,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($admin)->post(route('dailyattandence.bulk-delete-month'), [
            'month_year' => '1903-01',
            'class_id' => '999',
            'section_name' => '',
        ]);

        $response->assertSessionHas('warning', 'No attendance records were deleted because all 1 matching record(s) are locked. Unlock them first.');
        $this->assertEquals(0, $lockedAttendance->fresh()->is_delete);
    }

    private function createTeacher(int $empId, string $name, string $role = 'Academic')
    {
        return new class($empId, $name, $role) extends \Illuminate\Foundation\Auth\User {
            public $id;
            public $name;
            public $role;
            public $employee_id;

            public function __construct($empId, $name, $role)
            {
                $this->id = 1000 + $empId;
                $this->name = $name;
                $this->role = $role;
                $this->employee_id = $empId;
            }
        };
    }

    public function test_staff_can_delete_own_unlocked_attendance_but_not_locked()
    {
        $staffUser = $this->createTeacher(201, 'Teacher One');

        $att = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-10',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 0,
            'is_delete' => 0,
        ]);

        $response = $this->actingAs($staffUser, 'staff')->delete(route('dailyattandence.delete', $att->id));
        $response->assertRedirect(route('dailyattandence'));
        $response->assertSessionHas('success');
        $this->assertEquals(1, $att->fresh()->is_delete);

        // Now test locked attendance deletion by staff
        $lockedAtt = Attendance::create([
            'Teacher_id' => 201,
            'class_id' => 999,
            'class_name' => '99',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-12',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_locked' => 1,
            'is_delete' => 0,
        ]);

        $lockedResponse = $this->actingAs($staffUser, 'staff')->delete(route('dailyattandence.delete', $lockedAtt->id));
        $lockedResponse->assertRedirect(route('dailyattandence'));
        $lockedResponse->assertSessionHas('error', 'Attendance for this date is locked and cannot be deleted.');
        $this->assertEquals(0, $lockedAtt->fresh()->is_delete);
    }

    public function test_students_for_class_does_not_leak_students_when_class_id_matches_another_class_name()
    {
        $controller = app(\App\Http\Controllers\Academic\AttendanceController::class);
        $method = new \ReflectionMethod($controller, 'studentsForClass');
        $method->setAccessible(true);

        // Class 9 in DB has id 12
        $class9 = Classes::where('class_name', '09')->where('id', 12)->first();
        if (!$class9) {
            $class9 = Classes::updateOrCreate(['id' => 12], ['class_name' => '09', 'section_name' => 'Kautilya', 'is_delete' => 0]);
        }

        $studentClass12 = \App\Models\Student_registration::updateOrCreate(
            ['form_number' => 'TEST_CLS12_LEAK'],
            [
                'scholar_no' => '999901',
                'student_name' => 'Class 12 Student',
                'class_name' => '12',
                'section_name' => 'Kautilya',
                'registration_date' => '2026-04-01',
            ]
        );

        $studentClass9 = \App\Models\Student_registration::updateOrCreate(
            ['form_number' => 'TEST_CLS09_VALID'],
            [
                'scholar_no' => '999902',
                'student_name' => 'Class 09 Student',
                'class_name' => '09',
                'section_name' => 'Kautilya',
                'registration_date' => '2026-04-01',
            ]
        );

        try {
            // Fetch students for Class 9 using classId 12
            $students = $method->invoke($controller, 12, 'Kautilya', false)->get();

            // Must include Class 09 student
            $this->assertTrue($students->contains('id', $studentClass9->id), 'Class 9 student must be included');

            // Must NOT include Class 12 student
            $this->assertFalse($students->contains('id', $studentClass12->id), 'Class 12 student must NOT leak into Class 9');
        } finally {
            $studentClass12->delete();
            $studentClass9->delete();
        }
    }
}
