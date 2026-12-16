<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\SubjectCombination;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubjectCombinationAcademicAddTest extends TestCase
{
    protected array $createdCombinationIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
        Config::set('database.connections.dynamic.database', '2026_2027');
        DB::purge('dynamic');
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdCombinationIds)) {
            DB::connection('dynamic')->table('combination_subject')
                ->whereIn('subject_combination_id', $this->createdCombinationIds)
                ->delete();
            DB::connection('dynamic')->table('subject_combinations')
                ->whereIn('id', $this->createdCombinationIds)
                ->delete();
        }

        parent::tearDown();
    }

    public function test_edit_combination_shows_academic_dropdown_with_sanskrit_and_fetch_subjects_handles_sibling_class_ids(): void
    {
        $user = User::where('type', 'a')->first() ?? User::first();

        // Create a temporary test combination missing Sanskrit initially
        $classRow = DB::connection('dynamic')->table('class_name')->where('class_name', '07')->where('is_delete', 0)->first();
        $this->assertNotNull($classRow);

        $comb = SubjectCombination::create([
            'combination_name' => 'TEMP_TEST_NO_SANSKRIT_' . time(),
            'class_id' => (string) $classRow->id,
            'streams' => 1,
        ]);
        $this->createdCombinationIds[] = $comb->id;
        $comb->subjects()->attach([1 => ['subject_order' => 1]]);

        // Edit page must show Add Academic Subject dropdown containing Sanskrit
        $editResp = $this->actingAs($user)->get(url('view-subjectcombinatiomaster/' . $comb->id));
        $editResp->assertStatus(200);
        $editResp->assertSee('id="selected_academic_subject_add"', false);
        $editResp->assertSee('Sanskrit');

        // /fetch-subjects must include all_academic with Sanskrit even if class_id=18 wasn't directly linked
        $fetchResp = $this->actingAs($user)->get(route('fetch-subjects', ['class_id' => [$classRow->id], 'stream_id' => 1]));
        $fetchResp->assertStatus(200);
        $json = $fetchResp->json();
        $this->assertArrayHasKey('all_academic', $json);
        $allNames = collect($json['all_academic'])->pluck('subject_name')->all();
        $this->assertContains('Sanskrit', $allNames);

        // Saving combination with Sanskrit (id=5) restores it cleanly
        $saveResp = $this->actingAs($user)->post(route('store-subjectcombinatiomaster'), [
            'id' => $comb->id,
            'combination_name' => $comb->combination_name,
            'classes' => [$classRow->id],
            'streams' => 1,
            'academic_subjects' => json_encode([
                ['subject_id' => 1, 'order' => 1],
                ['subject_id' => 5, 'order' => 2],
            ]),
            'non_academic_subjects' => json_encode([]),
            'skilled_subjects' => json_encode([]),
            'optional_subjects' => json_encode([]),
        ]);

        $saveResp->assertStatus(200);
        $this->assertDatabaseHas('combination_subject', [
            'subject_combination_id' => $comb->id,
            'subject_id' => 5,
            'subject_order' => 2,
        ], 'dynamic');
    }
}
