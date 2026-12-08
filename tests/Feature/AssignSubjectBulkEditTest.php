<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\Student_registration;
use App\Models\Subject;
use App\Models\SubjectAssignStudent;
use App\Models\SubjectCombination;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssignSubjectBulkEditTest extends TestCase
{
    protected array $createdAssignmentIds = [];
    protected array $createdCombinationIds = [];
    protected array $createdSubjectIds = [];
    protected array $createdStudentIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
    }

    protected function tearDown(): void
    {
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

    private function actingAsAdmin()
    {
        $user = new class extends User {
            public $id = 999999;
            public $name = 'Test Admin';
            public $role = 'Admin';
            public $employee_id = 999999;

            public function hasRole($roles, string $guard = null): bool
            {
                return true;
            }

            public function hasAnyRole(...$roles): bool
            {
                return true;
            }
        };

        return $this->actingAs($user);
    }

    private function createTestSubject(string $name, string $type = 'Core'): Subject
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

    private function createTestCombination(string $name, array $subjectIds, ?string $classId = '11', ?string $streams = 'Science'): SubjectCombination
    {
        $comb = SubjectCombination::create([
            'combination_name' => $name,
            'class_id' => $classId,
            'streams' => $streams,
            'is_delete' => 0,
        ]);
        DB::connection('dynamic')->table('subject_combinations')
            ->where('id', $comb->id)
            ->update(['is_delete' => 0]);

        $attach = [];
        foreach (array_values($subjectIds) as $index => $subjectId) {
            $attach[$subjectId] = ['subject_order' => $index + 1];
        }
        $comb->subjects()->attach($attach);

        $this->createdCombinationIds[] = (int) $comb->id;

        return $comb;
    }

    private function createTestStudent(string $name, string $scholarNo, int $combinationId, string $className = '11', string $sectionName = 'Aryabhatta'): Student_registration
    {
        $id = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => $name,
            'scholar_no' => $scholarNo,
            'class_name' => $className,
            'section_name' => $sectionName,
            'type' => 's',
            'status' => 'r',
            'json_str' => json_encode([
                'student_name' => $name,
                'combination_id' => (string) $combinationId,
                'stream_id' => 'Science',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdStudentIds[] = (int) $id;

        return Student_registration::findOrFail($id);
    }

    private function createTestAssignment(int $studentId, int $combinationId, string $className = '11', string $sectionName = 'Aryabhatta'): SubjectAssignStudent
    {
        $assignment = SubjectAssignStudent::create([
            'class_name' => $className,
            'section_name' => $sectionName,
            'assign_this_combtoall' => (string) $combinationId,
            'students_details' => (string) $studentId,
            'is_delete' => 0,
        ]);

        $this->createdAssignmentIds[] = (int) $assignment->id;

        return $assignment;
    }

    public function test_assign_subject_page_and_individual_view_render_successfully()
    {
        $sub1 = $this->createTestSubject('__TEST_ENG_' . uniqid());
        $sub2 = $this->createTestSubject('__TEST_MAT_' . uniqid());
        $comb = $this->createTestCombination('__TEST_COMB_VIEW_' . uniqid(), [$sub1->id, $sub2->id]);
        $student = $this->createTestStudent('Test View Student', 'T-VIEW-' . rand(1000, 9999), $comb->id);
        $assignment = $this->createTestAssignment($student->id, $comb->id);

        $response = $this->actingAsAdmin()->get(route('AssignSubject'));
        $response->assertStatus(200);
        $response->assertSee('bulk_edit_saved_assignments', false);
        $response->assertSee('bulkEditSavedAssignmentsModal', false);

        $viewResponse = $this->actingAsAdmin()->get(url('view-AssignSubject/' . $assignment->id));
        $viewResponse->assertStatus(200);
    }

    public function test_bulk_edit_switch_combination_updates_only_selected_students()
    {
        $sub1 = $this->createTestSubject('__TEST_PHY_' . uniqid());
        $sub2 = $this->createTestSubject('__TEST_CHE_' . uniqid());
        $sub3 = $this->createTestSubject('__TEST_BIO_' . uniqid());

        $combA = $this->createTestCombination('__TEST_PCM_' . uniqid(), [$sub1->id, $sub2->id]);
        $combB = $this->createTestCombination('__TEST_PCB_' . uniqid(), [$sub1->id, $sub3->id]);

        $s1 = $this->createTestStudent('Student One', 'T-SW-1-' . rand(1000, 9999), $combA->id);
        $s2 = $this->createTestStudent('Student Two', 'T-SW-2-' . rand(1000, 9999), $combA->id);
        $s3 = $this->createTestStudent('Unselected Student', 'T-SW-3-' . rand(1000, 9999), $combA->id);

        $a1 = $this->createTestAssignment($s1->id, $combA->id);
        $a2 = $this->createTestAssignment($s2->id, $combA->id);
        $a3 = $this->createTestAssignment($s3->id, $combA->id);

        $previewResponse = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEditPreview'), [
            'ids' => [$a1->id, $a2->id],
            'mode' => 'switch_combination',
            'combination_id' => $combB->id,
        ]);

        $previewResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'has_errors' => false,
                'updatable_count' => 2,
                'unchanged_count' => 0,
                'new_combinations_count' => 0,
            ]);

        $applyResponse = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEdit'), [
            'ids' => [$a1->id, $a2->id],
            'mode' => 'switch_combination',
            'combination_id' => $combB->id,
        ]);

        $applyResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'updated_count' => 2,
                'created_combinations_count' => 0,
            ]);

        $this->assertEquals((string) $combB->id, (string) SubjectAssignStudent::find($a1->id)->assign_this_combtoall);
        $this->assertEquals((string) $combB->id, (string) SubjectAssignStudent::find($a2->id)->assign_this_combtoall);
        $this->assertEquals((string) $combA->id, (string) SubjectAssignStudent::find($a3->id)->assign_this_combtoall);

        $s1Json = json_decode(Student_registration::find($s1->id)->json_str, true);
        $s3Json = json_decode(Student_registration::find($s3->id)->json_str, true);
        $this->assertEquals((string) $combB->id, (string) $s1Json['combination_id']);
        $this->assertEquals((string) $combA->id, (string) $s3Json['combination_id']);
    }

    public function test_bulk_edit_modify_subjects_reuses_existing_combination_without_creating_duplicate()
    {
        $eng = $this->createTestSubject('__TEST_ENG_R_' . uniqid());
        $phy = $this->createTestSubject('__TEST_PHY_R_' . uniqid());
        $cs = $this->createTestSubject('__TEST_CS_R_' . uniqid());
        $pe = $this->createTestSubject('__TEST_PE_R_' . uniqid());

        $combOrig = $this->createTestCombination('__TEST_ORIG_R_' . uniqid(), [$eng->id, $phy->id, $cs->id]);
        $combExistingTarget = $this->createTestCombination('__TEST_EXIST_R_' . uniqid(), [$eng->id, $phy->id, $pe->id]);

        $s1 = $this->createTestStudent('Reuse Student 1', 'T-REU-1-' . rand(1000, 9999), $combOrig->id);
        $s2 = $this->createTestStudent('Unselected Reuse', 'T-REU-2-' . rand(1000, 9999), $combOrig->id);

        $a1 = $this->createTestAssignment($s1->id, $combOrig->id);
        $a2 = $this->createTestAssignment($s2->id, $combOrig->id);

        $combCountBefore = DB::connection('dynamic')->table('subject_combinations')->count();

        $response = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEdit'), [
            'ids' => [$a1->id],
            'mode' => 'modify_subjects',
            'replace_from_subject_id' => $cs->id,
            'replace_to_subject_id' => $pe->id,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'updated_count' => 1,
                'created_combinations_count' => 0,
            ]);

        $this->assertEquals($combCountBefore, DB::connection('dynamic')->table('subject_combinations')->count());
        $this->assertEquals((string) $combExistingTarget->id, (string) SubjectAssignStudent::find($a1->id)->assign_this_combtoall);
        $this->assertEquals((string) $combOrig->id, (string) SubjectAssignStudent::find($a2->id)->assign_this_combtoall);
    }

    public function test_bulk_edit_modify_subjects_creates_single_new_combination_and_leaves_unselected_combination_intact()
    {
        $eng = $this->createTestSubject('__TEST_ENG_N_' . uniqid());
        $phy = $this->createTestSubject('__TEST_PHY_N_' . uniqid());
        $che = $this->createTestSubject('__TEST_CHE_N_' . uniqid());
        $eco = $this->createTestSubject('__TEST_ECO_N_' . uniqid());
        $ai = $this->createTestSubject('__TEST_AI_N_' . uniqid());

        $sharedComb = $this->createTestCombination('__TEST_SHARED_N_' . uniqid(), [$eng->id, $phy->id, $che->id]);

        $s1 = $this->createTestStudent('Bulk New 1', 'T-NEW-1-' . rand(1000, 9999), $sharedComb->id);
        $s2 = $this->createTestStudent('Bulk New 2', 'T-NEW-2-' . rand(1000, 9999), $sharedComb->id);
        $sUnselected = $this->createTestStudent('Unselected Intact', 'T-NEW-3-' . rand(1000, 9999), $sharedComb->id);

        $a1 = $this->createTestAssignment($s1->id, $sharedComb->id);
        $a2 = $this->createTestAssignment($s2->id, $sharedComb->id);
        $aUnselected = $this->createTestAssignment($sUnselected->id, $sharedComb->id);

        // Remove $che, Replace $phy -> $eco, Add $ai => [$eng, $eco, $ai]
        $customName = '__TEST_BULK_CREATED_' . uniqid();
        $preview = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEditPreview'), [
            'ids' => [$a1->id, $a2->id],
            'mode' => 'modify_subjects',
            'add_subject_ids' => [$ai->id],
            'remove_subject_ids' => [$che->id],
            'replace_from_subject_id' => $phy->id,
            'replace_to_subject_id' => $eco->id,
            'custom_combination_name' => $customName,
        ]);

        $preview->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'has_errors' => false,
                'updatable_count' => 2,
                'new_combinations_count' => 1,
            ]);

        $apply = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEdit'), [
            'ids' => [$a1->id, $a2->id],
            'mode' => 'modify_subjects',
            'add_subject_ids' => [$ai->id],
            'remove_subject_ids' => [$che->id],
            'replace_from_subject_id' => $phy->id,
            'replace_to_subject_id' => $eco->id,
            'custom_combination_name' => $customName,
        ]);

        $apply->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'updated_count' => 2,
                'created_combinations_count' => 1,
            ]);

        $newCombId1 = (int) SubjectAssignStudent::find($a1->id)->assign_this_combtoall;
        $newCombId2 = (int) SubjectAssignStudent::find($a2->id)->assign_this_combtoall;
        $this->createdCombinationIds[] = $newCombId1;

        $this->assertSame($newCombId1, $newCombId2);
        $this->assertNotEquals((int) $sharedComb->id, $newCombId1);

        $newSubjectIds = DB::connection('dynamic')->table('combination_subject')
            ->where('subject_combination_id', $newCombId1)
            ->orderBy('subject_order')
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([(int) $eng->id, (int) $eco->id, (int) $ai->id], $newSubjectIds);

        // Unselected student and original shared combination must remain untouched
        $this->assertEquals((string) $sharedComb->id, (string) SubjectAssignStudent::find($aUnselected->id)->assign_this_combtoall);
        $origSubjectIds = DB::connection('dynamic')->table('combination_subject')
            ->where('subject_combination_id', $sharedComb->id)
            ->orderBy('subject_order')
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->assertSame([(int) $eng->id, (int) $phy->id, (int) $che->id], $origSubjectIds);
    }

    public function test_bulk_edit_rejects_removing_all_subjects()
    {
        $onlySub = $this->createTestSubject('__TEST_ONLY_' . uniqid());
        $comb = $this->createTestCombination('__TEST_SINGLE_' . uniqid(), [$onlySub->id]);
        $student = $this->createTestStudent('Empty Check', 'T-EMP-' . rand(1000, 9999), $comb->id);
        $assignment = $this->createTestAssignment($student->id, $comb->id);

        $preview = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEditPreview'), [
            'ids' => [$assignment->id],
            'mode' => 'modify_subjects',
            'remove_subject_ids' => [$onlySub->id],
        ]);

        $preview->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'has_errors' => true,
            ]);

        $apply = $this->actingAsAdmin()->postJson(route('AssignSubject.bulkEdit'), [
            'ids' => [$assignment->id],
            'mode' => 'modify_subjects',
            'remove_subject_ids' => [$onlySub->id],
        ]);

        $apply->assertStatus(422);
        $this->assertEquals((string) $comb->id, (string) SubjectAssignStudent::find($assignment->id)->assign_this_combtoall);
    }

    public function test_existing_individual_edit_continues_working()
    {
        $s1 = $this->createTestSubject('__TEST_IND1_' . uniqid());
        $s2 = $this->createTestSubject('__TEST_IND2_' . uniqid());
        $combA = $this->createTestCombination('__TEST_IND_A_' . uniqid(), [$s1->id]);
        $combB = $this->createTestCombination('__TEST_IND_B_' . uniqid(), [$s2->id]);

        $student = $this->createTestStudent('Individual Edit Student', 'T-IND-' . rand(1000, 9999), $combA->id);
        $assignment = $this->createTestAssignment($student->id, $combA->id);

        $response = $this->actingAsAdmin()->post(url('store-AssignSubject'), [
            'studentclass' => '11',
            'section_name' => 'Aryabhatta',
            'student_id' => $student->id,
            'combination_name' => $combB->id,
        ]);

        $response->assertRedirect(route('AssignSubject'));
        $this->assertEquals((string) $combB->id, (string) SubjectAssignStudent::find($assignment->id)->assign_this_combtoall);
    }
}
