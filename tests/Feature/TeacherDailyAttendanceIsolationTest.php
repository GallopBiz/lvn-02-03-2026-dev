<?php

namespace Tests\Feature;

use App\Http\Controllers\Academic\AttendanceController;
use App\Models\Academic\Attendance;
use App\Models\Classes;
use App\Models\Student_registration;
use App\Models\TeacherSubject;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

class TeacherDailyAttendanceIsolationTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['mysql', 'dynamic'];

    protected $createdStudentIds = [];

    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdStudentIds)) {
            Student_registration::whereIn('id', $this->createdStudentIds)->delete();
        }

        parent::tearDown();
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

            public function hasRole($roles, ?string $guard = null): bool
            {
                return false;
            }
        };
    }

    public function test_teacher_only_sees_own_attendance_records()
    {
        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');
        $teacherB = $this->createTeacher(102, 'Teacher Two', 'Academic');

        TeacherSubject::whereIn('teacher_id', [101, 102])->delete();
        TeacherSubject::create([
            'teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);
        TeacherSubject::create([
            'teacher_id' => 102,
            'class_id' => '10',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereIn('Teacher_id', [101, 102])->delete();

        $attA = Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $attB = Attendance::create([
            'Teacher_id' => 102,
            'class_id' => '10',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        // When Teacher A is logged in as staff
        $this->actingAs($teacherA, 'staff');
        session(['auth_portal' => 'staff']);
        $controller = app(AttendanceController::class);
        $method = new \ReflectionMethod(AttendanceController::class, 'accessibleAttendanceQuery');
        $method->setAccessible(true);

        /** @var \Illuminate\Database\Eloquent\Builder $queryA */
        $queryA = $method->invoke($controller, false);
        $recordsA = $queryA->pluck('id')->all();

        $this->assertContains($attA->id, $recordsA, 'Teacher A should see own attendance record.');
        $this->assertNotContains($attB->id, $recordsA, 'Teacher A must NOT see Teacher B attendance record.');

        // When Teacher B is logged in as staff
        $this->actingAs($teacherB, 'staff');
        /** @var \Illuminate\Database\Eloquent\Builder $queryB */
        $queryB = $method->invoke($controller, false);
        $recordsB = $queryB->pluck('id')->all();

        $this->assertContains($attB->id, $recordsB, 'Teacher B should see own attendance record.');
        $this->assertNotContains($attA->id, $recordsB, 'Teacher B must NOT see Teacher A attendance record.');
    }

    public function test_duplicate_attendance_check_is_teacher_and_date_isolated()
    {
        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');
        $teacherB = $this->createTeacher(102, 'Teacher Two', 'Academic');

        TeacherSubject::whereIn('teacher_id', [101, 102])->delete();
        TeacherSubject::create([
            'teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);
        TeacherSubject::create([
            'teacher_id' => 102,
            'class_id' => '10',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereIn('Teacher_id', [101, 102])->delete();

        Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $controller = app(AttendanceController::class);

        // Teacher A on the marked date (2026-11-17): duplicate alert should trigger
        $this->actingAs($teacherA, 'staff');
        session(['auth_portal' => 'staff']);
        $reqMarkedDate = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-11-17',
            'class_id' => '4',
            'section_name' => 'Kautilya',
        ]);
        $resMarkedDate = $controller->checkMarked($reqMarkedDate)->getData(true);
        $this->assertTrue($resMarkedDate['already_marked'], 'Teacher A should see already_marked = true on the date they submitted.');

        // Teacher A on a different date (2026-11-18): duplicate alert should NOT trigger
        $reqOtherDate = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-11-18',
            'class_id' => '4',
            'section_name' => 'Kautilya',
        ]);
        $resOtherDate = $controller->checkMarked($reqOtherDate)->getData(true);
        $this->assertFalse($resOtherDate['already_marked'], 'Teacher A should NOT see already_marked on a date they have not submitted.');

        // Teacher B on the same date (2026-11-17): duplicate alert should NOT trigger for Teacher B
        $this->actingAs($teacherB, 'staff');
        session(['auth_portal' => 'staff']);
        $reqTeacherB = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-11-17',
            'class_id' => '10',
            'section_name' => 'Kautilya',
        ]);
        $resTeacherB = $controller->checkMarked($reqTeacherB)->getData(true);
        $this->assertFalse($resTeacherB['already_marked'], 'Teacher B must NOT see duplicate alert for Teacher A submission.');
    }

    public function test_teacher_cannot_submit_duplicate_attendance_for_same_date()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');

        TeacherSubject::where('teacher_id', 101)->delete();
        TeacherSubject::create([
            'teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        $student = new Student_registration();
        $student->class_id = '4';
        $student->class_name = '01';
        $student->section_name = 'Kautilya';
        $student->student_name = 'Isolation Test Student';
        $student->form_number = 'ISOLATION_TEST_001';
        $student->registration_date = '2026-04-01';
        $student->save();

        Attendance::where('Teacher_id', 101)->delete();

        Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 1,
            'present_count' => 1,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $this->actingAs($teacherA, 'staff');
        session(['auth_portal' => 'staff']);

        // Attempting to submit attendance again for 2026-11-17
        $response = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-11-17',
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [
                (string) $student->id => 'present',
            ],
        ]);

        if ($response->exception) {
            throw $response->exception;
        }

        $response->assertSessionHas('error', 'Attendance has already been submitted for this date.');
    }

    public function test_different_teacher_cannot_duplicate_class_section_date_but_can_submit_on_later_date()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');
        $teacherB = $this->createTeacher(102, 'Teacher Two', 'Academic');

        TeacherSubject::whereIn('teacher_id', [101, 102])->delete();
        foreach ([101, 102] as $teacherId) {
            TeacherSubject::create([
                'teacher_id' => $teacherId,
                'class_id' => '4',
                'section_name' => 'Kautilya',
                'role' => 'Class Teacher',
                'is_delete' => 0,
            ]);
        }

        $student = new Student_registration();
        $student->class_id = '4';
        $student->class_name = '01';
        $student->section_name = 'Kautilya';
        $student->student_name = 'Cross Teacher Duplicate Student';
        $student->form_number = 'CROSS_TEACHER_DUPLICATE_' . uniqid();
        $student->registration_date = '2026-04-01';
        $student->save();
        $this->createdStudentIds[] = $student->id;

        Attendance::whereIn('Teacher_id', [101, 102])->delete();
        Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 1,
            'present_count' => 1,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $this->actingAs($teacherB, 'staff');
        session(['auth_portal' => 'staff']);

        $duplicateResponse = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-11-17',
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [
                (string) $student->id => 'present',
            ],
        ]);
        $duplicateResponse->assertSessionHas('error', 'Attendance has already been submitted for this date.');

        $laterDateResponse = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-11-18',
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [
                (string) $student->id => 'present',
            ],
        ]);
        $laterDateResponse->assertSessionHas('success', 'Attendance saved successfully.');
        $this->assertDatabaseHas('academic_attendance', [
            'Teacher_id' => 102,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-18',
            'is_delete' => 0,
        ]);
    }

    public function test_other_teachers_can_mark_attendance_independently_on_same_date()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');
        $teacherB = $this->createTeacher(102, 'Teacher Two', 'Academic');

        TeacherSubject::whereIn('teacher_id', [101, 102])->delete();
        TeacherSubject::create([
            'teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);
        TeacherSubject::create([
            'teacher_id' => 102,
            'class_id' => '4',
            'section_name' => 'Aryabhatta',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereIn('Teacher_id', [101, 102])->delete();

        // Teacher A has already marked attendance for 2026-11-17
        Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 1,
            'present_count' => 1,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        // Student for Teacher B's section
        $studentB = new Student_registration();
        $studentB->class_id = '4';
        $studentB->class_name = '01';
        $studentB->section_name = 'Aryabhatta';
        $studentB->student_name = 'Teacher B Student';
        $studentB->form_number = 'TB_STUDENT_' . uniqid();
        $studentB->registration_date = '2026-04-01';
        $studentB->save();
        $this->createdStudentIds[] = $studentB->id;

        // Teacher B logs in and marks attendance on the SAME date (2026-11-17)
        $this->actingAs($teacherB, 'staff');
        session(['auth_portal' => 'staff']);

        $response = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-11-17',
            'class_id' => '4',
            'section_name' => 'Aryabhatta',
            'academic_session' => '2025-2026',
            'attendance' => [
                (string) $studentB->id => 'present',
            ],
        ]);

        $response->assertSessionHas('success', 'Attendance saved successfully.');

        // Verify attendance record exists in DB for Teacher B
        $this->assertDatabaseHas('academic_attendance', [
            'Teacher_id' => 102,
            'class_id' => '4',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-11-17',
            'is_delete' => 0,
        ]);
    }

    public function test_admin_can_view_all_teachers_attendance_records()
    {
        $teacherA = $this->createTeacher(101, 'Teacher One', 'Academic');
        $teacherB = $this->createTeacher(102, 'Teacher Two', 'Academic');

        Attendance::whereIn('Teacher_id', [101, 102])->delete();

        $attA = Attendance::create([
            'Teacher_id' => 101,
            'class_id' => '4',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $attB = Attendance::create([
            'Teacher_id' => 102,
            'class_id' => '10',
            'section_name' => 'Kautilya',
            'attendance_date' => '2026-11-17',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        // Admin login
        $admin = new class extends \Illuminate\Foundation\Auth\User {
            public $id = 9999;
            public $name = 'Admin User';
            public $role = 'Admin';
            public $type = 'a';
        };

        $this->actingAs($admin, 'web');

        $controller = app(AttendanceController::class);
        $method = new \ReflectionMethod(AttendanceController::class, 'accessibleAttendanceQuery');
        $method->setAccessible(true);

        /** @var \Illuminate\Database\Eloquent\Builder $queryAdmin */
        $queryAdmin = $method->invoke($controller, false);
        $recordsAdmin = $queryAdmin->pluck('id')->all();

        $this->assertContains($attA->id, $recordsAdmin, 'Admin should be able to view Teacher A attendance.');
        $this->assertContains($attB->id, $recordsAdmin, 'Admin should be able to view Teacher B attendance.');
    }

    public function test_empty_section_check_does_not_leak_another_sections_already_marked_alert()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $admin = \App\Models\User::first() ?: new class extends \App\Models\User {
            public $id = 9999;
            public $name = 'Admin User';
            public $role = 'Admin';
            public $type = 'a';
        };
        $this->actingAs($admin, 'web');

        $classRow = Classes::where('class_name', '06')->where('section_name', 'Aryabhatta')->first()
            ?: Classes::where('class_name', '06')->first();
        if (!$classRow) {
            $this->markTestSkipped('Class 06 fixture missing.');
        }

        Attendance::whereDate('attendance_date', '2026-12-08')
            ->where('class_name', '06')
            ->delete();

        Attendance::create([
            'Teacher_id' => 101,
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-12-08',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $controller = app(AttendanceController::class);

        // Selecting Class 06 with empty section_name must NOT report Aryabhatta as already marked
        $emptySectionReq = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'section_name' => '',
        ]);
        $emptyRes = $controller->checkMarked($emptySectionReq)->getData(true);
        $this->assertFalse($emptyRes['already_marked'], 'Empty section_name must not match another section.');

        $pageRes = $this->get(route('dailyattandence', [
            'date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'section_name' => '',
        ]));
        $pageRes->assertStatus(200)
            ->assertDontSee('Duplicate attendance submission is disabled', false);

        // Explicit Aryabhatta check MUST report already_marked = true
        $aryaReq = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'section_name' => 'Aryabhatta',
        ]);
        $this->assertTrue($controller->checkMarked($aryaReq)->getData(true)['already_marked']);

        // Explicit Kautilya check MUST report already_marked = false
        $kautReq = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'section_name' => 'Kautilya',
        ]);
        $this->assertFalse($controller->checkMarked($kautReq)->getData(true)['already_marked']);
    }

    public function test_three_teachers_can_independently_mark_three_sections_of_same_class_on_same_date()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $classRow = Classes::where('class_name', '06')->first();
        if (!$classRow) {
            $this->markTestSkipped('Class 06 fixture missing.');
        }

        $sections = ['Aryabhatta', 'Kautilya', 'Ramanujan'];
        $teacherIds = [201, 202, 203];

        TeacherSubject::whereIn('teacher_id', $teacherIds)->delete();
        Attendance::whereDate('attendance_date', '2026-12-08')
            ->where('class_name', '06')
            ->delete();

        $studentsBySection = [];
        foreach ($sections as $idx => $section) {
            $tid = $teacherIds[$idx];
            TeacherSubject::create([
                'teacher_id' => $tid,
                'class_id' => (string) $classRow->id,
                'section_name' => $section,
                'role' => 'Class Teacher',
                'is_delete' => 0,
            ]);

            $stu = new Student_registration();
            $stu->class_id = (string) $classRow->id;
            $stu->class_name = '06';
            $stu->section_name = $section;
            $stu->student_name = 'Section Test Student ' . $section;
            $stu->form_number = 'SEC_TEST_' . $section . '_' . uniqid();
            $stu->registration_date = '2026-04-01';
            $stu->save();
            $this->createdStudentIds[] = $stu->id;
            $studentsBySection[$section] = $stu;
        }

        foreach ($sections as $idx => $section) {
            $teacher = $this->createTeacher($teacherIds[$idx], 'Teacher ' . $section, 'Academic');
            $this->actingAs($teacher, 'staff');
            session(['auth_portal' => 'staff']);

            $res = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
                'attendance_date' => '2026-12-08',
                'class_id' => (string) $classRow->id,
                'class_name' => '06',
                'section_name' => $section,
                'academic_session' => '2025-2026',
                'attendance' => [
                    (string) $studentsBySection[$section]->id => 'present',
                ],
            ]);

            $res->assertSessionHas('success', 'Attendance saved successfully.');
            $this->assertDatabaseHas('academic_attendance', [
                'Teacher_id' => $teacherIds[$idx],
                'class_id' => (string) $classRow->id,
                'section_name' => $section,
                'attendance_date' => '2026-12-08',
                'is_delete' => 0,
            ]);
        }

        // Duplicate submission for the SAME class + section + date must still be blocked
        $firstTeacher = $this->createTeacher($teacherIds[0], 'Teacher Aryabhatta', 'Academic');
        $this->actingAs($firstTeacher, 'staff');
        session(['auth_portal' => 'staff']);

        $dupRes = $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'academic_session' => '2025-2026',
            'attendance' => [
                (string) $studentsBySection['Aryabhatta']->id => 'present',
            ],
        ]);
        $dupRes->assertSessionHas('error', 'Attendance has already been submitted for this date.');
    }

    public function test_section_access_edit_before_lock_locked_protection_and_cross_section_overwrite_prevention()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $classRow = Classes::where('class_name', '06')->first();
        if (!$classRow) {
            $this->markTestSkipped('Class 06 fixture missing.');
        }

        $teacherArya = $this->createTeacher(301, 'Teacher Aryabhatta', 'Academic');
        $teacherKaut = $this->createTeacher(302, 'Teacher Kautilya', 'Academic');

        TeacherSubject::whereIn('teacher_id', [301, 302])->delete();
        // Teacher 301: Class Teacher ONLY for Class 06 Aryabhatta (and Subject/Regular Teacher for Kautilya)
        TeacherSubject::create([
            'teacher_id' => 301,
            'class_id' => (string) $classRow->id,
            'section_name' => 'Aryabhatta',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);
        TeacherSubject::create([
            'teacher_id' => 301,
            'class_id' => (string) $classRow->id,
            'section_name' => 'Kautilya',
            'role' => 'Regular Teacher',
            'is_delete' => 0,
        ]);
        TeacherSubject::create([
            'teacher_id' => 302,
            'class_id' => (string) $classRow->id,
            'section_name' => 'Kautilya',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereDate('attendance_date', '2026-12-08')->where('class_name', '06')->delete();

        $stuArya = new Student_registration();
        $stuArya->class_id = (string) $classRow->id;
        $stuArya->class_name = '06';
        $stuArya->section_name = 'Aryabhatta';
        $stuArya->student_name = 'Arya Student Guard';
        $stuArya->form_number = 'GUARD_ARYA_' . uniqid();
        $stuArya->registration_date = '2026-04-01';
        $stuArya->save();
        $this->createdStudentIds[] = $stuArya->id;

        $stuKaut = new Student_registration();
        $stuKaut->class_id = (string) $classRow->id;
        $stuKaut->class_name = '06';
        $stuKaut->section_name = 'Kautilya';
        $stuKaut->student_name = 'Kaut Student Guard';
        $stuKaut->form_number = 'GUARD_KAUT_' . uniqid();
        $stuKaut->registration_date = '2026-04-01';
        $stuKaut->save();
        $this->createdStudentIds[] = $stuKaut->id;

        // 1. Teacher 301 marks Aryabhatta & Teacher 302 marks Kautilya on same date
        $this->actingAs($teacherArya, 'staff');
        session(['auth_portal' => 'staff']);
        $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuArya->id => 'present'],
        ])->assertSessionHas('success');

        $attArya = Attendance::where('Teacher_id', 301)->where('section_name', 'Aryabhatta')->whereDate('attendance_date', '2026-12-08')->firstOrFail();

        $this->actingAs($teacherKaut, 'staff');
        session(['auth_portal' => 'staff']);
        $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuKaut->id => 'present'],
        ])->assertSessionHas('success');

        $attKaut = Attendance::where('Teacher_id', 302)->where('section_name', 'Kautilya')->whereDate('attendance_date', '2026-12-08')->firstOrFail();

        // 2. Teacher 301 (Class Teacher of Aryabhatta) CANNOT mark or modify Kautilya (403)
        $this->actingAs($teacherArya, 'staff');
        session(['auth_portal' => 'staff']);
        $this->from(route('dailyattandence'))->post(route('dailyattandence'), [
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuKaut->id => 'absent'],
        ])->assertStatus(403);

        // Tampering with Kautilya's attendance_id is also blocked (404 from accessibleAttendanceQuery)
        $this->from(route('dailyattandence'))->post(route('dailyattandenceUpdateInfo'), [
            'attendance_id' => $attKaut->id,
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuKaut->id => 'absent'],
        ])->assertStatus(404);

        // Tampering with own Aryabhatta attendance_id while submitting Kautilya section is blocked (403)
        $this->from(route('dailyattandence'))->post(route('dailyattandenceUpdateInfo'), [
            'attendance_id' => $attArya->id,
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Kautilya',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuKaut->id => 'absent'],
        ])->assertStatus(403);

        // Kautilya record remains intact (present_count = 1, absent_count = 0)
        $attKaut->refresh();
        $this->assertEquals(1, $attKaut->present_count);
        $this->assertEquals(0, $attKaut->absent_count);

        // 3. Before locking: Teacher 301 CAN modify own unlocked Aryabhatta attendance
        $this->from(route('dailyattandence'))->post(route('dailyattandenceUpdateInfo'), [
            'attendance_id' => $attArya->id,
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuArya->id => 'absent'],
        ])->assertSessionHas('success');

        $attArya->refresh();
        $this->assertEquals(0, $attArya->present_count);
        $this->assertEquals(1, $attArya->absent_count);

        // 4. After locking: Teacher 301 CANNOT modify locked Aryabhatta attendance
        $this->post(route('dailyattandence.lock', $attArya->id))->assertSessionHas('success');
        $attArya->refresh();
        $this->assertTrue((bool) $attArya->is_locked);

        $this->from(route('dailyattandence'))->post(route('dailyattandenceUpdateInfo'), [
            'attendance_id' => $attArya->id,
            'attendance_date' => '2026-12-08',
            'class_id' => (string) $classRow->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'academic_session' => '2025-2026',
            'attendance' => [(string) $stuArya->id => 'present'],
        ])->assertSessionHas('error');

        $attArya->refresh();
        $this->assertEquals(0, $attArya->present_count);
        $this->assertEquals(1, $attArya->absent_count);
    }

    public function test_class_07_row_with_class_id_10_does_not_trigger_already_exists_for_class_10()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $class07 = Classes::firstOrCreate(
            ['id' => 10],
            ['class_name' => '07', 'section_name' => 'Aryabhatta']
        );
        $class10 = Classes::where('class_name', '10')->where('section_name', 'Aryabhatta')->first()
            ?: Classes::where('class_name', '10')->first();

        if (!$class10) {
            $this->markTestSkipped('Class 10 fixture missing.');
        }

        $teacherClass10 = $this->createTeacher(89, 'Teacher RD_255', 'Academic');
        TeacherSubject::where('teacher_id', 89)->delete();
        TeacherSubject::create([
            'teacher_id' => 89,
            'class_id' => (string) $class10->id,
            'section_name' => 'Aryabhatta',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereDate('attendance_date', '2026-09-01')
            ->whereIn('class_name', ['07', '10'])
            ->delete();

        // Class 07 Aryabhatta attendance recorded with class_id = 10
        Attendance::create([
            'Teacher_id' => 55,
            'class_id' => (string) $class07->id,
            'class_name' => $class07->class_name,
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-09-01',
            'academic_session' => '2026-2027',
            'total_students' => 5,
            'present_count' => 5,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $this->actingAs($teacherClass10, 'staff');
        session(['auth_portal' => 'staff']);

        $controller = app(AttendanceController::class);
        $req = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-09-01',
            'class_id' => (string) $class10->id,
            'section_name' => 'Aryabhatta',
        ]);
        $res = $controller->checkMarked($req)->getData(true);
        $this->assertFalse($res['already_marked'], 'Class 07 (class_id=10) must not collide with Class 10.');
    }

    public function test_class_teacher_sees_and_can_edit_admin_imported_attendance_for_own_section_only()
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckMenuPermission::class]);

        $class06Kautilya = Classes::where('class_name', '06')->where('section_name', 'Kautilya')->first()
            ?: Classes::firstOrCreate(['class_name' => '06', 'section_name' => 'Kautilya']);
        $class06Ramanujan = Classes::where('class_name', '06')->where('section_name', 'Ramanujan')->first()
            ?: Classes::firstOrCreate(['class_name' => '06', 'section_name' => 'Ramanujan']);
        $class06Aryabhatta = Classes::where('class_name', '06')->where('section_name', 'Aryabhatta')->first()
            ?: Classes::firstOrCreate(['class_name' => '06', 'section_name' => 'Aryabhatta']);

        $teacherRamanujan = $this->createTeacher(334, 'Teacher PC_334', 'Academic');
        TeacherSubject::where('teacher_id', 334)->delete();
        // Assigned via class_name / primary class row id (e.g. 9) while attendance uses section class row id (e.g. 29)
        TeacherSubject::create([
            'teacher_id' => 334,
            'class_id' => (string) $class06Kautilya->id,
            'section_name' => 'Ramanujan',
            'role' => 'Class Teacher',
            'is_delete' => 0,
        ]);

        Attendance::whereDate('attendance_date', '2026-09-07')
            ->where('class_name', '06')
            ->delete();

        $ramanujanImported = Attendance::create([
            'Teacher_id' => null,
            'class_id' => (string) $class06Ramanujan->id,
            'class_name' => '06',
            'section_name' => 'Ramanujan',
            'attendance_date' => '2026-09-07',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $aryabhattaOther = Attendance::create([
            'Teacher_id' => null,
            'class_id' => (string) $class06Aryabhatta->id,
            'class_name' => '06',
            'section_name' => 'Aryabhatta',
            'attendance_date' => '2026-09-07',
            'academic_session' => '2026-2027',
            'total_students' => 10,
            'present_count' => 9,
            'absent_count' => 1,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $this->actingAs($teacherRamanujan, 'staff');
        session(['auth_portal' => 'staff']);

        $pageRes = $this->get(route('dailyattandence', [
            'date' => '2026-09-07',
            'class_id' => (string) $class06Kautilya->id,
            'section_name' => 'Ramanujan',
            'academic_session' => '2026-2027',
        ]));

        $pageRes->assertStatus(200);
        $recentIds = $pageRes->viewData('recentAttendance')->pluck('id')->all();
        $this->assertContains($ramanujanImported->id, $recentIds, 'Class teacher must see unattributed/admin-imported attendance for own section.');
        $this->assertNotContains($aryabhattaOther->id, $recentIds, 'Class teacher must NOT see another section attendance.');
        $this->assertNotNull($pageRes->viewData('existingAttendance'));

        // Edit page for that attendance must open (not 404)
        $editRes = $this->get(route('dailyattandenceUpdate', $ramanujanImported->id));
        $editRes->assertStatus(200);

        // Editing another section's attendance must still be 404
        $otherEditRes = $this->get(route('dailyattandenceUpdate', $aryabhattaOther->id));
        $otherEditRes->assertStatus(404);
    }

    public function test_duplicate_check_respects_academic_session_when_provided()
    {
        $class06 = Classes::where('class_name', '06')->where('section_name', 'Ramanujan')->first()
            ?: Classes::firstOrCreate(['class_name' => '06', 'section_name' => 'Ramanujan']);

        Attendance::whereDate('attendance_date', '2026-09-07')
            ->where('class_name', '06')
            ->delete();

        Attendance::create([
            'Teacher_id' => 334,
            'class_id' => (string) $class06->id,
            'class_name' => '06',
            'section_name' => 'Ramanujan',
            'attendance_date' => '2026-09-07',
            'academic_session' => '2025-2026',
            'total_students' => 10,
            'present_count' => 10,
            'absent_count' => 0,
            'leave_count' => 0,
            'is_delete' => 0,
        ]);

        $controller = app(AttendanceController::class);

        $diffSessionReq = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-09-07',
            'class_id' => (string) $class06->id,
            'section_name' => 'Ramanujan',
            'academic_session' => '2026-2027',
        ]);
        $this->assertFalse($controller->checkMarked($diffSessionReq)->getData(true)['already_marked']);

        $sameSessionReq = Request::create(route('dailyattandence.check-marked'), 'GET', [
            'date' => '2026-09-07',
            'class_id' => (string) $class06->id,
            'section_name' => 'Ramanujan',
            'academic_session' => '2025-2026',
        ]);
        $this->assertTrue($controller->checkMarked($sameSessionReq)->getData(true)['already_marked']);
    }
}
