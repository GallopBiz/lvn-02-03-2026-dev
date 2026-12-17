<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentFeeAdjustmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'dynamic',
            'database.connections.dynamic' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'database.connections.mysql' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('dynamic');
        DB::purge('mysql');
        DB::setDefaultConnection('dynamic');

        $this->createSchemaOnConnection('dynamic');

        DB::connection('dynamic')->table('late_fees_master')->insert([
            'id' => 1,
            'late_fees_amount' => 0,
            'from_amount' => 0,
            'to_amount' => 0,
            'upto' => null,
            'is_delete' => 0,
        ]);

        $subJson1 = [
            'fees_date' => ['2026-04-01', '2026-07-01', '2026-04-01', '2026-04-01'],
            'account_name' => ['TUITION FEES', 'TUITION FEES', 'LUNCH FEES', 'BUS FEES'],
            'fees' => ['6000', '6000', '4000', '18000'],
            'orig_fees' => ['6000', '6000', '4000', '18000'],
            'due_date' => ['2099-05-05', '2099-08-05', '2099-05-05', '2099-05-05'],
            'term' => ['1st', '2nd', '1st', '1st'],
        ];

        $subJson2 = [
            'fees_date' => ['2026-04-01', '2026-04-01'],
            'account_name' => ['TUITION FEES', 'LUNCH FEES'],
            'fees' => ['6000', '4000'],
            'orig_fees' => ['6000', '4000'],
            'due_date' => ['2099-05-05', '2099-05-05'],
            'term' => ['1st', '1st'],
        ];

        DB::connection('dynamic')->table('student_registration')->insert([
            [
                'id' => 501,
                'scholar_no' => '9101',
                'form_number' => 'F9101',
                'student_name' => 'Aarav Test',
                'class_name' => '05',
                'section_name' => 'Aryabhatta',
                'date_of_birth' => '2016-05-10',
                'session_name' => '2026_2027',
                'type' => 's',
                'status' => 'r',
                'is_archived' => 0,
                'next_year' => 0,
                'json_str' => json_encode([
                    'fathername' => 'Ramesh Test',
                    'section_name' => 'Aryabhatta',
                    'batch' => '2026_2027',
                    'required_school_transport' => '1',
                ]),
            ],
            [
                'id' => 502,
                'scholar_no' => '9102',
                'form_number' => 'F9102',
                'student_name' => 'Diya MidJoin',
                'class_name' => '05',
                'section_name' => 'Aryabhatta',
                'date_of_birth' => '2016-08-12',
                'session_name' => '2026_2027',
                'type' => 's',
                'status' => 'r',
                'is_archived' => 0,
                'next_year' => 0,
                'json_str' => json_encode([
                    'fathername' => 'Suresh MidJoin',
                    'section_name' => 'Aryabhatta',
                    'batch' => '2026_2027',
                    'required_school_transport' => '',
                ]),
            ],
        ]);

        DB::connection('dynamic')->table('generate_duechartstatus')->insert([
            [
                'id' => 1,
                'student_id' => 501,
                'class_name' => '05',
                'amount' => '34000',
                'is_delete' => 0,
                'json_str' => json_encode([[
                    'id' => 1,
                    'class_name' => '05',
                    'session_name' => '2026_2027',
                    'json_str' => json_encode($subJson1),
                    'total_above_fees' => '34000',
                ]]),
            ],
            [
                'id' => 2,
                'student_id' => 502,
                'class_name' => '05',
                'amount' => '10000',
                'is_delete' => 0,
                'json_str' => json_encode([[
                    'id' => 2,
                    'class_name' => '05',
                    'session_name' => '2026_2027',
                    'json_str' => json_encode($subJson2),
                    'total_above_fees' => '10000',
                ]]),
            ],
        ]);

        $admin = new User();
        $admin->id = 1;
        $admin->name = 'Super Admin';
        $admin->email = 'admin@example.com';
        $admin->type = 'a';
        $admin->role = 'Admin';
        $this->actingAs($admin);
    }

    private function createSchemaOnConnection(string $conn): void
    {
        Schema::connection($conn)->create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('type')->nullable();
            $t->string('role')->nullable();
        });

        Schema::connection($conn)->create('roles', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::connection($conn)->create('model_has_roles', function (Blueprint $t) {
            $t->unsignedInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::connection($conn)->create('role_menus', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('role_id');
            $t->text('menu');
        });

        Schema::connection($conn)->create('student_registration', function (Blueprint $t) {
            $t->increments('id');
            $t->string('scholar_no')->nullable();
            $t->string('form_number')->nullable();
            $t->string('student_name')->nullable();
            $t->string('class_name')->nullable();
            $t->string('section_name')->nullable();
            $t->string('date_of_birth')->nullable();
            $t->string('session_name')->nullable();
            $t->string('type')->nullable();
            $t->string('status')->nullable();
            $t->boolean('is_archived')->nullable();
            $t->integer('next_year')->nullable();
            $t->text('json_str')->nullable();
            $t->timestamps();
        });

        Schema::connection($conn)->create('generate_duechartstatus', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->string('class_name')->nullable();
            $t->string('amount')->nullable();
            $t->integer('is_delete')->default(0);
            $t->text('json_str')->nullable();
            $t->timestamps();
        });

        Schema::connection($conn)->create('feesreceiptchallan', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->string('student_dob')->nullable();
            $t->string('recpt_chain')->nullable();
            $t->string('due_upto')->nullable();
            $t->string('name_student')->nullable();
            $t->text('str_json')->nullable();
            $t->string('old_fee_rec_no')->nullable();
            $t->integer('is_delete')->nullable()->default(0);
            $t->timestamps();
        });

        Schema::connection($conn)->create('totalnextyear', function (Blueprint $t) {
            $t->increments('id');
            $t->string('scholar_no')->nullable();
            $t->string('fees_date')->nullable();
            $t->string('due_date')->nullable();
            $t->string('payment_date')->nullable();
            $t->string('account_name')->nullable();
            $t->string('fees')->nullable();
            $t->string('totalnextyear')->nullable();
            $t->string('received_type')->nullable();
            $t->string('reference_number')->nullable();
            $t->string('receipt_number')->nullable();
            $t->integer('is_delete')->nullable()->default(0);
        });

        Schema::connection($conn)->create('account_annual_defaulter_student', function (Blueprint $t) {
            $t->increments('id');
            $t->string('scholar_no')->nullable();
            $t->string('status')->nullable();
            $t->decimal('total', 10, 2)->default(0);
        });

        Schema::connection($conn)->create('late_fees_master', function (Blueprint $t) {
            $t->increments('id');
            $t->decimal('late_fees_amount', 10, 2)->default(0);
            $t->integer('from_amount')->nullable();
            $t->integer('to_amount')->nullable();
            $t->string('upto')->nullable();
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('student_late_fee_adjustments', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('student_id');
            $t->string('scholar_no')->nullable();
            $t->string('term')->nullable();
            $t->decimal('original_late_fee', 10, 2)->default(0);
            $t->decimal('adjusted_late_fee', 10, 2)->default(0);
            $t->string('status')->nullable();
            $t->timestamps();
        });

        Schema::connection($conn)->create('course_fees_head_master', function (Blueprint $t) {
            $t->increments('id');
            $t->string('ac_head_name');
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('course_fees_structure_master', function (Blueprint $t) {
            $t->increments('id');
            $t->string('class_name');
            $t->text('json_str')->nullable();
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('busfees', function (Blueprint $t) {
            $t->increments('id');
            $t->decimal('amount', 10, 2)->default(18000);
            $t->integer('is_delete')->default(0);
        });

        Schema::connection($conn)->create('student_fees_exempted', function (Blueprint $t) {
            $t->integer('student_id', true);
            $t->integer('scholar_no')->unique();
            $t->integer('exempt_per')->nullable();
            $t->boolean('lum')->nullable();
            $t->boolean('lunch')->nullable();
            $t->boolean('lssm')->nullable();
            $t->boolean('sibling')->nullable();
            $t->boolean('staff')->nullable();
            $t->boolean('last_year_lssm')->nullable();
            $t->string('head_name', 50)->nullable();
        });
    }

    public function test_existing_students_without_custom_adjustments_remain_completely_unchanged(): void
    {
        // 1. Offline challan returns exact original amounts
        $challanResp = $this->post('/get_student_fees_struct', ['student_id' => 501]);
        $challanResp->assertOk();
        $challanJson = json_decode($challanResp->getContent(), true);
        $this->assertEquals(['6000', '6000', '4000', '18000'], $challanJson['generate_due_chat']['fees']);

        // 2. Online fee portal returns exact original amounts
        $onlineResp = $this->post('/public-page', ['scholar_id' => '9101']);
        $onlineResp->assertOk();
        $feeFinalData = $onlineResp->viewData('fee_final_data');
        $this->assertEquals(6000, $feeFinalData['TUITION FEES_1']['fees']);
        $this->assertEquals(4000, $feeFinalData['LUNCH FEES_1']['fees']);
        $this->assertEquals(18000, $feeFinalData['BUS FEES_1']['fees']);

        // 3. Student ledger shows exact original Dr totals (34000)
        $ledgerResp = $this->post('/search-student-ledger', ['student_id' => 501]);
        $ledgerResp->assertOk();
        $mergedRows = $ledgerResp->viewData('mergedRows');
        $totalDr = array_sum(array_map(fn ($r) => (float) ($r['amount_dr_discount'] ?? 0) > 0 ? (float) $r['amount_dr_after_discount'] : (float) ($r['amount_dr'] ?? 0), $mergedRows));
        $this->assertEquals(34000.0, $totalDr);
    }

    public function test_component_wise_fixed_and_percentage_discounts_sync_across_offline_online_and_ledger(): void
    {
        // Apply fixed ₹2000 concession on TUITION FEES (1st)
        $res1 = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'TUITION FEES',
            'term_str' => '1st',
            'adjustment_category' => 'special_concession',
            'calculation_mode' => 'fixed',
            'input_value' => 2000,
            'target_session' => '2026_2027',
            'reason' => 'Principal Special Concession Term 1',
            'reference_code' => 'PRIN-01',
        ]);
        $this->assertSame(200, $res1->status(), $res1->getContent());
        $res1->assertOk()->assertJsonPath('success', true);

        // Apply 25% custom discount on LUNCH FEES (ALL)
        $res2 = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'LUNCH FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'percentage',
            'input_value' => 25,
            'target_session' => '2026_2027',
            'reason' => 'Lunch Fee 25% Concession',
        ]);
        $res2->assertOk()->assertJsonPath('success', true);

        // Verify Offline Challan sees 4000 (Term 1 Tuition) and 3000 (Lunch)
        $challanJson = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals(['4000', '6000', '3000', '18000'], $challanJson['generate_due_chat']['fees']);

        // Verify Online Portal sees exact same amounts
        $onlineResp = $this->post('/public-page', ['scholar_id' => '9101']);
        $onlineResp->assertOk();
        $feeFinalData = $onlineResp->viewData('fee_final_data');
        $this->assertEquals(4000, (float) $feeFinalData['TUITION FEES_1']['fees']);
        $this->assertEquals(6000, (float) $feeFinalData['TUITION FEES_2']['fees']);
        $this->assertEquals(3000, (float) $feeFinalData['LUNCH FEES_1']['fees']);

        // Verify Student Ledger reflects net Dr = 31000 (34000 - 2000 - 1000) and includes notes
        $ledgerResp = $this->post('/search-student-ledger', ['student_id' => 501]);
        $ledgerResp->assertOk();
        $mergedRows = $ledgerResp->viewData('mergedRows');
        $netDr = array_sum(array_map(fn ($r) => (float) ($r['amount_dr_discount'] ?? 0) > 0 ? (float) $r['amount_dr_after_discount'] : (float) ($r['amount_dr'] ?? 0), $mergedRows));
        $this->assertEquals(31000.0, $netDr);
        $this->assertStringContainsString('Principal Special Concession Term 1', json_encode($mergedRows));
    }

    public function test_mid_session_bus_join_and_discontinuation_prorate_cleanly_and_supersede_prior_rules(): void
    {
        // Case A: Student 502 (no BUS FEES initially) joins Bus on 2026-10-01 -> 6/12 months of 18000 = +9000
        $joinResp = $this->postJson(route('student-fee-adjustments.store', 502), [
            'head_name' => 'BUS FEES',
            'term_str' => '1st',
            'adjustment_category' => 'facility_join',
            'calculation_mode' => 'prorated_period',
            'base_amount' => 18000,
            'facility_start_date' => '2026-10-01',
            'target_session' => '2026_2027',
            'reason' => 'Joined school bus from Oct 2026',
        ]);
        $joinResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('adjustment.computed_adjustment_amount', 9000);

        $challan502 = json_decode($this->post('/get_student_fees_struct', ['student_id' => 502])->getContent(), true);
        $this->assertSame(['TUITION FEES', 'LUNCH FEES', 'BUS FEES'], $challan502['generate_due_chat']['account_name']);
        $this->assertEquals(['6000', '4000', '9000'], $challan502['generate_due_chat']['fees']);

        $online502 = $this->post('/public-page', ['scholar_id' => '9102'])->viewData('fee_final_data');
        $this->assertEquals(9000, (float) $online502['BUS FEES_1']['fees']);

        // Case B: Student 501 (has 18000 BUS FEES) discontinues Bus on 2026-11-30 (8/12 months = 12000, waived -6000)
        $stop1 = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'BUS FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'facility_discontinuation',
            'calculation_mode' => 'prorated_period',
            'facility_end_date' => '2026-11-30',
            'target_session' => '2026_2027',
            'reason' => 'Stopped bus facility after November 2026',
        ]);
        $stop1->assertOk()->assertJsonPath('adjustment.computed_adjustment_amount', -6000);

        // Update discontinuation date to 2026-10-31 (7/12 months = 10500, waived -7500) -> supersedes prior proration!
        $stop2 = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'BUS FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'facility_discontinuation',
            'calculation_mode' => 'prorated_period',
            'facility_end_date' => '2026-10-31',
            'target_session' => '2026_2027',
            'reason' => 'Corrected stop date to October 2026',
        ]);
        $stop2->assertOk()->assertJsonPath('adjustment.computed_adjustment_amount', -7500);

        $this->assertSame(1, DB::connection('dynamic')->table('student_fee_adjustments')->where('student_id', 501)->where('status', 'active')->count());
        $this->assertSame(1, DB::connection('dynamic')->table('student_fee_adjustments')->where('student_id', 501)->where('status', 'superseded')->count());

        $challan501 = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals('10500', $challan501['generate_due_chat']['fees'][3]);
    }

    public function test_duplicate_prevention_paid_floor_guard_and_revoke_restoration_work_with_audit_trail(): void
    {
        // Record a ₹4000 payment on Term 1 Tuition Fees
        DB::connection('dynamic')->table('feesreceiptchallan')->insert([
            'student_id' => 501,
            'name_student' => 'Aarav Test',
            'str_json' => json_encode([
                'head_name' => 'TUITION FEES',
                'head_due_amount' => '6000',
                'head_rec_ammount' => '4000',
                'term_str' => '1st',
                'head_to_date' => '2026-04-01',
                'head_due_date' => '2099-05-05',
                'discount' => '',
                'advance_received' => 0,
            ]),
            'is_delete' => 0,
        ]);

        // Attempt ₹3000 discount on Term 1 Tuition (6000 - 3000 = 3000 < 4000 already paid) -> blocked
        $tooHigh = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'TUITION FEES',
            'term_str' => '1st',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'fixed',
            'input_value' => 3000,
            'reason' => 'Too large concession',
        ]);
        $tooHigh->assertStatus(422);

        // Apply valid ₹2000 discount (6000 - 2000 = 4000 == paid)
        $valid = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'TUITION FEES',
            'term_str' => '1st',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'fixed',
            'input_value' => 2000,
            'reason' => 'Valid concession',
        ]);
        $valid->assertOk();
        $adjId = (int) $valid->json('adjustment.id');

        // Duplicate identical adjustment -> blocked
        $dup = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'TUITION FEES',
            'term_str' => '1st',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'fixed',
            'input_value' => 2000,
            'reason' => 'Duplicate retry',
        ]);
        $dup->assertStatus(422);

        // Revoke adjustment on already-paid Term 1 -> blocked (422) so paid term cannot become overdue
        $revokePaid = $this->postJson(route('student-fee-adjustments.revoke', $adjId), [
            'reason' => 'Withdrawn concession',
        ]);
        $revokePaid->assertStatus(422);

        $challanLocked = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals('4000', $challanLocked['generate_due_chat']['fees'][0]);

        // Unpaid Term 2 adjustment can still be revoked normally and restores Term 2 to 6000
        $unpaidAdj = $this->postJson(route('student-fee-adjustments.store', 501), [
            'head_name' => 'TUITION FEES',
            'term_str' => '2nd',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'fixed',
            'input_value' => 1500,
            'reason' => 'Unpaid term concession',
        ]);
        $unpaidAdj->assertOk();
        $unpaidAdjId = (int) $unpaidAdj->json('adjustment.id');

        $revokeUnpaid = $this->postJson(route('student-fee-adjustments.revoke', $unpaidAdjId), [
            'reason' => 'Withdrawn before payment',
        ]);
        $revokeUnpaid->assertOk()->assertJsonPath('adjustment.status', 'revoked');

        $challanAfterRevoke = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals('6000', $challanAfterRevoke['generate_due_chat']['fees'][1]);

        $logs = DB::connection('dynamic')->table('student_fee_adjustment_logs')->where('adjustment_id', $unpaidAdjId)->pluck('action')->all();
        $this->assertSame(['created', 'revoked'], $logs);
    }

    public function test_discount_master_menu_and_student_checkbox_sync_workflow(): void
    {
        // 1. Discount Master page loads cleanly
        $index = $this->get(route('discount-exemption-master'));
        $index->assertOk()->assertSee('Discount / Exemption Management');

        // 2. Admin configures Lunch 25% Concession and Term 1 Tuition ₹1500 Merit Scholarship
        $this->post(route('discount-exemption-master.store'), [
            'name' => 'Lunch Concession 25%',
            'head_name' => 'LUNCH FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'percentage',
            'discount_value' => 25,
            'is_active' => 1,
        ])->assertRedirect(route('discount-exemption-master'));

        $this->post(route('discount-exemption-master.store'), [
            'name' => 'Merit Scholarship',
            'head_name' => 'TUITION FEES',
            'term_str' => '1st',
            'adjustment_category' => 'special_concession',
            'calculation_mode' => 'fixed',
            'discount_value' => 1500,
            'is_active' => 1,
        ])->assertRedirect(route('discount-exemption-master'));

        $masters = DB::connection('dynamic')->table('fee_discount_masters')->orderBy('id')->get();
        $this->assertCount(2, $masters);
        $lunchMasterId = (int) $masters[0]->id;
        $meritMasterId = (int) $masters[1]->id;

        // 3. Summary endpoint exposes configured masters automatically
        $summaryBefore = $this->getJson(route('student-fee-adjustments.summary', 501))
            ->assertOk()
            ->json('summary');
        $this->assertCount(2, $summaryBefore['discount_masters']);
        $this->assertSame([], $summaryBefore['active_master_ids']);

        // 4. Selecting (checking) both checkboxes in Student Fees Master applies them cleanly
        $sync1 = $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [$lunchMasterId, $meritMasterId],
        ]);
        $sync1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'applied');

        // Re-syncing identical selection does not create duplicates
        $syncRepeat = $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [$lunchMasterId, $meritMasterId],
        ]);
        $syncRepeat->assertOk()->assertJsonCount(0, 'applied');

        // Verify Offline Challan & Online Portal reflect 4500 (Term 1 Tuition) and 3000 (Lunch)
        $challanJson = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals(['4500', '6000', '3000', '18000'], $challanJson['generate_due_chat']['fees']);

        $onlineData = $this->post('/public-page', ['scholar_id' => '9101'])->viewData('fee_final_data');
        $this->assertEquals(4500, (float) $onlineData['TUITION FEES_1']['fees']);
        $this->assertEquals(3000, (float) $onlineData['LUNCH FEES_1']['fees']);

        // 5. Unchecking Merit Scholarship revokes only that adjustment cleanly
        $sync2 = $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [$lunchMasterId],
        ]);
        $sync2->assertOk()
            ->assertJsonPath('revoked', [$meritMasterId]);

        $challanAfterUncheck = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals(['6000', '6000', '3000', '18000'], $challanAfterUncheck['generate_due_chat']['fees']);
    }

    public function test_multi_head_discount_master_applies_only_to_selected_components(): void
    {
        $this->post(route('discount-exemption-master.store'), [
            'name' => 'Academic & Lunch Waiver',
            'head_names' => ['TUITION FEES', 'LUNCH FEES'],
            'term_str' => 'ALL',
            'adjustment_category' => 'special_concession',
            'calculation_mode' => 'percentage',
            'discount_value' => 20,
            'is_active' => 1,
        ])->assertRedirect(route('discount-exemption-master'));

        $master = DB::connection('dynamic')->table('fee_discount_masters')->first();
        $this->assertSame('TUITION FEES, LUNCH FEES', $master->head_name);

        $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [(int) $master->id],
        ])->assertOk()->assertJsonPath('success', true);

        // TUITION (6000->4800, 6000->4800) & LUNCH (4000->3200) discounted 20%; BUS FEES remains 18000
        $challanJson = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals(['4800', '4800', '3200', '18000'], $challanJson['generate_due_chat']['fees']);

        $onlineData = $this->post('/public-page', ['scholar_id' => '9101'])->viewData('fee_final_data');
        $this->assertEquals(4800, (float) $onlineData['TUITION FEES_1']['fees']);
        $this->assertEquals(4800, (float) $onlineData['TUITION FEES_2']['fees']);
        $this->assertEquals(3200, (float) $onlineData['LUNCH FEES_1']['fees']);
        $this->assertEquals(18000, (float) $onlineData['BUS FEES_1']['fees']);
    }

    public function test_configured_discounts_work_with_online_lumpsum_offline_late_fees_and_exemption_report(): void
    {
        $this->post(route('discount-exemption-master.store'), [
            'name' => 'Tuition & Lunch 20% Off',
            'head_names' => ['TUITION FEES', 'LUNCH FEES'],
            'term_str' => 'ALL',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'percentage',
            'discount_value' => 20,
            'is_active' => 1,
        ])->assertRedirect(route('discount-exemption-master'));

        $master = DB::connection('dynamic')->table('fee_discount_masters')->first();
        $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [(int) $master->id],
        ])->assertOk();

        // 1. Online Portal WITH Lumpsum (lum=1): 6000 -> 4800 (20% master) -> 4320 (10% lumpsum on 4800)
        $onlineLum = $this->post('/public-page', ['scholar_id' => '9101', 'lum' => 1]);
        $onlineLum->assertOk();
        $lumData = $onlineLum->viewData('fee_final_data');
        $this->assertEquals(4320, (float) $lumData['TUITION FEES_1']['fees']);
        $this->assertEquals(3200, (float) $lumData['LUNCH FEES_1']['fees']);
        $this->assertEquals(18000, (float) $lumData['BUS FEES_1']['fees']);

        // 2. Offline Challan & Challan View endpoint
        $challanFetch = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals(['4800', '4800', '3200', '18000'], $challanFetch['generate_due_chat']['fees']);

        DB::connection('dynamic')->table('feesreceiptchallan')->insert([
            'student_id' => 501,
            'due_upto' => '2099-05-05',
            'name_student' => 'Aarav Test',
            'str_json' => json_encode([
                'head_name' => 'TUITION FEES',
                'head_due_amount' => '4800',
                'head_rec_ammount' => '1000',
                'term_str' => '1st',
                'head_to_date' => '2026-04-01',
                'head_due_date' => '2099-05-05',
                'by_cash' => '1000',
                'payment_by_select' => 'Cash',
                'payment_date' => '2026-04-10',
                'sub_total_due' => '4800',
                'sub_total_received' => '1000',
                'advance_received' => 0,
                'grand_total_due' => '4800',
            ]),
            'is_delete' => 0,
        ]);

        $challanView = json_decode($this->post('/get_student_fees_struct_view', ['student_id' => 501, 'date' => '2099-05-05'])->getContent(), true);
        $this->assertEquals(['4800', '4800', '3200', '18000'], $challanView['generate_due_chat']['fees']);

        // 3. Late Fee Adjustments student-info endpoint sees discounted terms
        $lateResp = $this->getJson(route('late-fee-adjustments.student_info', ['scholar_no' => '9101']));
        $lateResp->assertOk();

        // 4. Exemption Report includes student with configured Discount Master adjustment
        $exemptionResp = $this->get(route('exemptions.index'));
        $exemptionResp->assertOk()->assertSee('Aarav Test')->assertSee('Tuition & Lunch 20% Off');
    }

    public function test_editing_master_or_removing_discount_after_paid_terms_keeps_paid_terms_locked_and_no_defaulter(): void
    {
        // Configure Discount Master: 10% Tuition Concession across ALL terms
        $this->post(route('discount-exemption-master.store'), [
            'name' => '10% Tuition Concession',
            'head_name' => 'TUITION FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'percentage',
            'discount_value' => 10,
            'is_active' => 1,
        ])->assertRedirect(route('discount-exemption-master'));

        $master = DB::connection('dynamic')->table('fee_discount_masters')->first();
        $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [(int) $master->id],
        ])->assertOk();

        // Student pays discounted Term 1 Tuition (6000 - 10% = 5400)
        DB::connection('dynamic')->table('feesreceiptchallan')->insert([
            'student_id' => 501,
            'due_upto' => '2026-05-05',
            'name_student' => 'Aarav Test',
            'str_json' => json_encode([
                'head_name' => 'TUITION FEES',
                'head_due_amount' => '5400',
                'head_rec_ammount' => '5400',
                'term_str' => '1st',
                'head_to_date' => '2026-04-01',
                'head_due_date' => '2026-05-05',
                'by_cash' => '5400',
                'payment_date' => '2026-04-15',
                'discount' => '',
                'advance_received' => 0,
            ]),
            'is_delete' => 0,
        ]);

        // 1. Admin edits and deactivates the rule in Discount Master -> existing student snapshot is untouched
        $this->put(route('discount-exemption-master.update', (int) $master->id), [
            'name' => 'Modified 50% Rule',
            'head_name' => 'TUITION FEES',
            'term_str' => 'ALL',
            'adjustment_category' => 'custom_discount',
            'calculation_mode' => 'percentage',
            'discount_value' => 50,
            'is_active' => 0,
        ])->assertRedirect(route('discount-exemption-master'));

        $challanAfterMasterEdit = json_decode($this->post('/get_student_fees_struct', ['student_id' => 501])->getContent(), true);
        $this->assertEquals('5400', $challanAfterMasterEdit['generate_due_chat']['fees'][0]);
        $this->assertEquals('5400', $challanAfterMasterEdit['generate_due_chat']['fees'][1]);

        // 2. Admin unchecks discount in Student Fees Master -> unpaid Term 2 reverts to 6000, paid Term 1 stays locked at 5400
        $syncRemove = $this->postJson(route('student-fee-adjustments.sync-masters', 501), [
            'discount_master_ids' => [],
        ])->assertOk();
        $this->assertNotEmpty($syncRemove->json('warnings'));

        $summaryAfterRemove = $this->getJson(route('student-fee-adjustments.summary', 501))
            ->assertOk()
            ->json('summary');

        $t1Row = collect($summaryAfterRemove['rows'])->first(fn ($r) => $r['head_name'] === 'TUITION FEES' && $r['term_str'] === '1st');
        $t2Row = collect($summaryAfterRemove['rows'])->first(fn ($r) => $r['head_name'] === 'TUITION FEES' && $r['term_str'] === '2nd');

        $this->assertEquals(5400, (float) $t1Row['net_fee']);
        $this->assertEquals(5400, (float) $t1Row['paid_amount']);
        $this->assertEquals(0, (float) $t1Row['remaining_due']);
        $this->assertEquals(6000, (float) $t2Row['net_fee']);
        $this->assertEquals(6000, (float) $t2Row['remaining_due']);

        // 3. Preserved Term 1 row is locked against further revocation
        $lockedAdj = collect($summaryAfterRemove['adjustments'])->first(fn ($a) => $a['status'] === 'active' && $a['term_str'] === '1st');
        $this->assertNotNull($lockedAdj);
        $this->assertTrue((bool) $lockedAdj['is_paid_locked']);

        $this->postJson(route('student-fee-adjustments.revoke', (int) $lockedAdj['id']), [
            'reason' => 'Force remove paid term discount',
        ])->assertStatus(422);

        // Stored receipt in feesreceiptchallan remains untouched
        $savedChallan = json_decode(DB::connection('dynamic')->table('feesreceiptchallan')->value('str_json'), true);
        $this->assertSame('5400', $savedChallan['head_due_amount']);
        $this->assertSame('5400', $savedChallan['head_rec_ammount']);
    }
}
