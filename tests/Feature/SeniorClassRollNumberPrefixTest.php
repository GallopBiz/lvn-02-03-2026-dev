<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SeniorClassRollNumberPrefixTest extends TestCase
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
            $table->string('subject_combination')->nullable();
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
            $table->string('room_no')->nullable();
            $table->timestamps();
        });

        $admin = new class extends User {
            public $type = 'a';
            public function hasRole($roles, ?string $guard = null): bool
            {
                return false;
            }
        };
        $this->actingAs($admin);
    }

    public function test_class_11_and_12_use_kautilya_1_and_ramanujan_2_while_other_classes_remain_unchanged(): void
    {
        // Class 11 (Kautilya -> 11101, Ramanujan -> 11201)
        DB::connection('dynamic')->table('classes')->insert([
            ['id' => 111, 'class_name' => '11', 'section_name' => 'Kautilya'],
            ['id' => 112, 'class_name' => '11', 'section_name' => 'Ramanujan'],
            ['id' => 121, 'class_name' => '12', 'section_name' => 'Kautilya'],
            ['id' => 122, 'class_name' => '12', 'section_name' => 'Ramanujan'],
            ['id' => 101, 'class_name' => '10', 'section_name' => 'Aryabhatta'],
            ['id' => 102, 'class_name' => '10', 'section_name' => 'Kautilya'],
            ['id' => 103, 'class_name' => '10', 'section_name' => 'Ramanujan'],
        ]);

        $s11K = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Karan Science',
            'scholar_no' => '9001',
            'class_id' => 111,
            'class_name' => '11',
            'section_name' => 'Kautilya',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);
        $s11R = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Riya Commerce',
            'scholar_no' => '9002',
            'class_id' => 112,
            'class_name' => '11',
            'section_name' => 'Ramanujan',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);
        $s12K = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Vikram Science',
            'scholar_no' => '9003',
            'class_id' => 121,
            'class_name' => '12',
            'section_name' => 'Kautilya',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);
        $s12R = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Ananya Humanities',
            'scholar_no' => '9004',
            'class_id' => 122,
            'class_name' => '12',
            'section_name' => 'Ramanujan',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);

        // Class 10 controls (Aryabhatta -> 10101, Kautilya -> 10201, Ramanujan -> 10301)
        $s10A = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Aman Ten',
            'scholar_no' => '9005',
            'class_id' => 101,
            'class_name' => '10',
            'section_name' => 'Aryabhatta',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);
        $s10K = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Bhavna Ten',
            'scholar_no' => '9006',
            'class_id' => 102,
            'class_name' => '10',
            'section_name' => 'Kautilya',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);
        $s10R = DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => 'Chetan Ten',
            'scholar_no' => '9007',
            'class_id' => 103,
            'class_name' => '10',
            'section_name' => 'Ramanujan',
            'session_name' => '2026_2027',
            'is_archived' => 0,
        ]);

        // Generate across Class 11, 12, and 10 via academic.generate-rolls
        foreach ([
            ['11', 'Kautilya'],
            ['11', 'Ramanujan'],
            ['12', 'Kautilya'],
            ['12', 'Ramanujan'],
            ['10', 'Aryabhatta'],
            ['10', 'Kautilya'],
            ['10', 'Ramanujan'],
        ] as [$cls, $sec]) {
            $this->get(route('academic.generate-rolls', [
                'class' => $cls,
                'section' => $sec,
                'session' => '2026_2027',
                'exam_id' => 72,
            ]))->assertRedirect();
        }

        $this->assertSame('11101', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s11K)->value('roll_no'));
        $this->assertSame('11201', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s11R)->value('roll_no'));
        $this->assertSame('12101', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s12K)->value('roll_no'));
        $this->assertSame('12201', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s12R)->value('roll_no'));

        $this->assertSame('10101', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s10A)->value('roll_no'));
        $this->assertSame('10201', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s10K)->value('roll_no'));
        $this->assertSame('10301', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s10R)->value('roll_no'));

        // Also test selected generation for Class 11 Kautilya -> 11101
        DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s11K)->delete();
        $this->post(route('academic.generate-rolls.selected'), [
            'class_name' => '11',
            'section_name' => 'Kautilya',
            'exam_id' => 72,
            'student_ids' => [$s11K],
        ])->assertRedirect();
        $this->assertSame('11101', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s11K)->value('roll_no'));

        // Also test single student regeneration endpoint for Class 12 Ramanujan -> 12201
        DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s12R)->delete();
        $this->get(route('academic.generate-roll.student', ['student' => $s12R, 'session' => '2026_2027', 'exam_id' => 72]))
            ->assertRedirect();

        $this->assertSame('12201', DB::connection('dynamic')->table('academic_student_roll_no')->where('student_id', $s12R)->value('roll_no'));
    }
}
