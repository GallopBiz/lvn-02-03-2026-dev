<?php

namespace Tests\Feature;

use App\Academic\Services\SubjectMaxMarksResolver;
use App\Http\Controllers\Academic\SeniorConsolidatedMarksheetController;
use App\Http\Controllers\Academic\SeniorMarksheetController;
use App\Http\Middleware\CheckMenuPermission;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubjectLevelMaxMarksTest extends TestCase
{
    protected array $createdExamIds = [];
    protected array $createdMarksIds = [];
    protected array $createdExamSubjectMarkIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
        Config::set('database.connections.dynamic.database', '2025_2026');
        DB::purge('dynamic');
    }

    protected function tearDown(): void
    {
        $studentMarksTable = Schema::connection('dynamic')->hasTable('academic_students_marks')
            ? 'academic_students_marks'
            : 'marks';

        if (!empty($this->createdMarksIds)) {
            DB::connection('dynamic')->table($studentMarksTable)
                ->whereIn('marks_id', $this->createdMarksIds)
                ->delete();
            DB::connection('dynamic')->table('previosly_saved_marks_entry')
                ->whereIn('id', $this->createdMarksIds)
                ->delete();
        }

        if (!empty($this->createdExamSubjectMarkIds)) {
            DB::connection('dynamic')->table('academic_exam_subject_marks')
                ->whereIn('id', $this->createdExamSubjectMarkIds)
                ->delete();
        }

        if (!empty($this->createdExamIds)) {
            DB::connection('dynamic')->table('academic_exam_subject_marks')
                ->whereIn('exam_id', $this->createdExamIds)
                ->delete();
            DB::connection('dynamic')->table('academic_exam')
                ->whereIn('id', $this->createdExamIds)
                ->delete();
        }

        parent::tearDown();
    }

    public function test_subject_level_theory_and_practical_max_marks_persist_validate_and_resolve_per_subject(): void
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $classRow = DB::connection('dynamic')->table('classes')->where('class_name', '07')->first()
            ?? DB::connection('dynamic')->table('classes')->first();
        $classNameRow = $classRow
            ? DB::connection('dynamic')->table('class_name')->where('class_name', $classRow->class_name)->first()
            : null;
        $examType = DB::connection('dynamic')->table('examtypes')->where('is_delete', 0)->value('examtype') ?: 'Term 1';
        $subjects = DB::connection('dynamic')->table('subjectmaster')->where('is_delete', 0)->limit(3)->get();
        $teacherId = DB::connection('dynamic')->table('hrms_employees')->value('id');
        $student = DB::connection('dynamic')->table('student_registration')
            ->where(function ($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->first();

        if (!$classRow || !$classNameRow || $subjects->count() < 3 || !$teacherId || !$student) {
            $this->markTestSkipped('Required class, subjects, teacher, or student fixtures missing in 2025_2026.');
        }

        $subjectA = $subjects[0];
        $subjectB = $subjects[1];
        $subjectFallback = $subjects[2];

        // Exam-level default is 80 Theory + 20 Practical
        $examId = DB::connection('dynamic')->table('academic_exam')->insertGetId([
            'exam_group_id' => (string) Str::uuid(),
            'class_id' => $classRow->id,
            'exam_name' => 'Subject Config Test Exam ' . Str::random(5),
            'exam_title' => 'Subject Config Test',
            'exam_type' => $examType,
            'max_marks_theory' => 80,
            'max_marks_practical' => 20,
            'fail_percent' => 33,
            'is_ser' => 0,
            'is_locked' => 0,
            'session_year' => '2025_2026',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdExamIds[] = $examId;

        // 1. Save Subject A with 80 Theory + 20 Practical
        $respA = $this->postJson('/save-marks', [
            'teacher_name' => $teacherId,
            'class_name' => $classNameRow->id,
            'section_name' => $classRow->section_name ?? 'A',
            'exam_name' => $examId,
            'subject_name' => $subjectA->id,
            'max_marks_theory' => 80,
            'max_marks_practical' => 20,
            'max_marks' => 100,
            'students' => [[
                'student_id' => $student->id,
                'roll_no' => '1',
                'scholar_no' => $student->scholar_no ?? '101',
                'mark_theory' => 72,
                'mark_practical' => 18,
                'total_marks' => 90,
                'is_absent' => 0,
                'is_absent_pr' => 0,
            ]],
        ]);
        $respA->assertStatus(200)->assertJsonPath('status', 'success');
        $marksIdA = $respA->json('marks_id');
        $this->createdMarksIds[] = $marksIdA;

        // 2. Reject Subject B when student mark exceeds Subject B's custom 70/30 limit (even though exam default is 80)
        $respInvalidB = $this->postJson('/save-marks', [
            'teacher_name' => $teacherId,
            'class_name' => $classNameRow->id,
            'section_name' => $classRow->section_name ?? 'A',
            'exam_name' => $examId,
            'subject_name' => $subjectB->id,
            'max_marks_theory' => 70,
            'max_marks_practical' => 30,
            'max_marks' => 100,
            'students' => [[
                'student_id' => $student->id,
                'roll_no' => '1',
                'scholar_no' => $student->scholar_no ?? '101',
                'mark_theory' => 75,
                'mark_practical' => 20,
                'total_marks' => 95,
                'is_absent' => 0,
                'is_absent_pr' => 0,
            ]],
        ]);
        $respInvalidB->assertStatus(422);

        // 3. Save Subject B with 70 Theory + 30 Practical validly
        $respB = $this->postJson('/save-marks', [
            'teacher_name' => $teacherId,
            'class_name' => $classNameRow->id,
            'section_name' => $classRow->section_name ?? 'A',
            'exam_name' => $examId,
            'subject_name' => $subjectB->id,
            'max_marks_theory' => 70,
            'max_marks_practical' => 30,
            'max_marks' => 100,
            'students' => [[
                'student_id' => $student->id,
                'roll_no' => '1',
                'scholar_no' => $student->scholar_no ?? '101',
                'mark_theory' => 65,
                'mark_practical' => 28,
                'total_marks' => 93,
                'is_absent' => 0,
                'is_absent_pr' => 0,
            ]],
        ]);
        $respB->assertStatus(200)->assertJsonPath('status', 'success');
        $marksIdB = $respB->json('marks_id');
        $this->createdMarksIds[] = $marksIdB;

        // Track synced academic_exam_subject_marks rows
        $esmIds = DB::connection('dynamic')->table('academic_exam_subject_marks')
            ->where('exam_id', $examId)
            ->pluck('id')
            ->all();
        $this->createdExamSubjectMarkIds = array_merge($this->createdExamSubjectMarkIds, $esmIds);

        // Assert persisted values on entry and exam-subject mapping without modifying academic_exam
        $examAfter = DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first();
        $this->assertEquals(80, (int) $examAfter->max_marks_theory);
        $this->assertEquals(20, (int) $examAfter->max_marks_practical);

        $entryB = DB::connection('dynamic')->table('previosly_saved_marks_entry')->where('id', $marksIdB)->first();
        $this->assertEquals(70.0, (float) $entryB->max_marks_theory);
        $this->assertEquals(30.0, (float) $entryB->max_marks_practical);
        $this->assertEquals(100.0, (float) $entryB->max_marks);

        // Assert resolver resolves each subject distinctly and falls back to exam defaults for unconfigured subjects
        $resolvedA = SubjectMaxMarksResolver::resolve($examId, (int) $classNameRow->id, (int) $subjectA->id);
        $resolvedB = SubjectMaxMarksResolver::resolve($examId, (int) $classNameRow->id, (int) $subjectB->id);
        $resolvedFallback = SubjectMaxMarksResolver::resolve($examId, (int) $classNameRow->id, (int) $subjectFallback->id);

        $this->assertTrue($resolvedA['has_subject_override']);
        $this->assertEquals(80.0, $resolvedA['theory']);
        $this->assertEquals(20.0, $resolvedA['practical']);

        $this->assertTrue($resolvedB['has_subject_override']);
        $this->assertEquals(70.0, $resolvedB['theory']);
        $this->assertEquals(30.0, $resolvedB['practical']);

        $this->assertFalse($resolvedFallback['has_subject_override']);
        $this->assertEquals(80.0, $resolvedFallback['theory']);
        $this->assertEquals(20.0, $resolvedFallback['practical']);

        // Assert /view-marks/{id} exposes subject-level config and /marks exposes subjectMaxMarksMap
        $viewResponse = $this->get('/view-marks/' . $marksIdB);
        $viewResponse->assertStatus(200);
        $viewResponse->assertViewHas('resolvedSubjectConfig', function ($cfg) {
            return (float) ($cfg['theory'] ?? 0) === 70.0 && (float) ($cfg['practical'] ?? 0) === 30.0;
        });

        $indexResponse = $this->get('/marks');
        $indexResponse->assertStatus(200);
        $indexResponse->assertViewHas('subjectMaxMarksMap', function ($map) use ($examId, $classNameRow, $subjectB) {
            $key = $examId . '_' . $classNameRow->id . '_' . $subjectB->id;
            return isset($map[$key])
                && (float) $map[$key]['max_marks_theory'] === 70.0
                && (float) $map[$key]['max_marks_practical'] === 30.0;
        });

        // 4. Update Subject B via /store-marks to 60 Theory + 40 Practical
        $respUpdateB = $this->postJson('/store-marks', [
            'marks_id' => $marksIdB,
            'teacher_name' => $teacherId,
            'class_name' => $classNameRow->id,
            'section_name' => $classRow->section_name ?? 'A',
            'exam_name' => $examId,
            'subject_name' => $subjectB->id,
            'max_marks_theory' => 60,
            'max_marks_practical' => 40,
            'max_marks' => 100,
            'students' => [[
                'student_id' => $student->id,
                'roll_no' => '1',
                'scholar_no' => $student->scholar_no ?? '101',
                'mark_theory' => 55,
                'mark_practical' => 35,
                'total_marks' => 90,
                'is_absent' => 0,
                'is_absent_pr' => 0,
            ]],
        ]);
        $respUpdateB->assertStatus(200)->assertJsonPath('status', 'success');

        $resolvedUpdatedB = SubjectMaxMarksResolver::resolve($examId, (int) $classNameRow->id, (int) $subjectB->id);
        $this->assertEquals(60.0, $resolvedUpdatedB['theory']);
        $this->assertEquals(40.0, $resolvedUpdatedB['practical']);

        // 5. Senior marksheet helpers prioritize subject-level override even when exam default sums to 100
        $seniorCtrl = app(SeniorMarksheetController::class);
        $seniorConsCtrl = app(SeniorConsolidatedMarksheetController::class);

        $seniorCfg = $seniorCtrl->getSeniorSubjectMaxMarks(
            $subjectB->subject_name,
            80,
            20,
            $examId,
            (int) $classRow->id,
            (int) $subjectB->id,
            $classRow->class_name
        );
        $this->assertEquals(['theory' => 60, 'practical' => 40], $seniorCfg);

        $seniorConsCfg = $seniorConsCtrl->getSeniorSubjectMaxMarks(
            $subjectB->subject_name,
            80,
            20,
            $examId,
            (int) $classRow->id,
            (int) $subjectB->id,
            $classRow->class_name
        );
        $this->assertEquals(['theory' => 60, 'practical' => 40], $seniorConsCfg);

        // 6. Subject with 80 Theory + 0 Practical computes total max_marks = 80 (not forced to 100)
        $resp80Only = $this->postJson('/save-marks', [
            'teacher_name' => $teacherId,
            'class_name' => $classNameRow->id,
            'section_name' => $classRow->section_name ?? 'A',
            'exam_name' => $examId,
            'subject_name' => $subjectFallback->id,
            'max_marks_theory' => 80,
            'max_marks_practical' => 0,
            'max_marks' => 80,
            'students' => [[
                'student_id' => $student->id,
                'roll_no' => '1',
                'scholar_no' => $student->scholar_no ?? '101',
                'mark_theory' => 72,
                'mark_practical' => 0,
                'total_marks' => 72,
                'is_absent' => 0,
                'is_absent_pr' => 0,
            ]],
        ]);
        $resp80Only->assertStatus(200)->assertJsonPath('status', 'success');
        $marksId80 = $resp80Only->json('marks_id');
        $this->createdMarksIds[] = $marksId80;

        $resolved80 = SubjectMaxMarksResolver::resolve($examId, (int) $classNameRow->id, (int) $subjectFallback->id);
        $this->assertEquals(80.0, $resolved80['theory']);
        $this->assertEquals(0.0, $resolved80['practical']);
        $this->assertEquals(80.0, $resolved80['max_marks']);

        $view80 = $this->get('/view-marks/' . $marksId80);
        $view80->assertStatus(200);
        $view80->assertViewHas('resolvedSubjectConfig', function ($cfg) {
            return (float) ($cfg['max_marks'] ?? 0) === 80.0;
        });

        $bladeContent = file_get_contents(resource_path('views/backend/AcademicsModules/marks.blade.php'));
        $this->assertStringNotContainsString('theory === 80 && practical === 0', $bladeContent);
    }
}
