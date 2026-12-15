<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RollNoCsvDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.dynamic' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('dynamic');

        Schema::connection('dynamic')->create('student_registration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('student_name')->nullable();
            $table->string('scholar_no')->nullable();
            $table->unsignedInteger('class_id')->nullable();
            $table->string('class_name')->nullable();
            $table->string('section_name')->nullable();
            $table->string('session_name')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_archived')->nullable();
            $table->text('json_str')->nullable();
        });

        Schema::connection('dynamic')->create('classes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('class_name');
            $table->string('section_name')->nullable();
        });

        Schema::connection('dynamic')->create('subject_combinations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('combination_name')->nullable();
            $table->string('streams')->nullable();
        });

        Schema::connection('dynamic')->create('streams', function (Blueprint $table) {
            $table->increments('id');
            $table->string('streams')->nullable();
        });

        Schema::connection('dynamic')->create('subject_assign_student', function (Blueprint $table) {
            $table->increments('id');
            $table->string('class_name')->nullable();
            $table->string('section_name')->nullable();
            $table->unsignedInteger('assign_this_combtoall')->nullable();
            $table->text('students_details')->nullable();
            $table->boolean('is_delete')->default(false);
        });

        Schema::connection('dynamic')->create('combination_subject', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('subject_combination_id')->nullable();
            $table->unsignedInteger('subject_id')->nullable();
        });

        Schema::connection('dynamic')->create('subjectmaster', function (Blueprint $table) {
            $table->increments('id');
            $table->string('subject_name')->nullable();
            $table->string('subject_type')->nullable();
            $table->boolean('is_delete')->default(false);
        });

        Schema::connection('dynamic')->create('academic_student_roll_no', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('student_id');
            $table->string('class_id');
            $table->string('section_id');
            $table->string('session_id');
            $table->unsignedInteger('exam_id')->nullable();
            $table->string('roll_no');
            $table->timestamps();
        });
    }

    public function test_download_rolls_csv_includes_subject_combination_for_class_11_and_12(): void
    {
        // 1. Create Class 11 and combination
        DB::connection('dynamic')->table('classes')->insert([
            'id' => 11,
            'class_name' => '11',
            'section_name' => 'Kautilya',
        ]);

        $combId = DB::connection('dynamic')->table('subject_combinations')->insertGetId([
            'combination_name' => 'PCM 11+ PE',
            'streams' => 'Science',
        ]);

        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Aarav Sharma',
            'scholar_no' => 'SCH-1101',
            'class_id' => 11,
            'class_name' => '11',
            'section_name' => 'Kautilya',
            'status' => 'r',
            'is_archived' => false,
            'json_str' => null,
        ]);

        // Assign subject combination to student
        DB::connection('dynamic')->table('subject_assign_student')->insert([
            'class_name' => '11',
            'section_name' => 'Kautilya',
            'assign_this_combtoall' => $combId,
            'students_details' => (string) $studentId,
            'is_delete' => false,
        ]);

        // Assign roll number
        DB::connection('dynamic')->table('academic_student_roll_no')->insert([
            'student_id' => $studentId,
            'class_id' => '11',
            'section_id' => 'Kautilya',
            'session_id' => '2025_2026',
            'exam_id' => 64,
            'roll_no' => '11201',
        ]);

        $admin = new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool {
                return false;
            }
        };

        $response = $this->actingAs($admin, 'web')
            ->get(route('academic.download-rolls', [
                'class' => '11',
                'section' => 'Kautilya',
                'session' => '2025_2026',
                'exam_id' => 64,
            ]));

        $response->assertOk();
        $this->assertTrue($response->headers->contains('content-type', 'text/csv; charset=UTF-8') || $response->headers->contains('content-type', 'text/csv'));

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $rows = array_map('str_getcsv', explode("\n", trim($content)));

        // Verify header includes 'Subject Combination'
        $expectedHeader = ['Sr. No.', 'Student Name', 'Scholar No.', 'Roll No.', 'Class', 'Section', 'Subject Combination'];
        $this->assertSame($expectedHeader, $rows[0]);

        // Verify row has the student's combination
        $this->assertSame('Aarav Sharma', $rows[1][1]);
        $this->assertSame('SCH-1101', $rows[1][2]);
        $this->assertSame('11201', $rows[1][3]);
        $this->assertSame('11', $rows[1][4]);
        $this->assertSame('Kautilya', $rows[1][5]);
        $this->assertSame('PCM 11+ PE', $rows[1][6]);
    }

    public function test_download_rolls_csv_excludes_subject_combination_for_junior_classes(): void
    {
        DB::connection('dynamic')->table('classes')->insert([
            'id' => 9,
            'class_name' => '09',
            'section_name' => 'Kautilya',
        ]);

        $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Rohan Verma',
            'scholar_no' => 'SCH-901',
            'class_id' => 9,
            'class_name' => '09',
            'section_name' => 'Kautilya',
            'status' => 'r',
            'is_archived' => false,
            'json_str' => null,
        ]);

        DB::connection('dynamic')->table('academic_student_roll_no')->insert([
            'student_id' => $studentId,
            'class_id' => '09',
            'section_id' => 'Kautilya',
            'session_id' => '2025_2026',
            'exam_id' => 64,
            'roll_no' => '09201',
        ]);

        $admin = new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool {
                return false;
            }
        };

        $response = $this->actingAs($admin, 'web')
            ->get(route('academic.download-rolls', [
                'class' => '09',
                'section' => 'Kautilya',
                'session' => '2025_2026',
                'exam_id' => 64,
            ]));

        $response->assertOk();

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $rows = array_map('str_getcsv', explode("\n", trim($content)));

        // Verify junior class header does NOT include 'Subject Combination'
        $expectedHeader = ['Sr. No.', 'Student Name', 'Scholar No.', 'Roll No.', 'Class', 'Section'];
        $this->assertSame($expectedHeader, $rows[0]);

        $this->assertSame('Rohan Verma', $rows[1][1]);
        $this->assertSame('09201', $rows[1][3]);
        $this->assertCount(6, $rows[1]);
    }

    public function test_section_mapping_uses_current_section_and_supports_regeneration_and_delete(): void
    {
        Schema::connection('dynamic')->create('class_name', function (Blueprint $table) {
            $table->increments('id');
            $table->string('class_name');
        });

        Schema::connection('dynamic')->create('academic_exam', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('class_id')->nullable();
            $table->string('exam_name')->nullable();
            $table->string('exam_type')->nullable();
            $table->string('session_year')->nullable();
        });

        Schema::connection('dynamic')->table('academic_student_roll_no', function (Blueprint $table) {
            $table->string('room_no')->nullable();
        });

        DB::connection('dynamic')->table('class_name')->insert(['class_name' => '01']);
        DB::connection('dynamic')->table('classes')->insert([
            ['id' => 4, 'class_name' => '01', 'section_name' => 'Kautilya'],
            ['id' => 23, 'class_name' => '01', 'section_name' => 'Ramanujan'],
        ]);
        DB::connection('dynamic')->table('academic_exam')->insert([
            'id' => 72,
            'class_id' => 4,
            'exam_name' => 'Term 2 Exam 2026-2027',
            'exam_type' => 'Term 2',
            'session_year' => '2025_2026',
        ]);

        // Scholar 8288 has actual section Ramanujan while stale class_id = 4 (Kautilya)
        $s8288 = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Sambhavi Parsai',
            'scholar_no' => '8288',
            'class_id' => 4,
            'class_name' => '01',
            'section_name' => 'Ramanujan',
            'session_name' => '2025_2026',
            'status' => 'r',
            'is_archived' => false,
            'json_str' => json_encode(['classname' => '01', 'section_name' => 'Ramanujan']),
        ]);

        // Genuine Kautilya student
        $sKautilya = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Aarav Kautilya',
            'scholar_no' => '8201',
            'class_id' => 4,
            'class_name' => '01',
            'section_name' => 'Kautilya',
            'session_name' => '2025_2026',
            'status' => 'r',
            'is_archived' => false,
            'json_str' => json_encode(['classname' => '01', 'section_name' => 'Kautilya']),
        ]);

        // Movable student who starts in Kautilya, generates roll no there, and later moves to Ramanujan
        $sMoved = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Bhavya Mover',
            'scholar_no' => '8202',
            'class_id' => 4,
            'class_name' => '01',
            'section_name' => 'Kautilya',
            'session_name' => '2025_2026',
            'status' => 'r',
            'is_archived' => false,
            'json_str' => json_encode(['classname' => '01', 'section_name' => 'Kautilya']),
        ]);

        $admin = new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool {
                return false;
            }
        };

        // 1. Scholar 8288 MUST NOT appear in Kautilya; MUST appear in Ramanujan
        $this->actingAs($admin, 'web')
            ->get(route('academic.roll-no-tools', ['class_name' => '01', 'section_name' => 'Kautilya', 'exam_id' => 72]))
            ->assertOk()
            ->assertSee('Aarav Kautilya')
            ->assertSee('Bhavya Mover')
            ->assertDontSee('Sambhavi Parsai')
            ->assertDontSee('Delete Roll Numbers');

        $this->actingAs($admin, 'web')
            ->get(route('academic.roll-no-tools', ['class_name' => '01', 'section_name' => 'Ramanujan', 'exam_id' => 72]))
            ->assertOk()
            ->assertSee('Sambhavi Parsai')
            ->assertDontSee('Aarav Kautilya');

        // 2. Generate rolls for Kautilya (sKautilya=1201, sMoved=1202) and save room_no for sMoved
        $this->actingAs($admin, 'web')
            ->get(route('academic.generate-rolls', ['class' => '01', 'section' => 'Kautilya', 'session' => '2025_2026', 'exam_id' => 72]))
            ->assertRedirect();

        DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('student_id', $sMoved)
            ->update(['room_no' => 'R-101']);

        // Confirm Regenerate Roll Numbers, Delete Roll Numbers (All), Delete Roll No (Selected), and per-row Delete Roll No buttons appear
        $this->actingAs($admin, 'web')
            ->get(route('academic.roll-no-tools', ['class_name' => '01', 'section_name' => 'Kautilya', 'exam_id' => 72]))
            ->assertOk()
            ->assertSee('Regenerate Roll Numbers')
            ->assertSee('Delete Roll Numbers (All)')
            ->assertSee('Delete Roll No (Selected)')
            ->assertSee('Delete Roll No');

        // 3. Move Bhavya Mover to Ramanujan (even if class_id remains 4!) and regenerate both sections
        DB::connection('dynamic')->table('student_registration')
            ->where('id', $sMoved)
            ->update(['section_name' => 'Ramanujan']);

        $this->actingAs($admin, 'web')
            ->get(route('academic.generate-rolls', ['class' => '01', 'section' => 'Ramanujan', 'session' => '2025_2026', 'exam_id' => 72]))
            ->assertRedirect();

        // Bhavya Mover now has ONE row under Ramanujan (1301, room_no preserved as R-101) and Sambhavi has 1302
        $movedRows = DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('student_id', $sMoved)
            ->where('exam_id', 72)
            ->get();
        $this->assertCount(1, $movedRows);
        $this->assertSame('Ramanujan', $movedRows->first()->section_id);
        $this->assertSame('1301', $movedRows->first()->roll_no);
        $this->assertSame('R-101', $movedRows->first()->room_no);

        $s8288Row = DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('student_id', $s8288)
            ->where('exam_id', 72)
            ->first();
        $this->assertSame('Ramanujan', $s8288Row->section_id);
        $this->assertSame('1302', $s8288Row->roll_no);

        // Regenerate Kautilya -> only Aarav Kautilya remains (1201)
        $this->actingAs($admin, 'web')
            ->get(route('academic.generate-rolls', ['class' => '01', 'section' => 'Kautilya', 'session' => '2025_2026', 'exam_id' => 72]))
            ->assertRedirect();

        $kautilyaRolls = DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('class_id', '01')
            ->where('section_id', 'Kautilya')
            ->where('exam_id', 72)
            ->get();
        $this->assertCount(1, $kautilyaRolls);
        $this->assertSame($sKautilya, (int) $kautilyaRolls->first()->student_id);
        $this->assertSame('1201', $kautilyaRolls->first()->roll_no);

        // 4. Bulk Delete Roll Numbers for Kautilya deletes only Kautilya rows and leaves Ramanujan intact
        $this->actingAs($admin, 'web')
            ->delete(route('academic.delete-rolls'), [
                'class_name' => '01',
                'section_name' => 'Kautilya',
                'exam_id' => 72,
            ])
            ->assertRedirect(route('academic.roll-no-tools', [
                'class_name' => '01',
                'section_name' => 'Kautilya',
                'exam_id' => 72,
            ]));

        $this->assertSame(0, DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('class_id', '01')
            ->where('section_id', 'Kautilya')
            ->where('exam_id', 72)
            ->count());

        $this->assertSame(2, DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('class_id', '01')
            ->where('section_id', 'Ramanujan')
            ->where('exam_id', 72)
            ->count());

        // 5. Specific single-student delete removes ONLY that student's roll allocation in Ramanujan
        $this->actingAs($admin, 'web')
            ->delete(route('academic.delete-rolls'), [
                'class_name' => '01',
                'section_name' => 'Ramanujan',
                'exam_id' => 72,
                'student_id' => $sMoved,
            ])
            ->assertRedirect();

        $this->assertSame(0, DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('student_id', $sMoved)
            ->where('exam_id', 72)
            ->count());
        $this->assertSame(1, DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('student_id', $s8288)
            ->where('exam_id', 72)
            ->count());

        // 6. Selected-students delete removes ONLY selected student_ids
        $this->actingAs($admin, 'web')
            ->delete(route('academic.delete-rolls'), [
                'class_name' => '01',
                'section_name' => 'Ramanujan',
                'exam_id' => 72,
                'student_ids' => [$s8288],
            ])
            ->assertRedirect();

        $this->assertSame(0, DB::connection('dynamic')->table('academic_student_roll_no')
            ->where('class_id', '01')
            ->where('section_id', 'Ramanujan')
            ->where('exam_id', 72)
            ->count());
    }
}
