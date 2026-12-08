<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentTransportRemovalTest extends TestCase
{
    protected array $createdStudentIds = [];
    protected $originalSelectedYearCookie = null;
    protected bool $hadSelectedYearCookie = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
        $this->hadSelectedYearCookie = array_key_exists('selectedYear', $_COOKIE);
        $this->originalSelectedYearCookie = $_COOKIE['selectedYear'] ?? null;
        $_COOKIE['selectedYear'] = config('database.connections.dynamic.database');
    }

    protected function tearDown(): void
    {
        if ($this->hadSelectedYearCookie) {
            $_COOKIE['selectedYear'] = $this->originalSelectedYearCookie;
        } else {
            unset($_COOKIE['selectedYear']);
        }

        if (!empty($this->createdStudentIds)) {
            DB::connection('dynamic')->table('generate_duechartstatus')
                ->whereIn('student_id', $this->createdStudentIds)
                ->delete();
            DB::connection('dynamic')->table('student_registration')
                ->whereIn('id', $this->createdStudentIds)
                ->delete();
        }

        parent::tearDown();
    }

    private function actingAsAdmin()
    {
        $user = new class extends User {
            public function hasRole($roles, string $guard = null): bool
            {
                return true;
            }

            public function hasAnyRole(...$roles): bool
            {
                return true;
            }
        };
        $user->id = 999999;
        $user->name = 'Test Admin';
        $user->role = 'Admin';
        $user->employee_id = 999999;

        return $this->actingAs($user);
    }

    private function createStudentWithTransport(
        string $name,
        string $transportFlag = '1',
        string $driverName = 'Ganesh Ingle',
        string $startDate = '25-10-2025',
        string $endDate = '',
        bool $includeBusFeeRow = true
    ): array {
        $scholarNo = 'TT-' . rand(10000, 99999);

        $studentId = (int) DB::connection('dynamic')->table('student_registration')->insertGetId([
            'student_name' => $name,
            'scholar_no' => $scholarNo,
            'class_name' => '10',
            'section_name' => 'Aryabhatta',
            'type' => 's',
            'status' => 'r',
            'json_str' => json_encode([
                'student_name' => $name,
                'section_name' => 'Aryabhatta',
                'present_address' => 'Test Address',
                'required_school_transport' => $transportFlag,
                'driver_name' => $driverName,
                'bus_facility_start_date' => $startDate,
                'bus_facility_end_date' => $endDate,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createdStudentIds[] = $studentId;

        $accounts = ['TUITION FEES'];
        $fees = ['10000'];
        $origFees = ['10000'];
        $feesDates = ['2026-04-01'];
        $dueDates = ['2026-05-05'];
        $terms = ['1st'];

        if ($includeBusFeeRow) {
            $accounts[] = 'BUS FEES';
            $fees[] = '18000';
            $origFees[] = '18000';
            $feesDates[] = '2026-04-01';
            $dueDates[] = '2026-05-05';
            $terms[] = '1st';
        }

        $totalAmount = array_sum(array_map('floatval', $fees));
        $innerJson = json_encode([
            'fees_date' => $feesDates,
            'account_name' => $accounts,
            'fees' => $fees,
            'orig_fees' => $origFees,
            'due_date' => $dueDates,
            'term' => $terms,
        ]);

        $dueChartPayload = [
            [
                'id' => 1,
                'class_name' => '10',
                'session_name' => '2026_2027',
                'fees_type_name' => 'General',
                'cast_category' => null,
                'batch' => null,
                'json_str' => $innerJson,
                'total_above_fees' => number_format($totalAmount, 2, '.', ''),
                'referance_amount' => number_format($totalAmount, 2, '.', ''),
                'is_delete' => 0,
                'created_at' => 1,
                'updated_at' => 1,
            ],
        ];

        $dueChartId = (int) DB::connection('dynamic')->table('generate_duechartstatus')->insertGetId([
            'student_id' => $studentId,
            'class_name' => '10',
            'sectionname' => 'Aryabhatta',
            'status' => 'g',
            'amount' => $totalAmount,
            'session_name' => '2026_2027',
            'json_str' => json_encode($dueChartPayload),
            'is_rte' => '0',
            'updated_date' => now(),
        ]);

        $fullRow = DB::connection('dynamic')->table('generate_duechartstatus')->where('id', $dueChartId)->first();

        return [
            'student_id' => $studentId,
            'due_chart_id' => $dueChartId,
            'full_row_json' => json_encode([$fullRow]),
        ];
    }

    public function test_feesmasterview_renders_both_transport_removal_options()
    {
        $fixture = $this->createStudentWithTransport('View Options Student');

        $response = $this->actingAsAdmin()->get(url('feesmasterviewlist/' . $fixture['student_id']));

        $response->assertStatus(200);
        $response->assertSee('busRemovalModeStop', false);
        $response->assertSee('busRemovalModeDirect', false);
        $response->assertSee('quickDirectRemoveBusBtn', false);
        $response->assertSee('Stop Transport Facility');
        $response->assertSee('Directly Remove Bus Assignment');
    }

    public function test_stop_transport_facility_requires_stop_date_and_preserves_transport_history()
    {
        $studentStop = $this->createStudentWithTransport('Genuine Stop Student', '1', 'Ganesh Ingle', '25-10-2025', '');
        $otherStudent = $this->createStudentWithTransport('Unaffected Student', '1', 'Raja Yadav', '25-10-2025', '');

        // Missing stop date must fail validation when stopping genuine transport
        $missingDateResp = $this->actingAsAdmin()
            ->from(url('feesmasterviewlist/' . $studentStop['student_id']))
            ->post(url('edit-student-fees-structure-master'), [
                'id' => $studentStop['due_chart_id'],
                'stid' => $studentStop['student_id'],
                'fulldata' => $studentStop['full_row_json'],
                'totalFees' => '10000.00',
                'totalDiscountedFees' => '10000.00',
                'fees_date' => ['2026-04-01'],
                'account_name' => ['TUITION FEES'],
                'discounted_fees' => ['10000'],
                'fees' => ['10000'],
                'due_date' => ['2026-05-05'],
                'term' => ['1st'],
                'bus_removal_mode' => 'stop',
                'bus_driver_name' => 'Ganesh Ingle',
            ]);

        $missingDateResp->assertSessionHas('error');

        // Providing stop date succeeds and preserves transport history
        $stopResp = $this->actingAsAdmin()->post(url('edit-student-fees-structure-master'), [
            'id' => $studentStop['due_chart_id'],
            'stid' => $studentStop['student_id'],
            'fulldata' => $studentStop['full_row_json'],
            'totalFees' => '10000.00',
            'totalDiscountedFees' => '10000.00',
            'fees_date' => ['2026-04-01'],
            'account_name' => ['TUITION FEES'],
            'discounted_fees' => ['10000'],
            'fees' => ['10000'],
            'due_date' => ['2026-05-05'],
            'term' => ['1st'],
            'bus_removal_mode' => 'stop',
            'bus_facility_end_date' => '2026-12-08',
            'bus_driver_name' => 'Ganesh Ingle',
        ]);

        $stopResp->assertRedirect(route('feesmasterviewlist', $studentStop['student_id']));

        $updatedJson = json_decode(
            DB::connection('dynamic')->table('student_registration')->where('id', $studentStop['student_id'])->value('json_str'),
            true
        );

        $this->assertSame('0', $updatedJson['required_school_transport']);
        $this->assertSame('25-10-2025', $updatedJson['bus_facility_start_date']);
        $this->assertSame('08-12-2026', $updatedJson['bus_facility_end_date']);
        $this->assertSame('Ganesh Ingle', $updatedJson['driver_name']);

        // Other student must remain completely untouched
        $otherJson = json_decode(
            DB::connection('dynamic')->table('student_registration')->where('id', $otherStudent['student_id'])->value('json_str'),
            true
        );
        $this->assertSame('1', $otherJson['required_school_transport']);
        $this->assertSame('Raja Yadav', $otherJson['driver_name']);
    }

    public function test_direct_remove_clears_assignment_without_driver_or_stop_date_or_discontinuation_record()
    {
        $mistakeStudent = $this->createStudentWithTransport('Mistake Bus Student', '1', 'Ganesh Ingle', '25-10-2025', '');
        $otherStudent = $this->createStudentWithTransport('Other Active Bus Student', '1', 'Raja Yadav', '25-10-2025', '');

        // Direct remove without bus_driver_name and without bus_facility_end_date; also verify BUS FEES stripped server-side
        $resp = $this->actingAsAdmin()->post(url('edit-student-fees-structure-master'), [
            'id' => $mistakeStudent['due_chart_id'],
            'stid' => $mistakeStudent['student_id'],
            'fulldata' => $mistakeStudent['full_row_json'],
            'totalFees' => '28000.00',
            'totalDiscountedFees' => '28000.00',
            'fees_date' => ['2026-04-01', '2026-04-01'],
            'account_name' => ['TUITION FEES', 'BUS FEES'],
            'discounted_fees' => ['10000', '18000'],
            'fees' => ['10000', '18000'],
            'due_date' => ['2026-05-05', '2026-05-05'],
            'term' => ['1st', '1st'],
            'bus_removal_mode' => 'direct_remove',
        ]);

        $resp->assertRedirect(route('feesmasterviewlist', $mistakeStudent['student_id']));

        $updatedJson = json_decode(
            DB::connection('dynamic')->table('student_registration')->where('id', $mistakeStudent['student_id'])->value('json_str'),
            true
        );

        $this->assertSame('', $updatedJson['required_school_transport']);
        $this->assertSame('', $updatedJson['driver_name']);
        $this->assertSame('', $updatedJson['bus_facility_start_date']);
        $this->assertSame('', $updatedJson['bus_facility_end_date']);

        $dueChartRow = DB::connection('dynamic')->table('generate_duechartstatus')->where('student_id', $mistakeStudent['student_id'])->first();
        $this->assertEquals(10000.0, (float) $dueChartRow->amount);
        $decodedChart = json_decode($dueChartRow->json_str, true);
        $decodedInner = json_decode($decodedChart[0]['json_str'], true);
        $this->assertSame(['TUITION FEES'], $decodedInner['account_name']);

        // Other student unaffected
        $otherJson = json_decode(
            DB::connection('dynamic')->table('student_registration')->where('id', $otherStudent['student_id'])->value('json_str'),
            true
        );
        $this->assertSame('1', $otherJson['required_school_transport']);
        $this->assertSame('Raja Yadav', $otherJson['driver_name']);
    }

    public function test_updating_fees_on_already_stopped_student_preserves_existing_stop_date_and_driver()
    {
        $stoppedStudent = $this->createStudentWithTransport('Already Stopped Student', '0', 'Ganesh Ingle', '25-10-2025', '12-09-2024', false);

        $resp = $this->actingAsAdmin()->post(url('edit-student-fees-structure-master'), [
            'id' => $stoppedStudent['due_chart_id'],
            'stid' => $stoppedStudent['student_id'],
            'fulldata' => $stoppedStudent['full_row_json'],
            'totalFees' => '10000.00',
            'totalDiscountedFees' => '10000.00',
            'fees_date' => ['2026-04-01'],
            'account_name' => ['TUITION FEES'],
            'discounted_fees' => ['10000'],
            'fees' => ['10000'],
            'due_date' => ['2026-05-05'],
            'term' => ['1st'],
            'bus_removal_mode' => 'stop',
        ]);

        $resp->assertRedirect(route('feesmasterviewlist', $stoppedStudent['student_id']));

        $updatedJson = json_decode(
            DB::connection('dynamic')->table('student_registration')->where('id', $stoppedStudent['student_id'])->value('json_str'),
            true
        );

        $this->assertSame('0', $updatedJson['required_school_transport']);
        $this->assertSame('Ganesh Ingle', $updatedJson['driver_name']);
        $this->assertSame('25-10-2025', $updatedJson['bus_facility_start_date']);
        $this->assertSame('12-09-2024', $updatedJson['bus_facility_end_date']);
    }

    public function test_reapplying_bus_after_direct_removal_preserves_all_fee_rows_and_populates_fees_date()
    {
        $student = $this->createStudentWithTransport('Reapply Bus Student', '1', 'Ganesh Ingle', '25-10-2025', '');

        // Step 1: Direct Remove Bus
        $this->actingAsAdmin()->post(url('edit-student-fees-structure-master'), [
            'id' => $student['due_chart_id'],
            'stid' => $student['student_id'],
            'fulldata' => $student['full_row_json'],
            'totalFees' => '10000.00',
            'totalDiscountedFees' => '10000.00',
            'fees_date' => ['2026-04-01'],
            'account_name' => ['TUITION FEES'],
            'discounted_fees' => ['10000'],
            'fees' => ['10000'],
            'due_date' => ['2026-05-05'],
            'term' => ['1st'],
            'bus_removal_mode' => 'direct_remove',
        ])->assertRedirect(route('feesmasterviewlist', $student['student_id']));

        $afterRemovalRow = DB::connection('dynamic')->table('generate_duechartstatus')->where('id', $student['due_chart_id'])->first();

        // Step 2: Re-apply bus (even if fees_date for BUS FEES arrived blank before start date sync, backend backfills it cleanly)
        $reapplyResp = $this->actingAsAdmin()->post(url('edit-student-fees-structure-master'), [
            'id' => $student['due_chart_id'],
            'stid' => $student['student_id'],
            'fulldata' => json_encode([$afterRemovalRow]),
            'totalFees' => '28000.00',
            'totalDiscountedFees' => '28000.00',
            'fees_date' => ['2026-04-01', null],
            'account_name' => ['TUITION FEES', 'BUS FEES'],
            'discounted_fees' => ['10000', '18000'],
            'fees' => ['10000', '18000'],
            'due_date' => ['2026-05-05', '2026-05-05'],
            'term' => ['1st', '1st'],
            'is_bus_facility' => '1',
            'busFeesSelect' => '18000',
            'bus_facility_start_date' => '2026-12-08',
            'bus_driver_name' => 'Raja Yadav',
        ]);

        $reapplyResp->assertRedirect(route('feesmasterviewlist', $student['student_id']));

        $updatedDueChart = DB::connection('dynamic')->table('generate_duechartstatus')->where('id', $student['due_chart_id'])->first();
        $decodedChart = json_decode($updatedDueChart->json_str, true);
        $decodedInner = json_decode($decodedChart[0]['json_str'], true);

        $this->assertSame(['TUITION FEES', 'BUS FEES'], $decodedInner['account_name']);
        $this->assertSame(['2026-04-01', '2026-12-08'], $decodedInner['fees_date']);
        $this->assertNotContains(null, $decodedInner['fees_date']);

        $viewResp = $this->actingAsAdmin()->get(url('feesmasterviewlist/' . $student['student_id']));
        $viewResp->assertStatus(200);
        $viewResp->assertSee('busFeesDateValueForRow', false);
    }
}
