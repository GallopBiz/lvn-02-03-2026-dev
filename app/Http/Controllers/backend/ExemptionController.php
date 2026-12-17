<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;

class ExemptionController extends Controller
{
    public function exemptionList()
    {
		$query = DB::table('student_fees_exempted as sfe')
			->join('student_registration as sr', 'sfe.scholar_no', '=', 'sr.scholar_no')
			->join('generate_duechartstatus as gds', 'sr.id', '=', 'gds.student_id')
			->where('sfe.exempt_per', '!=', 0)
			->select(
				'sfe.*',
				'sr.student_name as student_name',
				'sr.id as student_reg_id',
				'sr.json_str as student_json',
				'gds.json_str'
			);


		$scholar_no = request('scholar_no');
		if ($scholar_no) {
			$query->where('sfe.scholar_no', 'like', "%$scholar_no%");
		}

		$student_name = request('student_name');
		if ($student_name) {
			$query->where('sr.student_name', 'like', "%$student_name%");
		}

		$allExemptions = $query->get();

		$results = [];
		foreach ($allExemptions as $row) {
			$json = json_decode($row->json_str, true);
			if (!is_array($json) || !isset($json[0]['json_str'])) {
				continue;
			}
			$data = json_decode($json[0]['json_str'], true);

			$studentJson = json_decode($row->student_json, true);
			$className = $studentJson['classname'] ?? '';
			$section = $studentJson['section_name'] ?? '';

			$discountTotal = 0;
			$account_name = $data['account_name'] ?? [];
			$discount_fees = $data['fees'] ?? [];
			$fees = $data['fees'] ?? [];
			$totalFees = 0;
			$totalDiscountedFees = 0;

			if (isset($data['orig_fees'])) {
				$fees = $data['orig_fees'];
			}

			foreach ($account_name as $index => $accountName) {
				if (isset($fees[$index], $discount_fees[$index]) && trim($accountName) === trim($row->head_name)) {
					$discountTotal += $fees[$index] - $discount_fees[$index];
				}
				$totalFees += $fees[$index] ?? 0;
				$totalDiscountedFees += $discount_fees[$index] ?? 0;
			}

			$results[] = [
				'student_id' => $row->student_id,
				'student_reg_id' => $row->student_reg_id,
				'student_name' => $row->student_name,
				'scholar_no' => $row->scholar_no,
				'head_name' => $row->head_name,
				'exempt_per' => $row->exempt_per,
				'lum' => $row->lum,
				'lssm' => $row->lssm,
				'lunch' => $row->lunch,
				'staff' => $row->staff,
				'sibling' => $row->sibling,
				'last_year_lssm' => $row->last_year_lssm,
				'total_discount_amount' => $discountTotal,
				'total_fees'    => $totalFees,
				'total_fees_after_discount' => $totalDiscountedFees,
				'class_name' => $className,
				'section' => $section,
			];
		}

		$results = array_merge($results, $this->buildCentralAdjustmentReportRows($scholar_no, $student_name, $results));

		// Manual pagination after processing
		$page = request()->get('page', 1);
		$perPage = 20;
		$offset = ($page - 1) * $perPage;
		$paginatedResults = new \Illuminate\Pagination\LengthAwarePaginator(
			array_slice($results, $offset, $perPage),
			count($results),
			$perPage,
			$page,
			['path' => request()->url(), 'query' => request()->query()]
		);
		return view('backend.exemptions.index', [
			'exempted_students' => $paginatedResults,
			'scholar_no' => $scholar_no,
			'student_name' => $student_name
		]);
    }

    public function exportExemptionCSV()
	{
		$exemptions = DB::table('student_fees_exempted as sfe')
			->join('student_registration as sr', 'sfe.scholar_no', '=', 'sr.scholar_no')
			->join('generate_duechartstatus as gds', 'sr.id', '=', 'gds.student_id')
			->where('sfe.exempt_per', '!=', 0)
			->select('sfe.*', 'sr.student_name', 'sr.json_str', 'sr.id as student_reg_id', 'gds.json_str as due_json')
			->get();

		$results = [];

		foreach ($exemptions as $row) {
			$studentJson = json_decode($row->json_str, true);
			$class = $studentJson['classname'] ?? 'N/A';
			$section = $studentJson['section_name'] ?? 'N/A';

			$dueJson = json_decode($row->due_json, true);
			$data = json_decode($dueJson[0]['json_str'] ?? '{}', true);

			$discountTotal = 0;
			$account_name = $data['account_name'] ?? [];
			$discount_fees = $data['fees'] ?? [];
			$fees = $data['orig_fees'] ?? $data['fees'] ?? [];

			$totalFees = 0;
			$totalDiscountedFees = 0;

			foreach ($account_name as $index => $accountName) {
				if (trim($accountName) === trim($row->head_name)) {
					$discountTotal += $fees[$index] - $discount_fees[$index];
				}
				$totalFees += $fees[$index];
				$totalDiscountedFees += $discount_fees[$index];
			}

			if ($discountTotal <= 0) continue;

			$types = [];
			if ($row->lum) $types[] = 'Lum';
			if ($row->lssm) $types[] = 'LSSM';
			if ($row->lunch) $types[] = 'Lunch';
			if ($row->staff) $types[] = 'Staff';
			if ($row->sibling) $types[] = 'Sibling';
			if ($row->last_year_lssm) $types[] = 'Last Year LSSM';

			$results[] = [
				'Scholar No' => $row->scholar_no,
				'Student Name' => $row->student_name,
				'Class' => $class,
				'Section' => $section,
				'Head' => $row->head_name,
				'Exempt %' => $row->exempt_per,
				'Discount Type' => implode(', ', $types),
				'Total Fees' => number_format($totalFees, 2),
				'Discount Amount' => number_format($discountTotal, 2),
				'After Discount' => number_format($totalDiscountedFees, 2),
			];
		}

		foreach ($this->buildCentralAdjustmentReportRows(null, null, []) as $adjRow) {
			$results[] = [
				'Scholar No' => $adjRow['scholar_no'],
				'Student Name' => $adjRow['student_name'],
				'Class' => $adjRow['class_name'],
				'Section' => $adjRow['section'],
				'Head' => $adjRow['head_name'],
				'Exempt %' => $adjRow['exempt_per'],
				'Discount Type' => $adjRow['custom_types'] ?? 'Custom Discount',
				'Total Fees' => number_format($adjRow['total_fees'], 2),
				'Discount Amount' => number_format($adjRow['total_discount_amount'], 2),
				'After Discount' => number_format($adjRow['total_fees_after_discount'], 2),
			];
		}

		// Set headers and stream CSV
		$headers = [
			"Content-type" => "text/csv",
			"Content-Disposition" => "attachment; filename=exemption_report.csv",
			"Pragma" => "no-cache",
			"Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
			"Expires" => "0"
		];

		$callback = function () use ($results) {
			$handle = fopen('php://output', 'w');
			if (!empty($results)) {
				fputcsv($handle, array_keys($results[0]));
				foreach ($results as $row) {
					fputcsv($handle, $row);
				}
			} else {
				fputcsv($handle, ['No data found']);
			}
			fclose($handle);
		};

		return Response::stream($callback, 200, $headers);
	}

	/**
	 * Include students with active centralized discounts/adjustments in Exemption Report safely.
	 *
	 * @param  array<int, array<string, mixed>>  $existingRows
	 * @return array<int, array<string, mixed>>
	 */
	private function buildCentralAdjustmentReportRows(?string $scholarNo, ?string $studentName, array $existingRows): array
	{
		try {
			$conn = config('database.connections.dynamic.database') ? 'dynamic' : config('database.default');
			if (!\Illuminate\Support\Facades\Schema::connection($conn)->hasTable('student_fee_adjustments')) {
				return [];
			}

			$query = DB::connection($conn)->table('student_fee_adjustments as sfa')
				->join('student_registration as sr', 'sfa.student_id', '=', 'sr.id')
				->where('sfa.status', 'active')
				->where('sfa.computed_adjustment_amount', '<', 0)
				->select(
					'sfa.student_id',
					'sfa.head_name',
					'sfa.calculation_mode',
					'sfa.input_value',
					'sfa.computed_adjustment_amount',
					'sfa.reason',
					'sr.scholar_no',
					'sr.student_name',
					'sr.class_name',
					'sr.section_name',
					'sr.json_str as student_json'
				);

			if ($scholarNo) {
				$query->where('sr.scholar_no', 'like', "%{$scholarNo}%");
			}
			if ($studentName) {
				$query->where('sr.student_name', 'like', "%{$studentName}%");
			}

			$rows = $query->get();
			if ($rows->isEmpty()) {
				return [];
			}

			$service = app(\App\Services\Fees\StudentFeeAdjustmentService::class);
			$grouped = $rows->groupBy('student_id');
			$out = [];

			foreach ($grouped as $sid => $items) {
				$first = $items->first();
				$studentJson = json_decode((string) ($first->student_json ?? ''), true) ?: [];
				$summary = $service->getStudentAdjustmentSummary((int) $sid, null, $conn);

				$heads = $items->pluck('head_name')->unique()->implode(', ');
				$labels = $items->pluck('reason')->unique()->implode('; ');
				$discountTotal = abs((float) $items->sum('computed_adjustment_amount'));

				$out[] = [
					'student_id' => (int) $sid,
					'student_reg_id' => (int) $sid,
					'student_name' => $first->student_name,
					'scholar_no' => $first->scholar_no,
					'head_name' => $heads,
					'exempt_per' => '-',
					'lum' => 0,
					'lssm' => 0,
					'lunch' => 0,
					'staff' => 0,
					'sibling' => 0,
					'last_year_lssm' => 0,
					'custom_types' => $labels,
					'total_discount_amount' => $discountTotal,
					'total_fees' => (float) ($summary['totals']['total_base'] ?? 0),
					'total_fees_after_discount' => (float) ($summary['totals']['total_net'] ?? 0),
					'class_name' => $first->class_name ?: ($studentJson['classname'] ?? ''),
					'section' => $first->section_name ?: ($studentJson['section_name'] ?? ''),
				];
			}

			return $out;
		} catch (\Throwable $e) {
			return [];
		}
	}

}
