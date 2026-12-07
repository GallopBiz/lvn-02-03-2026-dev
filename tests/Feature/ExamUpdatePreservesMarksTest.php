<?php

namespace Tests\Feature;

use App\Models\Academic\Exam;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExamUpdatePreservesMarksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('database.connections.dynamic.database', '2025_2026');
        DB::purge('dynamic');
    }

    public function test_updating_exam_preserves_exam_ids_and_marks_relation_and_blocks_removing_marked_classes()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $classRow = DB::connection('dynamic')->table('classes')->where('class_name', '07')->first();
        $classNameRow = DB::connection('dynamic')->table('class_name')->where('class_name', '07')->first();
        $examType = DB::connection('dynamic')->table('examtypes')->where('is_delete', 0)->value('examtype');
        $subject = DB::connection('dynamic')->table('subjectmaster')->where('is_delete', 0)->first();
        $teacherId = DB::connection('dynamic')->table('hrms_employees')->value('id');

        if (!$classRow || !$classNameRow || !$examType || !$subject || !$teacherId) {
            $this->markTestSkipped('Required class, exam type, subject, or teacher fixture missing in 2025_2026.');
        }

        $extraClass = DB::connection('dynamic')
            ->table('classes')
            ->where('id', '!=', $classRow->id)
            ->where('class_name', '!=', '07')
            ->first();

        $examGroupId = (string) Str::uuid();
        $examId = null;
        $marksId = null;
        $studentMarkId = null;
        $origMysqlDb = Config::get('database.connections.mysql.database');

        try {
            $examId = DB::connection('dynamic')->table('academic_exam')->insertGetId([
                'exam_group_id' => $examGroupId,
                'class_id' => $classRow->id,
                'exam_name' => 'Initial Term Exam For Test',
                'exam_title' => 'Initial Title',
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

            $marksId = DB::connection('dynamic')->table('previosly_saved_marks_entry')->insertGetId([
                'teacher_id' => $teacherId,
                'class_id' => $classNameRow->id,
                'section_name' => $classRow->section_name ?? 'Aryabhatta',
                'exam_id' => (string) $examId,
                'subject_id' => $subject->id,
                'is_delete' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $studentMarkId = DB::connection('dynamic')->table('academic_students_marks')->insertGetId([
                'marks_id' => (string) $marksId,
                'student_id' => '999999',
                'roll_no' => '999',
                'scholar_no' => 'TEST-999',
                'mark_theory' => '75',
                'mark_practical' => '18',
                'total_marks' => '93',
                'is_delete' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Update exam keeping $classRow->id (and optionally adding $extraClass->id)
            $targetClassIds = [$classRow->id];
            if ($extraClass) {
                $targetClassIds[] = $extraClass->id;
            }

            $updateResponse = $this->withSession(['selectedYear' => '2025_2026'])
                ->put(route('academic.exams.update', $examId), [
                    'exam_name' => 'Renamed Term Exam For Test',
                    'exam_title' => 'Renamed Title',
                    'exam_type' => $examType,
                    'max_marks_theory' => 80,
                    'max_marks_practical' => 20,
                    'fail_percent' => 33,
                    'class_ids' => $targetClassIds,
                ]);

            $updateResponse->assertRedirect(route('academic.exams.create'));

            // Exact original ID must still exist with updated name, preserving marks relation
            $updatedExam = DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first();
            $this->assertNotNull($updatedExam);
            $this->assertEquals('Renamed Term Exam For Test', $updatedExam->exam_name);

            // Create page must show Marks Entered indicator and disabled Delete button for this exam
            $createPage = $this->withSession(['selectedYear' => '2025_2026'])
                ->get(route('academic.exams.create'));
            $createPage->assertStatus(200)
                ->assertSee('Marks Entered')
                ->assertSee('Cannot delete: marks have already been entered for students in this exam');

            // Edit page must show the marked class indicator and protect it
            $editPage = $this->withSession(['selectedYear' => '2025_2026'])
                ->get(route('academic.exams.edit', $examId));
            $editPage->assertStatus(200)
                ->assertSee('Marks entered');

            // Marks page must show the renamed exam name for $marksId (not '-')
            $marksPage = $this->withSession(['selectedYear' => '2025_2026'])
                ->get(route('marks'));
            $marksPage->assertStatus(200)
                ->assertSee('Renamed Term Exam For Test');

            // Removing the marked class during update must be blocked
            if ($extraClass) {
                $blockedRemove = $this->withSession(['selectedYear' => '2025_2026'])
                    ->put(route('academic.exams.update', $examId), [
                        'exam_name' => 'Should Not Drop Marked Class',
                        'exam_title' => 'Blocked',
                        'exam_type' => $examType,
                        'max_marks_theory' => 80,
                        'max_marks_practical' => 20,
                        'fail_percent' => 33,
                        'class_ids' => [$extraClass->id],
                    ]);
                $blockedRemove->assertSessionHas('error');
                $this->assertNotNull(DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first());
            }

            // Direct Eloquent delete must be blocked when student marks exist
            $modelDeleteResult = Exam::find($examId)->delete();
            $this->assertFalse($modelDeleteResult);
            $this->assertNotNull(DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first());

            // Deleting the exam group while marks exist in dynamic DB must be blocked even if mysql differs
            Config::set('database.connections.mysql.database', '2026_2027');
            DB::purge('mysql');
            $deleteRes = $this->withSession(['selectedYear' => '2025_2026'])
                ->delete(route('academic.exams.destroy', $examId));
            $deleteRes->assertSessionHas('error');
            $this->assertNotNull(DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first());
        } finally {
            Config::set('database.connections.mysql.database', $origMysqlDb);
            DB::purge('mysql');
            Config::set('database.connections.dynamic.database', '2025_2026');
            DB::purge('dynamic');

            if ($studentMarkId) {
                DB::connection('dynamic')->table('academic_students_marks')->where('id', $studentMarkId)->delete();
            }
            if ($marksId) {
                DB::connection('dynamic')->table('previosly_saved_marks_entry')->where('id', $marksId)->delete();
            }
            DB::connection('dynamic')->table('academic_exam')->where('exam_group_id', $examGroupId)->delete();
        }
    }

    public function test_exam_without_active_marks_can_be_deleted()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $classRow = DB::connection('dynamic')->table('classes')->where('class_name', '07')->first();
        $classNameRow = DB::connection('dynamic')->table('class_name')->where('class_name', '07')->first();
        $examType = DB::connection('dynamic')->table('examtypes')->where('is_delete', 0)->value('examtype');
        $subject = DB::connection('dynamic')->table('subjectmaster')->where('is_delete', 0)->first();
        $teacherId = DB::connection('dynamic')->table('hrms_employees')->value('id');

        if (!$classRow || !$classNameRow || !$examType || !$subject || !$teacherId) {
            $this->markTestSkipped('Required class, exam type, subject, or teacher fixture missing in 2025_2026.');
        }

        $examGroupId = (string) Str::uuid();
        $examId = null;
        $deletedMarksEntryId = null;

        try {
            $examId = DB::connection('dynamic')->table('academic_exam')->insertGetId([
                'exam_group_id' => $examGroupId,
                'class_id' => $classRow->id,
                'exam_name' => 'Deletable Unused Exam For Test',
                'exam_title' => 'Unused',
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

            // Soft-deleted marks entry should NOT block deleting an unused exam
            $deletedMarksEntryId = DB::connection('dynamic')->table('previosly_saved_marks_entry')->insertGetId([
                'teacher_id' => $teacherId,
                'class_id' => $classNameRow->id,
                'section_name' => $classRow->section_name ?? 'Aryabhatta',
                'exam_id' => (string) $examId,
                'subject_id' => $subject->id,
                'is_delete' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $deleteRes = $this->withSession(['selectedYear' => '2025_2026'])
                ->delete(route('academic.exams.destroy', $examId));
            $deleteRes->assertSessionHas('success');
            $this->assertNull(DB::connection('dynamic')->table('academic_exam')->where('id', $examId)->first());
        } finally {
            Config::set('database.connections.dynamic.database', '2025_2026');
            DB::purge('dynamic');
            if ($deletedMarksEntryId) {
                DB::connection('dynamic')->table('previosly_saved_marks_entry')->where('id', $deletedMarksEntryId)->delete();
            }
            DB::connection('dynamic')->table('academic_exam')->where('exam_group_id', $examGroupId)->delete();
        }
    }

    public function test_orphaned_marks_entry_displays_missing_badge_and_allows_exam_relink_on_edit()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $classNameRow = DB::connection('dynamic')->table('class_name')->where('class_name', '07')->first();
        $subject = DB::connection('dynamic')->table('subjectmaster')->where('is_delete', 0)->first();
        $teacherId = DB::connection('dynamic')->table('hrms_employees')->value('id');

        if (!$classNameRow || !$subject || !$teacherId) {
            $this->markTestSkipped('Required class/subject/teacher fixture missing in 2025_2026.');
        }

        $orphanedMarksId = null;
        try {
            $orphanedMarksId = DB::connection('dynamic')->table('previosly_saved_marks_entry')->insertGetId([
                'teacher_id' => $teacherId,
                'class_id' => $classNameRow->id,
                'section_name' => 'Aryabhatta',
                'exam_id' => '999999',
                'subject_id' => $subject->id,
                'is_delete' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $indexRes = $this->withSession(['selectedYear' => '2025_2026'])->get(route('marks'));
            $indexRes->assertStatus(200)
                ->assertSee('Missing Exam (#999999)');

            $editRes = $this->withSession(['selectedYear' => '2025_2026'])->get(url('view-marks/' . $orphanedMarksId));
            $editRes->assertStatus(200)
                ->assertSee('Missing Exam (#999999): Please select valid exam');
        } finally {
            Config::set('database.connections.dynamic.database', '2025_2026');
            DB::purge('dynamic');
            if ($orphanedMarksId) {
                DB::connection('dynamic')->table('previosly_saved_marks_entry')->where('id', $orphanedMarksId)->delete();
            }
        }
    }
}
