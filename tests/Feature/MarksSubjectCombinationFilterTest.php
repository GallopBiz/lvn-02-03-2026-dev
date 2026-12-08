<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\Marks;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\SubjectAssignStudent;
use App\Models\SubjectCombination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarksSubjectCombinationFilterTest extends TestCase
{
    protected array $createdAssignmentIds = [];
    protected array $createdCombinationIds = [];
    protected array $createdSubjectIds = [];
    protected array $createdStudentIds = [];
    protected array $createdTeacherSubjectIds = [];
    protected array $createdExamIds = [];
    protected array $createdMarksIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdMarksIds)) {
            DB::connection('dynamic')->table('marks')
                ->whereIn('marks_id', $this->createdMarksIds)
                ->delete();
            if (\Illuminate\Support\Facades\Schema::connection('dynamic')->hasTable('academic_students_marks')) {
                DB::connection('dynamic')->table('academic_students_marks')
                    ->whereIn('marks_id', $this->createdMarksIds)
                    ->delete();
            }
            DB::connection('dynamic')->table('previosly_saved_marks_entry')
                ->whereIn('id', $this->createdMarksIds)
                ->delete();
        }

        if (!empty($this->createdExamIds)) {
            DB::connection('dynamic')->table('academic_exam')
                ->whereIn('id', $this->createdExamIds)
                ->delete();
        }

        if (!empty($this->createdTeacherSubjectIds)) {
            DB::connection('dynamic')->table('teacher_subjects')
                ->whereIn('id', $this->createdTeacherSubjectIds)
                ->delete();
        }

        if (!empty($this->createdAssignmentIds)) {
            DB::connection('dynamic')->table('subject_assign_student')
                ->whereIn('id', $this->createdAssignmentIds)
                ->delete();
        }

        if (!empty($this->createdCombinationIds)) {
            DB::connection('dynamic')->table('combination_subject')
                ->whereIn('subject_combination_id', $this->createdCombinationIds)
                ->delete();
            DB::connection('dynamic')->table('subject_combinations')
                ->whereIn('id', $this->createdCombinationIds)
                ->delete();
        }

        if (!empty($this->createdSubjectIds)) {
            DB::connection('dynamic')->table('subjectmaster')
                ->whereIn('id', $this->createdSubjectIds)
                ->delete();
        }

        if (!empty($this->createdStudentIds)) {
            DB::connection('dynamic')->table('student_registration')
                ->whereIn('id', $this->createdStudentIds)
                ->delete();
        }

        parent::tearDown();
    }

    private function actingAsStaff(int $employeeId = 888001)
    {
        $staff = new class extends Staff {
            public function hasRole($roles, string $guard = null): bool
            {
                return false;
            }

            public function hasAnyRole(...$roles): bool
            {
                return false;
            }
        };

        $staff->id = 880000 + ($employeeId % 10000);
        $staff->name = 'Test Teacher';
        $staff->role = 'Academic';
        $staff->employee_id = $employeeId;

        return $this->actingAs($staff, 'staff');
    }

    private function resolveClassRow(string $className): object
    {
        $row = DB::connection('dynamic')->table('class_name')
            ->where('class_name', $className)
            ->first();

        $this->assertNotNull($row, "Class '{$className}' must exist in class_name table.");

        return $row;
    }

    private function createTestSubject(string $name, string $type = 'Skilled'): Subject
    {
        $subject = Subject::create([
            'subject_name' => $name,
            'subject_type' => $type,
            'is_delete' => 0,
        ]);
        DB::connection('dynamic')->table('subjectmaster')
            ->where('id', $subject->id)
            ->update(['is_delete' => 0]);

        $this->createdSubjectIds[] = (int) $subject->id;

        return $subject;
    }

    private function createTestCombination(string $name, array $subjectIds, ?string $classId = null): SubjectCombination
    {
        $comb = SubjectCombination::create([
            'combination_name' => $name,
            'class_id' => $classId,
            'is_delete' => 0,
        ]);
        DB::connection('dynamic')->table('subject_combinations')
            ->where('id', $comb->id)
            ->update(['is_delete' => 0]);

        $attach = [];
        foreach (array_values($subjectIds) as $index => $sid) {
            $attach[$sid] = ['subject_order' => $index + 1];
        }
        $comb->subjects()->attach($attach);

        $this->createdCombinationIds[] = (int) $comb->id;

        return $comb;
    }

    private function createTestStudent(string $name, object $classRow, string $sectionName, ?int $combinationId = null): int
    {
        $id = (int) DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => $name,
            'scholar_no' => 'TM-' . rand(10000, 99999),
            'class_id' => $classRow->id,
            'class_name' => $classRow->class_name,
            'section_name' => $sectionName,
            'type' => 's',
            'status' => 'r',
            'registration_date' => '2025-04-01',
            'json_str' => json_encode([
                'student_name' => $name,
                'section_name' => $sectionName,
                'combination_id' => $combinationId ? (string) $combinationId : null,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdStudentIds[] = $id;

        return $id;
    }

    private function assignStudentCombination(int $studentId, int $combinationId, string $className, ?string $sectionName = null): void
    {
        $assignment = SubjectAssignStudent::create([
            'class_name' => $className,
            'section_name' => $sectionName,
            'assign_this_combtoall' => (string) $combinationId,
            'students_details' => (string) $studentId,
            'is_delete' => 0,
        ]);

        $this->createdAssignmentIds[] = (int) $assignment->id;
    }

    private function grantTeacherSubject(int $teacherId, int $classId, string $sectionName, int $subjectId): void
    {
        $id = (int) DB::connection('dynamic')->table('teacher_subjects')->insertGetId([
            'teacher_id' => $teacherId,
            'class_id' => $classId,
            'section_name' => $sectionName,
            'subject_id' => $subjectId,
            'role' => 'Subject Teacher',
            'is_delete' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdTeacherSubjectIds[] = $id;
    }

    private function createTestExam(int $classId, string $examName = '__TEST_EXAM'): int
    {
        $id = (int) DB::connection('dynamic')->table('academic_exam')->insertGetId([
            'exam_group_id' => (string) Str::uuid(),
            'class_id' => $classId,
            'exam_name' => $examName . '_' . uniqid(),
            'exam_type' => 'PT-1',
            'max_marks_theory' => 80,
            'max_marks_practical' => 20,
            'fail_percent' => 33,
            'is_ser' => 0,
            'session_year' => config('database.connections.dynamic.database'),
            'created_by' => 999999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdExamIds[] = $id;

        return $id;
    }

    public function test_staff_marks_page_renders_and_filters_class_10_students_by_subject_id_and_combination()
    {
        $teacherId = (int) (\App\Models\HrmsEmployee::query()->value('id') ?: 1);
        $class10 = $this->resolveClassRow('10');
        $class09 = $this->resolveClassRow('09');
        $examId = $this->createTestExam((int) $class10->id);

        $english = $this->createTestSubject('__TEST_ENG_' . uniqid(), 'Core');
        $hindi = $this->createTestSubject('__TEST_HIN_' . uniqid(), 'Core');
        $food = $this->createTestSubject('__TEST_Food_' . uniqid(), 'Skilled');
        $foodDuplicateNameDifferentId = $this->createTestSubject($food->subject_name, 'Skilled');
        $maths = $this->createTestSubject('__TEST_MATH_' . uniqid(), 'Core');
        $science = $this->createTestSubject('__TEST_SCI_' . uniqid(), 'Core');
        $unassignedSubject = $this->createTestSubject('__TEST_UNASSIGNED_SUB_' . uniqid(), 'Skilled');

        $combEngHinFood = $this->createTestCombination('__TEST_C_FOOD1_' . uniqid(), [$english->id, $hindi->id, $food->id], (string) $class10->id);
        $combEngHinMaths = $this->createTestCombination('__TEST_C_MATH_' . uniqid(), [$english->id, $hindi->id, $maths->id], (string) $class10->id);
        $combEngFoodSci = $this->createTestCombination('__TEST_C_FOOD2_' . uniqid(), [$english->id, $food->id, $science->id], (string) $class10->id);
        $combEngHinSci = $this->createTestCombination('__TEST_C_SCI_' . uniqid(), [$english->id, $hindi->id, $science->id], (string) $class10->id);

        // Class 10 Aryabhatta students
        $studentA = $this->createTestStudent('Student A Food', $class10, 'Aryabhatta', $combEngHinFood->id);
        $studentB = $this->createTestStudent('Student B Maths', $class10, 'Aryabhatta', $combEngHinMaths->id);
        $studentC = $this->createTestStudent('Student C Food', $class10, 'Aryabhatta', $combEngFoodSci->id);
        $studentD = $this->createTestStudent('Student D Sci', $class10, 'Aryabhatta', $combEngHinSci->id);
        $studentNoComb = $this->createTestStudent('Student No Comb', $class10, 'Aryabhatta', null);

        // Student in another section & another class both assigned Food
        $otherSectionStudent = $this->createTestStudent('Student Kautilya Food', $class10, 'Kautilya', $combEngHinFood->id);
        $otherClassStudent = $this->createTestStudent('Student Class 09 Food', $class09, 'Aryabhatta', $combEngHinFood->id);

        // Notice section_name = null in subject_assign_student (matches existing Class 10 rows) and section = Aryabhatta
        $this->assignStudentCombination($studentA, $combEngHinFood->id, '10', null);
        $this->assignStudentCombination($studentB, $combEngHinMaths->id, '10', 'Aryabhatta');
        $this->assignStudentCombination($studentC, $combEngFoodSci->id, '10', null);
        $this->assignStudentCombination($studentD, $combEngHinSci->id, '10', 'Aryabhatta');
        $this->assignStudentCombination($otherSectionStudent, $combEngHinFood->id, '10', 'Kautilya');
        $this->assignStudentCombination($otherClassStudent, $combEngHinFood->id, '09', 'Aryabhatta');

        $this->grantTeacherSubject($teacherId, (int) $class10->id, 'Aryabhatta', $food->id);
        $this->grantTeacherSubject($teacherId, (int) $class10->id, 'Aryabhatta', $foodDuplicateNameDifferentId->id);
        $this->grantTeacherSubject($teacherId, (int) $class10->id, 'Aryabhatta', $maths->id);
        $this->grantTeacherSubject($teacherId, (int) $class10->id, 'Aryabhatta', $unassignedSubject->id);

        // Page renders cleanly for staff
        $this->actingAsStaff($teacherId)->get('/staff/marks')->assertStatus(200);

        // 1. Selecting Food (ID: $food->id) shows ONLY Student A and Student C
        $foodResp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class10->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $food->id,
            'exam_name' => $examId,
        ]);
        $foodResp->assertStatus(200);
        $foodIds = collect($foodResp->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame([$studentA, $studentC], $foodIds);

        // 2. Selecting different subject ID with same name excludes students (verifies filtering by ID, not name)
        $diffIdResp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class10->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $foodDuplicateNameDifferentId->id,
            'exam_name' => $examId,
        ]);
        $diffIdResp->assertStatus(200);
        $this->assertCount(0, $diffIdResp->json('students'));

        // 3. Changing subject to Maths refreshes to ONLY Student B
        $mathsResp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class10->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $maths->id,
            'exam_name' => $examId,
        ]);
        $mathsResp->assertStatus(200);
        $mathsIds = collect($mathsResp->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $this->assertSame([$studentB], $mathsIds);

        // 4. Selecting a subject assigned to NO student returns empty (never falls back to all students)
        $noneResp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class10->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $unassignedSubject->id,
            'exam_name' => $examId,
        ]);
        $noneResp->assertStatus(200);
        $this->assertCount(0, $noneResp->json('students'));
    }

    public function test_nursery_and_lower_primary_classes_also_filter_by_assigned_subject_combination()
    {
        $teacherId = (int) (\App\Models\HrmsEmployee::query()->skip(1)->value('id') ?: 2);
        $nursery = $this->resolveClassRow('Nursery');
        $class05 = $this->resolveClassRow('05');
        $examNursery = $this->createTestExam((int) $nursery->id);
        $exam05 = $this->createTestExam((int) $class05->id);

        $subArt = $this->createTestSubject('__TEST_ART_' . uniqid(), 'Core');
        $subMusic = $this->createTestSubject('__TEST_MUSIC_' . uniqid(), 'Core');

        $combArtOnly = $this->createTestCombination('__TEST_NUR_ART_' . uniqid(), [$subArt->id], (string) $nursery->id);
        $combMusicOnly = $this->createTestCombination('__TEST_NUR_MUS_' . uniqid(), [$subMusic->id], (string) $nursery->id);

        $nurA = $this->createTestStudent('Nursery Art Student', $nursery, 'Aryabhatta', $combArtOnly->id);
        $nurB = $this->createTestStudent('Nursery Music Student', $nursery, 'Aryabhatta', $combMusicOnly->id);
        $nurNoComb = $this->createTestStudent('Nursery No Comb Student', $nursery, 'Aryabhatta', null);

        $this->assignStudentCombination($nurA, $combArtOnly->id, 'Nursery', 'Aryabhatta');
        $this->assignStudentCombination($nurB, $combMusicOnly->id, 'Nursery', 'Aryabhatta');

        $c5A = $this->createTestStudent('Class 5 Music Student', $class05, 'Aryabhatta', $combMusicOnly->id);
        $c5B = $this->createTestStudent('Class 5 Art Student', $class05, 'Aryabhatta', $combArtOnly->id);
        $c5NoComb = $this->createTestStudent('Class 5 No Comb', $class05, 'Aryabhatta', null);

        // Store unpadded '5' in subject_assign_student to verify '05' <-> '5' normalization
        $this->assignStudentCombination($c5A, $combMusicOnly->id, '5', 'Aryabhatta');
        $this->assignStudentCombination($c5B, $combArtOnly->id, '05', 'Aryabhatta');

        $this->grantTeacherSubject($teacherId, (int) $nursery->id, 'Aryabhatta', $subArt->id);
        $this->grantTeacherSubject($teacherId, (int) $class05->id, 'Aryabhatta', $subMusic->id);

        $nurResp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $nursery->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $subArt->id,
            'exam_name' => $examNursery,
        ]);
        $nurResp->assertStatus(200);
        $this->assertSame([$nurA], collect($nurResp->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->all());

        $c5Resp = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class05->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $subMusic->id,
            'exam_name' => $exam05,
        ]);
        $c5Resp->assertStatus(200);
        $this->assertSame([$c5A], collect($c5Resp->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_classes_11_and_12_preserve_existing_marks_entry_logic_unchanged()
    {
        $teacherId = (int) (\App\Models\HrmsEmployee::query()->skip(2)->value('id') ?: 3);
        $class11 = $this->resolveClassRow('11');
        $class12 = $this->resolveClassRow('12');
        $exam11 = $this->createTestExam((int) $class11->id);
        $exam12 = $this->createTestExam((int) $class12->id);

        $subjectUnassigned = $this->createTestSubject('__TEST_11_UNASSIGNED_' . uniqid(), 'Core');
        $s11 = $this->createTestStudent('Class 11 Student', $class11, 'Aryabhatta', null);
        $s12 = $this->createTestStudent('Class 12 Student', $class12, 'Aryabhatta', null);

        $this->grantTeacherSubject($teacherId, (int) $class11->id, 'Aryabhatta', $subjectUnassigned->id);
        $this->grantTeacherSubject($teacherId, (int) $class12->id, 'Aryabhatta', $subjectUnassigned->id);

        // Existing Class 11 & 12 behavior: when no combination assignments match, it does NOT exclude students
        $resp11 = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class11->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $subjectUnassigned->id,
            'exam_name' => $exam11,
        ]);
        $resp11->assertStatus(200);
        $this->assertContains($s11, collect($resp11->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->all());

        $resp12 = $this->actingAsStaff($teacherId)->postJson('/staff/class-studentdata', [
            'class' => $class12->id,
            'section_name' => 'Aryabhatta',
            'subject_id' => $subjectUnassigned->id,
            'exam_name' => $exam12,
        ]);
        $resp12->assertStatus(200);
        $this->assertContains($s12, collect($resp12->json('students'))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_saving_and_viewing_marks_preserves_existing_marks_and_filters_eligible_students()
    {
        $teacherId = (int) (\App\Models\HrmsEmployee::query()->value('id') ?: 1);
        $class08 = $this->resolveClassRow('08');
        $examId = $this->createTestExam((int) $class08->id);

        $food = $this->createTestSubject('__TEST_08_FOOD_' . uniqid(), 'Skilled');
        $other = $this->createTestSubject('__TEST_08_OTHER_' . uniqid(), 'Core');

        $combFood = $this->createTestCombination('__TEST_08_CF_' . uniqid(), [$food->id], (string) $class08->id);
        $combOther = $this->createTestCombination('__TEST_08_CO_' . uniqid(), [$other->id], (string) $class08->id);

        $eligibleStudent = $this->createTestStudent('Eligible 08 Student', $class08, 'Aryabhatta', $combFood->id);
        $ineligibleStudent = $this->createTestStudent('Ineligible 08 Student', $class08, 'Aryabhatta', $combOther->id);

        $this->assignStudentCombination($eligibleStudent, $combFood->id, '08', 'Aryabhatta');
        $this->assignStudentCombination($ineligibleStudent, $combOther->id, '08', 'Aryabhatta');
        $this->grantTeacherSubject($teacherId, (int) $class08->id, 'Aryabhatta', $food->id);

        $saveResp = $this->actingAsStaff($teacherId)->postJson('/staff/save-marks', [
            'teacher_name' => $teacherId,
            'class_name' => $class08->id,
            'section_name' => 'Aryabhatta',
            'exam_name' => $examId,
            'subject_name' => $food->id,
            'students' => [
                [
                    'student_id' => $eligibleStudent,
                    'scholar_no' => 'TM-08-1',
                    'roll_no' => '1',
                    'is_absent' => 0,
                    'is_absent_pr' => 0,
                    'mark_theory' => 45,
                    'mark_practical' => 15,
                    'total_marks' => 60,
                    'grade' => 'B1',
                ],
            ],
        ]);
        $saveResp->assertStatus(200);

        $marksEntry = Marks::where('teacher_id', $teacherId)
            ->where('class_id', $class08->id)
            ->where('exam_id', $examId)
            ->where('subject_id', $food->id)
            ->first();
        $this->assertNotNull($marksEntry);
        $this->createdMarksIds[] = (int) $marksEntry->id;

        $viewResp = $this->actingAsStaff($teacherId)->get('/staff/view-marks/' . $marksEntry->id);
        $viewResp->assertStatus(200);
        $viewResp->assertSee('Eligible 08 Student');
        $viewResp->assertDontSee('Ineligible 08 Student');

        $savedRow = DB::connection('dynamic')->table('marks')
            ->where('marks_id', $marksEntry->id)
            ->where('student_id', $eligibleStudent)
            ->first();
        $this->assertNotNull($savedRow);
        $this->assertEquals(60, (float) $savedRow->subject_marks);
    }
}
