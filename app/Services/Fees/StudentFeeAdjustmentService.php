<?php

namespace App\Services\Fees;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentFeeAdjustmentService
{
    /**
     * Per-request cache of verified DB schemas.
     *
     * @var array<string, bool>
     */
    private static array $ensuredConnections = [];

    public const CATEGORIES = [
        'custom_discount' => 'Custom Component Discount',
        'special_concession' => 'Special Concession / Scholarship',
        'facility_join' => 'Mid-Session Facility Join (Prorated)',
        'facility_discontinuation' => 'Mid-Session Facility Discontinuation',
        'component_adjustment' => 'Partial Component Adjustment',
    ];

    public const MODES = [
        'fixed' => 'Fixed Amount (₹)',
        'percentage' => 'Percentage (%)',
        'prorated_period' => 'Usage Period Proration',
    ];

    /**
     * Ensure adjustment tables exist on the target connection (multi-DB safe).
     */
    public function ensureTablesExist(string $conn = 'dynamic'): void
    {
        $dbName = (string) config("database.connections.{$conn}.database", $conn);
        $cacheKey = $conn . ':' . $dbName;

        if ($dbName !== ':memory:' && !empty(self::$ensuredConnections[$cacheKey])) {
            return;
        }

        if (!Schema::connection($conn)->hasTable('student_fee_adjustments')) {
            Schema::connection($conn)->create('student_fee_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_id')->index();
                $table->unsignedBigInteger('discount_master_id')->nullable()->index();
                $table->string('scholar_no', 64)->nullable()->index();
                $table->string('session_name', 32)->index();
                $table->string('head_name', 500);
                $table->string('term_str', 20)->default('ALL');
                $table->string('adjustment_category', 40);
                $table->string('calculation_mode', 30);
                $table->decimal('input_value', 10, 2)->default(0);
                $table->date('facility_start_date')->nullable();
                $table->date('facility_end_date')->nullable();
                $table->decimal('total_units', 6, 2)->nullable();
                $table->decimal('billable_units', 6, 2)->nullable();
                $table->decimal('base_amount', 10, 2)->default(0);
                $table->decimal('computed_adjustment_amount', 10, 2)->default(0);
                $table->string('reason', 500);
                $table->string('reference_code', 100)->nullable();
                $table->string('status', 20)->default('active')->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoked_by_name', 120)->nullable();
                $table->string('revoked_reason', 500)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::connection($conn)->hasTable('student_fee_adjustment_logs')) {
            Schema::connection($conn)->create('student_fee_adjustment_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('adjustment_id')->index();
                $table->unsignedBigInteger('student_id')->index();
                $table->string('action', 30);
                $table->text('before_payload')->nullable();
                $table->text('after_payload')->nullable();
                $table->string('remarks', 500)->nullable();
                $table->unsignedBigInteger('acted_by')->nullable();
                $table->string('acted_by_name', 120)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::connection($conn)->hasColumn('student_fee_adjustments', 'discount_master_id')) {
            Schema::connection($conn)->table('student_fee_adjustments', function (Blueprint $table) {
                $table->unsignedBigInteger('discount_master_id')->nullable()->index();
            });
        }

        if (!Schema::connection($conn)->hasTable('fee_discount_masters')) {
            Schema::connection($conn)->create('fee_discount_masters', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('code', 80)->nullable()->index();
                $table->string('head_name', 500);
                $table->string('term_str', 20)->default('ALL');
                $table->string('adjustment_category', 40)->default('custom_discount');
                $table->string('calculation_mode', 30)->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->string('description', 500)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->integer('display_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
            });
        }

        if (DB::connection($conn)->getDriverName() === 'mysql') {
            try {
                DB::connection($conn)->statement('ALTER TABLE `student_fee_adjustments` MODIFY `head_name` VARCHAR(500) NOT NULL');
                DB::connection($conn)->statement('ALTER TABLE `fee_discount_masters` MODIFY `head_name` VARCHAR(500) NOT NULL');
            } catch (\Throwable $e) {
                // Ignore if already widened or insufficient privilege
            }
        }

        self::$ensuredConnections[$cacheKey] = true;
    }

    /**
     * Fast-path guard: never touch existing behavior if table does not exist or student has zero active adjustments.
     */
    public function hasActiveAdjustments(int $studentId, string $conn = 'dynamic'): bool
    {
        if ($studentId <= 0) {
            return false;
        }

        try {
            if (!Schema::connection($conn)->hasTable('student_fee_adjustments')) {
                return false;
            }

            return DB::connection($conn)
                ->table('student_fee_adjustments')
                ->where('student_id', $studentId)
                ->where('status', 'active')
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getActiveAdjustments(int $studentId, string $conn = 'dynamic'): Collection
    {
        if (!$this->hasActiveAdjustments($studentId, $conn)) {
            return collect();
        }

        return DB::connection($conn)
            ->table('student_fee_adjustments')
            ->where('student_id', $studentId)
            ->where('status', 'active')
            ->orderBy('id')
            ->get();
    }

    public function normalizeHeadName(?string $head): string
    {
        return strtoupper(trim((string) $head));
    }

    /**
     * Parse comma-separated or array of head names into unique uppercase array.
     *
     * @param  string|array<int, string>|null  $heads
     * @return array<int, string>
     */
    public function parseHeadNames(string|array|null $heads): array
    {
        $rawList = is_array($heads) ? $heads : explode(',', (string) $heads);
        $normalized = [];

        foreach ($rawList as $item) {
            $norm = $this->normalizeHeadName((string) $item);
            if ($norm === '') {
                continue;
            }
            if ($norm === 'ALL') {
                return ['ALL'];
            }
            $normalized[$norm] = $norm;
        }

        return array_values($normalized);
    }

    /**
     * @param  string|array<int, string>|null  $heads
     */
    public function formatHeadNames(string|array|null $heads): string
    {
        $parsed = $this->parseHeadNames($heads);
        return implode(', ', $parsed);
    }

    public function normalizeTerm(?string $term): string
    {
        $raw = trim((string) $term);
        if ($raw === '' || strcasecmp($raw, 'ALL') === 0) {
            return 'ALL';
        }

        $digits = preg_replace('/[^0-9]/', '', $raw);
        return match ($digits) {
            '1' => '1st',
            '2' => '2nd',
            '3' => '3rd',
            '4' => '4th',
            default => $raw,
        };
    }

    public function resolveSessionName(?string $sessionName = null, string $conn = 'dynamic'): string
    {
        if (!empty($sessionName)) {
            return str_replace('-', '_', trim($sessionName));
        }

        $dbName = (string) config("database.connections.{$conn}.database", '');
        if (preg_match('/^\d{4}_\d{4}$/', $dbName)) {
            return $dbName;
        }

        $now = Carbon::now();
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;
        return $startYear . '_' . ($startYear + 1);
    }

    /**
     * Resolve Apr 1 - Mar 31 boundaries for the academic session.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveAcademicYearBounds(?string $sessionName = null, string $conn = 'dynamic'): array
    {
        $resolved = $this->resolveSessionName($sessionName, $conn);
        if (preg_match('/^(\d{4})_(\d{4})$/', $resolved, $m)) {
            return [
                Carbon::create((int) $m[1], 4, 1)->startOfDay(),
                Carbon::create((int) $m[2], 3, 31)->endOfDay(),
            ];
        }

        $now = Carbon::now();
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;
        return [
            Carbon::create($startYear, 4, 1)->startOfDay(),
            Carbon::create($startYear + 1, 3, 31)->endOfDay(),
        ];
    }

    /**
     * Calculate prorated facility charges based on inclusive active months within the session.
     *
     * @return array<string, mixed>
     */
    public function calculateProratedPeriod(
        float $baseAmount,
        ?string $startDate,
        ?string $endDate,
        ?string $sessionName = null,
        float $totalUnits = 12.0,
        ?float $overrideBillableUnits = null,
        string $conn = 'dynamic'
    ): array {
        [$sessionStart, $sessionEnd] = $this->resolveAcademicYearBounds($sessionName, $conn);
        $totalUnits = $totalUnits > 0 ? $totalUnits : 12.0;

        $effStart = !empty($startDate) ? Carbon::parse($startDate)->startOfMonth() : $sessionStart->copy()->startOfMonth();
        $effEnd = !empty($endDate) ? Carbon::parse($endDate)->startOfMonth() : $sessionEnd->copy()->startOfMonth();

        if ($effStart->lt($sessionStart->copy()->startOfMonth())) {
            $effStart = $sessionStart->copy()->startOfMonth();
        }
        if ($effEnd->gt($sessionEnd->copy()->startOfMonth())) {
            $effEnd = $sessionEnd->copy()->startOfMonth();
        }

        if ($overrideBillableUnits !== null && $overrideBillableUnits >= 0) {
            $billableUnits = min($totalUnits, max(0.0, round($overrideBillableUnits, 2)));
        } elseif ($effEnd->lt($effStart)) {
            $billableUnits = 0.0;
        } else {
            $months = (($effEnd->year - $effStart->year) * 12) + ($effEnd->month - $effStart->month) + 1;
            $billableUnits = min($totalUnits, max(0.0, (float) $months));
        }

        $proratedPayable = $totalUnits > 0 ? round($baseAmount * ($billableUnits / $totalUnits), 2) : 0.0;
        $waivedAmount = round(max(0.0, $baseAmount - $proratedPayable), 2);

        return [
            'session_start' => $sessionStart->toDateString(),
            'session_end' => $sessionEnd->toDateString(),
            'effective_start' => $effStart->toDateString(),
            'effective_end' => $effEnd->toDateString(),
            'total_units' => round($totalUnits, 2),
            'billable_units' => round($billableUnits, 2),
            'base_amount' => round($baseAmount, 2),
            'prorated_payable' => $proratedPayable,
            'waived_amount' => $waivedAmount,
        ];
    }

    /**
     * Non-destructive read overlay for a decoded generate_duechartstatus sub-JSON array.
     * Returns the input array untouched when no active adjustments exist for the student.
     *
     * @param  array<string, mixed>  $structure
     * @param  array<string, float>  $paidByHeadTerm  Optional map keyed by HEAD__TERM => paid float
     * @return array<string, mixed>
     */
    public function applyToStructureArray(
        int $studentId,
        array $structure,
        string $conn = 'dynamic',
        array $paidByHeadTerm = []
    ): array {
        $adjustments = $this->getActiveAdjustments($studentId, $conn);
        if ($adjustments->isEmpty()) {
            return $structure;
        }

        return $this->applyAdjustmentCollectionToStructure($structure, $adjustments, $paidByHeadTerm);
    }

    /**
     * Core non-destructive overlay engine applying a collection of adjustments onto a due-chart sub-JSON array.
     *
     * @param  array<string, mixed>  $structure
     * @param  array<string, float>  $paidByHeadTerm
     * @return array<string, mixed>
     */
    private function applyAdjustmentCollectionToStructure(
        array $structure,
        Collection $adjustments,
        array $paidByHeadTerm = []
    ): array {
        if ($adjustments->isEmpty()) {
            return $structure;
        }

        $accounts = array_values($structure['account_name'] ?? []);
        $fees = array_values($structure['fees'] ?? []);
        $feesDates = array_values($structure['fees_date'] ?? []);
        $dueDates = array_values($structure['due_date'] ?? []);
        $terms = array_values($structure['term'] ?? []);
        $origFees = array_values($structure['orig_fees'] ?? $fees);

        $preAdjFees = [];
        $adjDeltas = [];
        $adjNotes = [];

        foreach ($fees as $idx => $feeVal) {
            $numFee = (float) $feeVal;
            $fees[$idx] = $numFee;
            $preAdjFees[$idx] = $numFee;
            $adjDeltas[$idx] = 0.0;
            $adjNotes[$idx] = [];
        }

        foreach ($adjustments as $adj) {
            $targetHeads = $this->parseHeadNames($adj->head_name);
            $isAllHeads = in_array('ALL', $targetHeads, true);
            $targetHead = $targetHeads[0] ?? '';
            $targetTerm = $this->normalizeTerm($adj->term_str);
            $category = (string) $adj->adjustment_category;
            $mode = (string) $adj->calculation_mode;
            $deltaAmount = (float) $adj->computed_adjustment_amount;
            $inputVal = (float) $adj->input_value;
            $label = $this->formatAdjustmentBadge($adj);

            $matchedIndexes = [];
            foreach ($accounts as $idx => $accName) {
                if (!$isAllHeads && !in_array($this->normalizeHeadName($accName), $targetHeads, true)) {
                    continue;
                }
                $rowTerm = $this->normalizeTerm($terms[$idx] ?? '');
                if ($targetTerm === 'ALL' || $rowTerm === $targetTerm) {
                    $matchedIndexes[] = $idx;
                }
            }

            // Mid-session facility join where the head does not exist yet in generate_duechartstatus
            if (empty($matchedIndexes) && $deltaAmount > 0 && in_array($category, ['facility_join', 'component_adjustment'], true)) {
                $newIdx = count($accounts);
                $defaultDate = !empty($adj->facility_start_date)
                    ? Carbon::parse($adj->facility_start_date)->format('d-m-Y')
                    : ($feesDates[0] ?? date('d-m-Y'));
                $defaultDue = $dueDates[0] ?? $defaultDate;

                $accounts[$newIdx] = $targetHead;
                $fees[$newIdx] = round($deltaAmount, 2);
                $origFees[$newIdx] = (float) ($adj->base_amount > 0 ? $adj->base_amount : $deltaAmount);
                $feesDates[$newIdx] = $defaultDate;
                $dueDates[$newIdx] = $defaultDue;
                $terms[$newIdx] = $targetTerm === 'ALL' ? '1st' : $targetTerm;
                $preAdjFees[$newIdx] = 0.0;
                $adjDeltas[$newIdx] = round($deltaAmount, 2);
                $adjNotes[$newIdx] = [$label];
                continue;
            }

            if (empty($matchedIndexes)) {
                continue;
            }

            if ($mode === 'percentage') {
                foreach ($matchedIndexes as $idx) {
                    $currentFee = (float) $fees[$idx];
                    $sign = $deltaAmount > 0 ? 1.0 : -1.0;
                    $rowDelta = round($currentFee * ($inputVal / 100.0) * $sign, 2);
                    $newFee = max(0.0, round($currentFee + $rowDelta, 2));
                    $actualDelta = round($newFee - $currentFee, 2);

                    $fees[$idx] = $newFee;
                    $adjDeltas[$idx] = round(($adjDeltas[$idx] ?? 0.0) + $actualDelta, 2);
                    $adjNotes[$idx][] = $label;
                }
                continue;
            }

            // Fixed or Prorated Period
            if (count($matchedIndexes) === 1 || $deltaAmount >= 0) {
                $targetIdx = $matchedIndexes[0];
                $currentFee = (float) $fees[$targetIdx];
                $newFee = max(0.0, round($currentFee + $deltaAmount, 2));
                $actualDelta = round($newFee - $currentFee, 2);

                $fees[$targetIdx] = $newFee;
                $adjDeltas[$targetIdx] = round(($adjDeltas[$targetIdx] ?? 0.0) + $actualDelta, 2);
                $adjNotes[$targetIdx][] = $label;
                continue;
            }

            // Multiple terms matched for an ALL-term fixed/prorated reduction:
            // Prioritize terms with remaining unpaid balance first so paid installments stay intact.
            $remainingDiscount = abs($deltaAmount);
            $orderedIndexes = $this->orderIndexesUnpaidFirst($matchedIndexes, $accounts, $terms, $fees, $paidByHeadTerm);

            foreach ($orderedIndexes as $idx) {
                if ($remainingDiscount <= 0.0001) {
                    break;
                }
                $currentFee = (float) $fees[$idx];
                if ($currentFee <= 0) {
                    continue;
                }

                $rowKey = $this->normalizeHeadName($accounts[$idx] ?? '') . '__' . $this->normalizeTerm($terms[$idx] ?? '');
                $alreadyPaid = (float) ($paidByHeadTerm[$rowKey] ?? 0.0);
                $maxSafeReduction = max(0.0, $currentFee - $alreadyPaid);
                $take = min($remainingDiscount, $maxSafeReduction > 0 ? $maxSafeReduction : $currentFee);

                if ($take <= 0) {
                    continue;
                }

                $fees[$idx] = round($currentFee - $take, 2);
                $adjDeltas[$idx] = round(($adjDeltas[$idx] ?? 0.0) - $take, 2);
                $adjNotes[$idx][] = $label;
                $remainingDiscount = round($remainingDiscount - $take, 2);
            }

            // Second pass if some reduction still remains across already-paid rows (e.g. discontinuation refund credit)
            if ($remainingDiscount > 0.0001) {
                foreach ($orderedIndexes as $idx) {
                    if ($remainingDiscount <= 0.0001) {
                        break;
                    }
                    $currentFee = (float) $fees[$idx];
                    if ($currentFee <= 0) {
                        continue;
                    }
                    $take = min($remainingDiscount, $currentFee);
                    $fees[$idx] = round($currentFee - $take, 2);
                    $adjDeltas[$idx] = round(($adjDeltas[$idx] ?? 0.0) - $take, 2);
                    if (!in_array($label, $adjNotes[$idx], true)) {
                        $adjNotes[$idx][] = $label;
                    }
                    $remainingDiscount = round($remainingDiscount - $take, 2);
                }
            }
        }

        // Format fees back to clean numeric strings compatible with existing Blade/JS consumers
        foreach ($fees as $idx => $val) {
            $rounded = round((float) $val, 2);
            $fees[$idx] = fmod($rounded, 1.0) === 0.0 ? (string) (int) $rounded : number_format($rounded, 2, '.', '');
        }

        $structure['account_name'] = $accounts;
        $structure['fees'] = $fees;
        $structure['orig_fees'] = $origFees;
        $structure['fees_date'] = $feesDates;
        $structure['due_date'] = $dueDates;
        $structure['term'] = $terms;
        $structure['_pre_adjustment_fees'] = $preAdjFees;
        $structure['_adjustment_delta'] = $adjDeltas;
        $structure['_adjustment_notes'] = $adjNotes;

        return $structure;
    }

    /**
     * Collect paid amounts keyed by UPPER_HEAD__TERM from active feesreceiptchallan rows.
     *
     * @return array<string, float>
     */
    public function getPaidMapByHeadTerm(int $studentId, string $conn = 'dynamic'): array
    {
        $paidMap = [];

        $challans = DB::connection($conn)
            ->table('feesreceiptchallan')
            ->select('str_json')
            ->where('student_id', $studentId)
            ->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            })
            ->get();

        foreach ($challans as $row) {
            $json = json_decode((string) ($row->str_json ?? ''), true);
            if (!is_array($json) || empty($json['head_name'])) {
                continue;
            }
            $heads = explode(',', (string) ($json['head_name'] ?? ''));
            $recs = explode(',', (string) ($json['head_rec_ammount'] ?? ''));
            $terms = explode(',', (string) ($json['term_str'] ?? ''));

            foreach ($heads as $i => $h) {
                $key = $this->normalizeHeadName($h) . '__' . $this->normalizeTerm($terms[$i] ?? '');
                $amt = (float) ($recs[$i] ?? 0);
                if (!isset($paidMap[$key])) {
                    $paidMap[$key] = 0.0;
                }
                $paidMap[$key] += $amt;
            }
        }

        return $paidMap;
    }

    /**
     * Build complete component-wise summary, active/historical adjustments, and audit logs for a student.
     *
     * @return array<string, mixed>
     */
    public function getStudentAdjustmentSummary(int $studentId, ?string $sessionName = null, string $conn = 'dynamic'): array
    {
        $student = DB::connection($conn)->table('student_registration')->where('id', $studentId)->first();
        if (!$student) {
            return [
                'student' => null,
                'rows' => [],
                'totals' => [
                    'total_base' => 0,
                    'total_adjustment_delta' => 0,
                    'total_net' => 0,
                    'total_paid' => 0,
                    'total_remaining' => 0,
                    'total_refundable_credit' => 0,
                ],
                'adjustments' => collect(),
                'logs' => collect(),
                'available_heads' => [],
                'class_head_defaults' => [],
            ];
        }

        $dueRow = DB::connection($conn)
            ->table('generate_duechartstatus')
            ->where('student_id', $studentId)
            ->orderByDesc('id')
            ->first();

        $rawSubJson = [];
        if ($dueRow && !empty($dueRow->json_str)) {
            $outer = json_decode($dueRow->json_str, true);
            if (!empty($outer[0]['json_str'])) {
                $rawSubJson = json_decode($outer[0]['json_str'], true) ?: [];
            } elseif (is_array($outer) && isset($outer['account_name'])) {
                $rawSubJson = $outer;
            }
        }

        $paidMap = $this->getPaidMapByHeadTerm($studentId, $conn);
        $adjusted = $this->applyToStructureArray($studentId, $rawSubJson, $conn, $paidMap);

        $rows = [];
        $totalBase = 0.0;
        $totalDelta = 0.0;
        $totalNet = 0.0;
        $totalPaid = 0.0;
        $totalRemaining = 0.0;
        $totalRefundable = 0.0;

        $accounts = $adjusted['account_name'] ?? [];
        $fees = $adjusted['fees'] ?? [];
        $terms = $adjusted['term'] ?? [];
        $dueDates = $adjusted['due_date'] ?? [];
        $preAdj = $adjusted['_pre_adjustment_fees'] ?? $fees;
        $deltas = $adjusted['_adjustment_delta'] ?? [];
        $notes = $adjusted['_adjustment_notes'] ?? [];

        foreach ($accounts as $idx => $accName) {
            $head = $this->normalizeHeadName($accName);
            $term = $this->normalizeTerm($terms[$idx] ?? '');
            $baseFee = round((float) ($preAdj[$idx] ?? $fees[$idx] ?? 0), 2);
            $netFee = round((float) ($fees[$idx] ?? 0), 2);
            $delta = round((float) ($deltas[$idx] ?? ($netFee - $baseFee)), 2);
            $key = $head . '__' . $term;
            $paid = round((float) ($paidMap[$key] ?? 0), 2);
            $remaining = round(max(0.0, $netFee - $paid), 2);
            $refundable = round(max(0.0, $paid - $netFee), 2);

            $rows[] = [
                'head_name' => $head,
                'term_str' => $term,
                'due_date' => $dueDates[$idx] ?? '',
                'base_fee' => $baseFee,
                'adjustment_delta' => $delta,
                'net_fee' => $netFee,
                'paid_amount' => $paid,
                'remaining_due' => $remaining,
                'refundable_credit' => $refundable,
                'notes' => $notes[$idx] ?? [],
            ];

            $totalBase += $baseFee;
            $totalDelta += $delta;
            $totalNet += $netFee;
            $totalPaid += $paid;
            $totalRemaining += $remaining;
            $totalRefundable += $refundable;
        }

        // Gather available fee heads & class defaults for the UI
        $availableHeads = [];
        $classHeadDefaults = [];

        foreach ($rawSubJson['account_name'] ?? [] as $idx => $accName) {
            $h = $this->normalizeHeadName($accName);
            if ($h === '') {
                continue;
            }
            $availableHeads[$h] = $h;
            $classHeadDefaults[$h] = ($classHeadDefaults[$h] ?? 0.0) + (float) ($rawSubJson['fees'][$idx] ?? 0);
        }

        if (!empty($student->class_name) && Schema::connection($conn)->hasTable('course_fees_structure_master')) {
            $classMaster = DB::connection($conn)
                ->table('course_fees_structure_master')
                ->where('class_name', $student->class_name)
                ->where('is_delete', 0)
                ->orderByDesc('id')
                ->first();
            if ($classMaster && !empty($classMaster->json_str)) {
                $cmJson = json_decode($classMaster->json_str, true) ?: [];
                foreach ($cmJson['account_name'] ?? [] as $idx => $accName) {
                    $h = $this->normalizeHeadName($accName);
                    if ($h === '') {
                        continue;
                    }
                    $availableHeads[$h] = $h;
                    if (!isset($classHeadDefaults[$h])) {
                        $classHeadDefaults[$h] = 0.0;
                    }
                    if (!in_array($h, array_map([$this, 'normalizeHeadName'], $rawSubJson['account_name'] ?? []), true)) {
                        $classHeadDefaults[$h] += (float) ($cmJson['fees'][$idx] ?? 0);
                    }
                }
            }
        }

        if (Schema::connection($conn)->hasTable('course_fees_head_master')) {
            $masterHeads = DB::connection($conn)
                ->table('course_fees_head_master')
                ->where('is_delete', 0)
                ->pluck('ac_head_name');
            foreach ($masterHeads as $mh) {
                $h = $this->normalizeHeadName($mh);
                if ($h !== '') {
                    $availableHeads[$h] = $h;
                }
            }
        }

        if (empty($classHeadDefaults['BUS FEES']) && Schema::connection($conn)->hasTable('busfees')) {
            $busDefault = DB::connection($conn)
                ->table('busfees')
                ->where('is_delete', 0)
                ->orderByDesc('id')
                ->value('amount');
            if ($busDefault) {
                $classHeadDefaults['BUS FEES'] = (float) $busDefault;
            }
        }

        foreach (['TUITION FEES', 'BUS FEES', 'LUNCH FEES', 'ADMISSION FEES'] as $coreHead) {
            $availableHeads[$coreHead] = $coreHead;
        }
        ksort($availableHeads);

        $adjustments = collect();
        $logs = collect();
        try {
            if (Schema::connection($conn)->hasTable('student_fee_adjustments')) {
                $adjustments = DB::connection($conn)
                    ->table('student_fee_adjustments')
                    ->where('student_id', $studentId)
                    ->orderByDesc('id')
                    ->get();
            }
            if (Schema::connection($conn)->hasTable('student_fee_adjustment_logs')) {
                $logs = DB::connection($conn)
                    ->table('student_fee_adjustment_logs')
                    ->where('student_id', $studentId)
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get();
            }
        } catch (\Throwable $e) {
            // Keep UI clean if tables are not yet provisioned
        }

        $discountMasters = $this->listDiscountMasters($conn, true);
        $activeMasterIds = $adjustments
            ->where('status', 'active')
            ->pluck('discount_master_id')
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        $activeOnly = $adjustments->where('status', 'active')->values();
        $adjustments = $adjustments->map(function ($adj) use ($rawSubJson, $activeOnly, $paidMap) {
            if ($adj->status === 'active' && (float) $adj->computed_adjustment_amount < 0 && !empty($rawSubJson['account_name'])) {
                $slotInfo = $this->evaluatePaidAndUnpaidSlotsForAdjustment($adj, $rawSubJson, $activeOnly, $paidMap);
                $adj->has_paid_slots = !empty($slotInfo['paid_slots']);
                $adj->is_paid_locked = !empty($slotInfo['paid_slots']) && empty($slotInfo['unpaid_slots']);
                $adj->has_partial_paid_slots = !empty($slotInfo['paid_slots']) && !empty($slotInfo['unpaid_slots']);
            } else {
                $adj->has_paid_slots = false;
                $adj->is_paid_locked = false;
                $adj->has_partial_paid_slots = false;
            }
            return $adj;
        });

        return [
            'student' => $student,
            'session_name' => $this->resolveSessionName($sessionName, $conn),
            'rows' => $rows,
            'totals' => [
                'total_base' => round($totalBase, 2),
                'total_adjustment_delta' => round($totalDelta, 2),
                'total_net' => round($totalNet, 2),
                'total_paid' => round($totalPaid, 2),
                'total_remaining' => round($totalRemaining, 2),
                'total_refundable_credit' => round($totalRefundable, 2),
            ],
            'adjustments' => $adjustments,
            'logs' => $logs,
            'available_heads' => array_values($availableHeads),
            'class_head_defaults' => $classHeadDefaults,
            'discount_masters' => $discountMasters,
            'active_master_ids' => $activeMasterIds,
        ];
    }

    /**
     * Create and log a centralized discount or facility adjustment with anti-duplication guardrails.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createAdjustment(
        int $studentId,
        array $input,
        ?int $adminId,
        string $adminName,
        string $conn = 'dynamic'
    ): array {
        $this->ensureTablesExist($conn);

        $student = DB::connection($conn)->table('student_registration')->where('id', $studentId)->first();
        if (!$student) {
            throw new \RuntimeException('Student record not found.');
        }

        $targetHeads = $this->parseHeadNames($input['head_names'] ?? ($input['head_name'] ?? ''));
        if (empty($targetHeads)) {
            throw new \InvalidArgumentException('At least one fee component (head name) is required.');
        }
        $headName = $this->formatHeadNames($targetHeads);
        $isAllHeads = in_array('ALL', $targetHeads, true);

        $termStr = $this->normalizeTerm($input['term_str'] ?? 'ALL');
        $category = (string) ($input['adjustment_category'] ?? 'custom_discount');
        if (!array_key_exists($category, self::CATEGORIES)) {
            throw new \InvalidArgumentException('Invalid adjustment category.');
        }

        $mode = (string) ($input['calculation_mode'] ?? 'fixed');
        if (!array_key_exists($mode, self::MODES)) {
            throw new \InvalidArgumentException('Invalid calculation mode.');
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) < 3) {
            throw new \InvalidArgumentException('A clear reason / approval note is required.');
        }

        $sessionName = $this->resolveSessionName($input['session_name'] ?? ($student->session_name ?? null), $conn);
        $referenceCode = trim((string) ($input['reference_code'] ?? ''));

        $summary = $this->getStudentAdjustmentSummary($studentId, $sessionName, $conn);
        $matchingRows = array_values(array_filter($summary['rows'], function ($r) use ($isAllHeads, $targetHeads, $termStr) {
            return ($isAllHeads || in_array($r['head_name'], $targetHeads, true)) && ($termStr === 'ALL' || $r['term_str'] === $termStr);
        }));

        $headExistsInChart = !empty($matchingRows);
        $currentBaseForScope = 0.0;
        $currentNetForScope = 0.0;
        $currentPaidForScope = 0.0;
        foreach ($matchingRows as $r) {
            $currentBaseForScope += (float) $r['base_fee'];
            $currentNetForScope += (float) $r['net_fee'];
            $currentPaidForScope += (float) $r['paid_amount'];
        }

        // Allow specifying base amount when adding a new facility mid-session (e.g. BUS FEES not yet in due chart)
        $suppliedBase = isset($input['base_amount']) && $input['base_amount'] !== '' ? (float) $input['base_amount'] : null;
        if (!$headExistsInChart && ($suppliedBase === null || $suppliedBase <= 0)) {
            $suppliedBase = (float) ($summary['class_head_defaults'][$headName] ?? 0);
        }

        $inputVal = (float) ($input['input_value'] ?? 0);
        $totalUnits = null;
        $billableUnits = null;
        $facilityStart = !empty($input['facility_start_date']) ? Carbon::parse($input['facility_start_date'])->toDateString() : null;
        $facilityEnd = !empty($input['facility_end_date']) ? Carbon::parse($input['facility_end_date'])->toDateString() : null;
        $baseAmountSnapshot = $headExistsInChart ? $currentNetForScope : (float) ($suppliedBase ?? 0);
        $computedDelta = 0.0;

        if ($mode === 'percentage') {
            if (!$headExistsInChart) {
                throw new \InvalidArgumentException("Fee component '{$headName}' is not present in the student's fee schedule.");
            }
            if ($inputVal <= 0 || $inputVal > 100) {
                throw new \InvalidArgumentException('Percentage discount must be between 0.01 and 100.');
            }
            $computedDelta = -round($currentNetForScope * ($inputVal / 100.0), 2);
        } elseif ($mode === 'fixed') {
            if ($inputVal <= 0) {
                throw new \InvalidArgumentException('Fixed adjustment amount must be greater than zero.');
            }
            if (!$headExistsInChart && $category !== 'facility_join') {
                throw new \InvalidArgumentException("Fee component '{$headName}' is not present in the student's fee schedule.");
            }
            if ($category === 'facility_join' && !$headExistsInChart) {
                $baseAmountSnapshot = (float) ($suppliedBase > 0 ? $suppliedBase : $inputVal);
                $computedDelta = round($inputVal, 2);
            } else {
                if ($inputVal > $currentNetForScope + 0.001) {
                    throw new \InvalidArgumentException(sprintf(
                        'Discount ₹%.2f exceeds current net fee ₹%.2f for %s (%s).',
                        $inputVal,
                        $currentNetForScope,
                        $headName,
                        $termStr
                    ));
                }
                $computedDelta = -round($inputVal, 2);
            }
        } elseif ($mode === 'prorated_period') {
            $annualBase = $headExistsInChart
                ? array_sum(array_map(fn ($r) => (float) $r['base_fee'], $matchingRows))
                : (float) ($suppliedBase ?? 0);

            if ($annualBase <= 0) {
                throw new \InvalidArgumentException("Please enter the full annual fee amount for '{$headName}' to calculate proration.");
            }

            if ($category === 'facility_discontinuation' && !$facilityEnd) {
                throw new \InvalidArgumentException('Facility discontinuation end date is required.');
            }
            if ($category === 'facility_join' && !$facilityStart) {
                throw new \InvalidArgumentException('Facility start date is required.');
            }

            $totalMonthsInput = isset($input['total_units']) && (float) $input['total_units'] > 0
                ? (float) $input['total_units']
                : 12.0;
            $overrideMonths = isset($input['billable_units']) && $input['billable_units'] !== ''
                ? (float) $input['billable_units']
                : null;

            $proration = $this->calculateProratedPeriod(
                $annualBase,
                $facilityStart,
                $facilityEnd,
                $sessionName,
                $totalMonthsInput,
                $overrideMonths,
                $conn
            );

            $totalUnits = $proration['total_units'];
            $billableUnits = $proration['billable_units'];
            $baseAmountSnapshot = $proration['base_amount'];
            $inputVal = $billableUnits;

            if ($headExistsInChart) {
                // Reduce existing annual/term charge down to prorated payable
                $computedDelta = -round($proration['waived_amount'], 2);
            } else {
                // Mid-session join where facility head is not yet in due chart -> charge prorated payable
                $computedDelta = round($proration['prorated_payable'], 2);
            }
        }

        // Prevent regular discounts from creating accidental negative balance below paid amount
        $allowOverpaidCredit = in_array($category, ['facility_discontinuation', 'facility_join'], true);
        if (!$allowOverpaidCredit && $computedDelta < 0) {
            $projectedNet = round($currentNetForScope + $computedDelta, 2);
            if ($projectedNet + 0.001 < $currentPaidForScope) {
                throw new \InvalidArgumentException(sprintf(
                    'Net payable (₹%.2f) cannot be lower than already paid amount (₹%.2f) for %s (%s). Use Facility Discontinuation if issuing a refund credit.',
                    $projectedNet,
                    $currentPaidForScope,
                    $headName,
                    $termStr
                ));
            }
        }

        // Anti-duplication check & superseding previous facility proration on same scope
        $isFacilityMode = in_array($category, ['facility_join', 'facility_discontinuation'], true) || $mode === 'prorated_period';

        $discountMasterId = !empty($input['discount_master_id']) ? (int) $input['discount_master_id'] : null;

        $db = DB::connection($conn);
        return $db->transaction(function () use (
            $db,
            $conn,
            $student,
            $studentId,
            $discountMasterId,
            $sessionName,
            $headName,
            $termStr,
            $category,
            $mode,
            $inputVal,
            $facilityStart,
            $facilityEnd,
            $totalUnits,
            $billableUnits,
            $baseAmountSnapshot,
            $computedDelta,
            $reason,
            $referenceCode,
            $adminId,
            $adminName,
            $isFacilityMode
        ) {
            if ($isFacilityMode) {
                $priorFacility = $db->table('student_fee_adjustments')
                    ->where('student_id', $studentId)
                    ->where('head_name', $headName)
                    ->where('term_str', $termStr)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereIn('adjustment_category', ['facility_join', 'facility_discontinuation'])
                          ->orWhere('calculation_mode', 'prorated_period');
                    })
                    ->get();

                foreach ($priorFacility as $prev) {
                    $db->table('student_fee_adjustments')
                        ->where('id', $prev->id)
                        ->update([
                            'status' => 'superseded',
                            'updated_by' => $adminId,
                            'updated_at' => now(),
                        ]);

                    $db->table('student_fee_adjustment_logs')->insert([
                        'adjustment_id' => $prev->id,
                        'student_id' => $studentId,
                        'action' => 'superseded',
                        'before_payload' => json_encode($prev),
                        'after_payload' => json_encode(['status' => 'superseded']),
                        'remarks' => 'Superseded by updated facility adjustment: ' . $reason,
                        'acted_by' => $adminId,
                        'acted_by_name' => $adminName,
                        'created_at' => now(),
                    ]);
                }
            } else {
                $duplicate = $db->table('student_fee_adjustments')
                    ->where('student_id', $studentId)
                    ->where('head_name', $headName)
                    ->where('term_str', $termStr)
                    ->where('adjustment_category', $category)
                    ->where('calculation_mode', $mode)
                    ->where('input_value', $inputVal)
                    ->where('status', 'active')
                    ->when($discountMasterId !== null, fn ($q) => $q->where('discount_master_id', $discountMasterId))
                    ->when($referenceCode !== '', fn ($q) => $q->where('reference_code', $referenceCode))
                    ->first();

                if ($duplicate) {
                    throw new \InvalidArgumentException('An identical active adjustment already exists for this component and term.');
                }
            }

            $payload = [
                'student_id' => $studentId,
                'discount_master_id' => $discountMasterId,
                'scholar_no' => $student->scholar_no ?? null,
                'session_name' => $sessionName,
                'head_name' => $headName,
                'term_str' => $termStr,
                'adjustment_category' => $category,
                'calculation_mode' => $mode,
                'input_value' => round($inputVal, 2),
                'facility_start_date' => $facilityStart,
                'facility_end_date' => $facilityEnd,
                'total_units' => $totalUnits,
                'billable_units' => $billableUnits,
                'base_amount' => round($baseAmountSnapshot, 2),
                'computed_adjustment_amount' => round($computedDelta, 2),
                'reason' => $reason,
                'reference_code' => $referenceCode !== '' ? $referenceCode : null,
                'status' => 'active',
                'created_by' => $adminId,
                'created_by_name' => $adminName,
                'updated_by' => $adminId,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $adjId = $db->table('student_fee_adjustments')->insertGetId($payload);
            $created = $db->table('student_fee_adjustments')->where('id', $adjId)->first();

            $db->table('student_fee_adjustment_logs')->insert([
                'adjustment_id' => $adjId,
                'student_id' => $studentId,
                'action' => 'created',
                'before_payload' => null,
                'after_payload' => json_encode($created),
                'remarks' => $reason,
                'acted_by' => $adminId,
                'acted_by_name' => $adminName,
                'created_at' => now(),
            ]);

            return [
                'adjustment' => $created,
                'summary' => $this->getStudentAdjustmentSummary($studentId, $sessionName, $conn),
            ];
        });
    }

    public function revokeAdjustment(
        int $adjustmentId,
        string $revokeReason,
        ?int $adminId,
        string $adminName,
        string $conn = 'dynamic'
    ): object {
        $this->ensureTablesExist($conn);

        $db = DB::connection($conn);
        $existing = $db->table('student_fee_adjustments')->where('id', $adjustmentId)->first();
        if (!$existing) {
            throw new \RuntimeException('Adjustment record not found.');
        }

        if ($existing->status !== 'active') {
            throw new \InvalidArgumentException('Only active adjustments can be revoked.');
        }

        $reason = trim($revokeReason) !== '' ? trim($revokeReason) : 'Revoked by administrator';
        $studentId = (int) $existing->student_id;

        // Protect paid installments: never retroactively remove a discount from already-paid terms
        if ((float) $existing->computed_adjustment_amount < 0) {
            $rawSubJson = $this->getRawStudentDueStructure($studentId, $conn);
            if (!empty($rawSubJson['account_name'])) {
                $paidMap = $this->getPaidMapByHeadTerm($studentId, $conn);
                $activeAdjustments = $this->getActiveAdjustments($studentId, $conn);
                $slotInfo = $this->evaluatePaidAndUnpaidSlotsForAdjustment($existing, $rawSubJson, $activeAdjustments, $paidMap);

                if (!empty($slotInfo['paid_slots']) && empty($slotInfo['unpaid_slots'])) {
                    $paidLabels = implode(', ', array_map(
                        fn (array $s) => "{$s['head_name']} ({$s['term_str']})",
                        $slotInfo['paid_slots']
                    ));
                    throw new \InvalidArgumentException(
                        "Cannot remove this discount because fees have already been paid for {$paidLabels}. Paid records remain locked so past balances and defaulter status stay unchanged."
                    );
                }

                if (!empty($slotInfo['paid_slots']) && !empty($slotInfo['unpaid_slots'])) {
                    $paidLabels = implode(', ', array_map(
                        fn (array $s) => "{$s['head_name']} ({$s['term_str']})",
                        $slotInfo['paid_slots']
                    ));

                    $db->transaction(function () use ($db, $existing, $adjustmentId, $studentId, $slotInfo, $reason, $paidLabels, $adminId, $adminName) {
                        $db->table('student_fee_adjustments')
                            ->where('id', $adjustmentId)
                            ->update([
                                'status' => 'superseded',
                                'revoked_by' => $adminId,
                                'revoked_by_name' => $adminName,
                                'revoked_reason' => "Removed for unpaid terms ({$reason}); paid terms locked: {$paidLabels}",
                                'revoked_at' => now(),
                                'updated_by' => $adminId,
                                'updated_at' => now(),
                            ]);

                        $after = $db->table('student_fee_adjustments')->where('id', $adjustmentId)->first();

                        $db->table('student_fee_adjustment_logs')->insert([
                            'adjustment_id' => $adjustmentId,
                            'student_id' => $studentId,
                            'action' => 'superseded',
                            'before_payload' => json_encode($existing),
                            'after_payload' => json_encode($after),
                            'remarks' => "Discount removed for unpaid terms only; paid terms locked cleanly ({$paidLabels}): {$reason}",
                            'acted_by' => $adminId,
                            'acted_by_name' => $adminName,
                            'created_at' => now(),
                        ]);

                        foreach ($slotInfo['paid_slots'] as $slot) {
                            $isPct = $existing->calculation_mode === 'percentage';
                            $lockedMode = $isPct ? 'percentage' : 'fixed';
                            $lockedInput = $isPct ? (float) $existing->input_value : round(abs((float) $slot['delta']), 2);
                            $lockedDelta = round((float) $slot['delta'], 2);
                            $lockedReason = str_starts_with((string) $existing->reason, '[Locked - Paid Term]')
                                ? (string) $existing->reason
                                : '[Locked - Paid Term] ' . $existing->reason;

                            $lockedId = $db->table('student_fee_adjustments')->insertGetId([
                                'student_id' => $studentId,
                                'discount_master_id' => null,
                                'scholar_no' => $existing->scholar_no ?? null,
                                'session_name' => $existing->session_name,
                                'head_name' => $slot['head_name'],
                                'term_str' => $slot['term_str'],
                                'adjustment_category' => $existing->adjustment_category,
                                'calculation_mode' => $lockedMode,
                                'input_value' => round($lockedInput, 2),
                                'base_amount' => round((float) $slot['net_without'], 2),
                                'computed_adjustment_amount' => $lockedDelta,
                                'reason' => mb_substr($lockedReason, 0, 500),
                                'reference_code' => $existing->reference_code,
                                'status' => 'active',
                                'created_by' => $existing->created_by ?? $adminId,
                                'created_by_name' => $existing->created_by_name ?: $adminName,
                                'updated_by' => $adminId,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);

                            $lockedRow = $db->table('student_fee_adjustments')->where('id', $lockedId)->first();
                            $db->table('student_fee_adjustment_logs')->insert([
                                'adjustment_id' => $lockedId,
                                'student_id' => $studentId,
                                'action' => 'locked_paid_term',
                                'before_payload' => null,
                                'after_payload' => json_encode($lockedRow),
                                'remarks' => "Preserved paid-term discount for {$slot['head_name']} ({$slot['term_str']}) when removing future discount",
                                'acted_by' => $adminId,
                                'acted_by_name' => $adminName,
                                'created_at' => now(),
                            ]);
                        }
                    });

                    $resultRow = $db->table('student_fee_adjustments')->where('id', $adjustmentId)->first();
                    $resultRow->partial_paid_lock = true;
                    $resultRow->locked_labels = $paidLabels;

                    return $resultRow;
                }
            }
        }

        $db->transaction(function () use ($db, $existing, $adjustmentId, $reason, $adminId, $adminName) {
            $db->table('student_fee_adjustments')
                ->where('id', $adjustmentId)
                ->update([
                    'status' => 'revoked',
                    'revoked_by' => $adminId,
                    'revoked_by_name' => $adminName,
                    'revoked_reason' => $reason,
                    'revoked_at' => now(),
                    'updated_by' => $adminId,
                    'updated_at' => now(),
                ]);

            $after = $db->table('student_fee_adjustments')->where('id', $adjustmentId)->first();

            $db->table('student_fee_adjustment_logs')->insert([
                'adjustment_id' => $adjustmentId,
                'student_id' => (int) $existing->student_id,
                'action' => 'revoked',
                'before_payload' => json_encode($existing),
                'after_payload' => json_encode($after),
                'remarks' => $reason,
                'acted_by' => $adminId,
                'acted_by_name' => $adminName,
                'created_at' => now(),
            ]);
        });

        return $db->table('student_fee_adjustments')->where('id', $adjustmentId)->first();
    }

    /**
     * Decode generate_duechartstatus sub-JSON array for a student.
     *
     * @return array<string, mixed>
     */
    private function getRawStudentDueStructure(int $studentId, string $conn = 'dynamic'): array
    {
        if (!Schema::connection($conn)->hasTable('generate_duechartstatus')) {
            return [];
        }

        $dueRow = DB::connection($conn)
            ->table('generate_duechartstatus')
            ->where('student_id', $studentId)
            ->orderByDesc('id')
            ->first();

        if (!$dueRow || empty($dueRow->json_str)) {
            return [];
        }

        $outer = json_decode($dueRow->json_str, true);
        if (!empty($outer[0]['json_str'])) {
            return json_decode($outer[0]['json_str'], true) ?: [];
        }

        return (is_array($outer) && isset($outer['account_name'])) ? $outer : [];
    }

    /**
     * Determine which covered (head, term) slots for an adjustment already have recorded payments vs remaining unpaid.
     *
     * @param  array<string, mixed>  $rawSubJson
     * @param  array<string, float>  $paidMap
     * @return array{paid_slots: array<int, array<string, mixed>>, unpaid_slots: array<int, array<string, mixed>>}
     */
    private function evaluatePaidAndUnpaidSlotsForAdjustment(
        object $adjustment,
        array $rawSubJson,
        Collection $activeAdjustments,
        array $paidMap
    ): array {
        $withThis = $this->applyAdjustmentCollectionToStructure($rawSubJson, $activeAdjustments, $paidMap);
        $withoutThis = $this->applyAdjustmentCollectionToStructure(
            $rawSubJson,
            $activeAdjustments->reject(fn ($a) => (int) $a->id === (int) $adjustment->id)->values(),
            $paidMap
        );

        $targetHeads = $this->parseHeadNames($adjustment->head_name);
        $isAllHeads = in_array('ALL', $targetHeads, true);
        $targetTerm = $this->normalizeTerm($adjustment->term_str);

        $paidSlots = [];
        $unpaidSlots = [];

        $accounts = $withThis['account_name'] ?? [];
        $terms = $withThis['term'] ?? [];

        foreach ($accounts as $idx => $accName) {
            $head = $this->normalizeHeadName($accName);
            $term = $this->normalizeTerm($terms[$idx] ?? '');

            if (!$isAllHeads && !in_array($head, $targetHeads, true)) {
                continue;
            }
            if ($targetTerm !== 'ALL' && $term !== $targetTerm) {
                continue;
            }

            $netWith = round((float) ($withThis['fees'][$idx] ?? 0.0), 2);
            $netWithout = round((float) ($withoutThis['fees'][$idx] ?? $netWith), 2);
            $delta = round($netWith - $netWithout, 2);

            if ($delta >= -0.001) {
                continue;
            }

            $paid = round((float) ($paidMap["{$head}__{$term}"] ?? 0.0), 2);
            $slotData = [
                'head_name' => $head,
                'term_str' => $term,
                'net_with' => $netWith,
                'net_without' => $netWithout,
                'delta' => $delta,
                'paid' => $paid,
            ];

            if ($paid > 0.001) {
                $paidSlots[] = $slotData;
            } else {
                $unpaidSlots[] = $slotData;
            }
        }

        return [
            'paid_slots' => $paidSlots,
            'unpaid_slots' => $unpaidSlots,
        ];
    }

    /**
     * @param  array<int, int>  $indexes
     * @param  array<int, string>  $accounts
     * @param  array<int, string>  $terms
     * @param  array<int, float>  $fees
     * @param  array<string, float>  $paidByHeadTerm
     * @return array<int, int>
     */
    private function orderIndexesUnpaidFirst(
        array $indexes,
        array $accounts,
        array $terms,
        array $fees,
        array $paidByHeadTerm
    ): array {
        if (empty($paidByHeadTerm)) {
            return $indexes;
        }

        usort($indexes, function ($a, $b) use ($accounts, $terms, $fees, $paidByHeadTerm) {
            $keyA = $this->normalizeHeadName($accounts[$a] ?? '') . '__' . $this->normalizeTerm($terms[$a] ?? '');
            $keyB = $this->normalizeHeadName($accounts[$b] ?? '') . '__' . $this->normalizeTerm($terms[$b] ?? '');
            $remA = max(0.0, (float) ($fees[$a] ?? 0) - (float) ($paidByHeadTerm[$keyA] ?? 0));
            $remB = max(0.0, (float) ($fees[$b] ?? 0) - (float) ($paidByHeadTerm[$keyB] ?? 0));

            if ($remA > 0 && $remB <= 0) {
                return -1;
            }
            if ($remB > 0 && $remA <= 0) {
                return 1;
            }

            return $a <=> $b;
        });

        return $indexes;
    }

    private function formatAdjustmentBadge(object $adj): string
    {
        $catLabel = self::CATEGORIES[$adj->adjustment_category] ?? ucfirst(str_replace('_', ' ', (string) $adj->adjustment_category));
        $delta = (float) $adj->computed_adjustment_amount;
        $sign = $delta >= 0 ? '+₹' : '-₹';
        $amt = number_format(abs($delta), 2);

        if ($adj->calculation_mode === 'prorated_period') {
            return sprintf(
                '%s (%s/%s mo): %s%s [%s]',
                $catLabel,
                rtrim(rtrim((string) $adj->billable_units, '0'), '.'),
                rtrim(rtrim((string) $adj->total_units, '0'), '.'),
                $sign,
                $amt,
                $adj->reason
            );
        }

        if ($adj->calculation_mode === 'percentage') {
            return sprintf('%s (%s%%): %s%s [%s]', $catLabel, rtrim(rtrim((string) $adj->input_value, '0'), '.'), $sign, $amt, $adj->reason);
        }

        return sprintf('%s: %s%s [%s]', $catLabel, $sign, $amt, $adj->reason);
    }

    /**
     * List configured Discount / Exemption Master definitions safely without breaking untouched DBs.
     */
    public function listDiscountMasters(string $conn = 'dynamic', bool $onlyActive = false): Collection
    {
        try {
            if (!Schema::connection($conn)->hasTable('fee_discount_masters')) {
                return collect();
            }

            $q = DB::connection($conn)
                ->table('fee_discount_masters')
                ->orderBy('display_order')
                ->orderBy('id');

            if ($onlyActive) {
                $q->where('is_active', 1);
            }

            return $q->get();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Return all available fee component heads for Discount Master configuration.
     *
     * @return array<int, string>
     */
    public function getAvailableFeeHeads(string $conn = 'dynamic'): array
    {
        $heads = ['ALL' => 'ALL'];
        foreach (['TUITION FEES', 'BUS FEES', 'LUNCH FEES', 'ADMISSION FEES'] as $core) {
            $heads[$core] = $core;
        }

        try {
            if (Schema::connection($conn)->hasTable('course_fees_head_master')) {
                $dbHeads = DB::connection($conn)
                    ->table('course_fees_head_master')
                    ->where(function ($q) {
                        $q->whereNull('is_delete')->orWhere('is_delete', 0);
                    })
                    ->pluck('ac_head_name');
                foreach ($dbHeads as $h) {
                    $norm = $this->normalizeHeadName($h);
                    if ($norm !== '') {
                        $heads[$norm] = $norm;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Keep core heads
        }

        $all = $heads['ALL'];
        unset($heads['ALL']);
        ksort($heads);

        return array_merge([$all], array_values($heads));
    }

    /**
     * Create or update a Discount / Exemption Master template.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveDiscountMaster(
        array $input,
        ?int $adminId,
        string $adminName,
        ?int $id = null,
        string $conn = 'dynamic'
    ): object {
        $this->ensureTablesExist($conn);

        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2) {
            throw new \InvalidArgumentException('Discount / Exemption name is required.');
        }

        $targetHeads = $this->parseHeadNames($input['head_names'] ?? ($input['head_name'] ?? ''));
        if (empty($targetHeads)) {
            throw new \InvalidArgumentException('Please select at least one fee component.');
        }
        $headName = $this->formatHeadNames($targetHeads);

        $termStr = $this->normalizeTerm($input['term_str'] ?? 'ALL');
        $category = (string) ($input['adjustment_category'] ?? 'custom_discount');
        if (!array_key_exists($category, self::CATEGORIES)) {
            $category = 'custom_discount';
        }

        $mode = (string) ($input['calculation_mode'] ?? 'percentage');
        if (!in_array($mode, ['percentage', 'fixed'], true)) {
            throw new \InvalidArgumentException('Configured Discount Master items support Percentage (%) or Fixed Amount (₹).');
        }

        $value = (float) ($input['discount_value'] ?? 0);
        if ($value <= 0) {
            throw new \InvalidArgumentException('Discount value must be greater than zero.');
        }
        if ($mode === 'percentage' && $value > 100) {
            throw new \InvalidArgumentException('Percentage discount cannot exceed 100%.');
        }

        $code = trim((string) ($input['code'] ?? ''));
        if ($code === '') {
            $code = strtoupper(\Illuminate\Support\Str::slug($name, '_'));
        }

        $db = DB::connection($conn);
        $data = [
            'name' => $name,
            'code' => $code,
            'head_name' => $headName,
            'term_str' => $termStr,
            'adjustment_category' => $category,
            'calculation_mode' => $mode,
            'discount_value' => round($value, 2),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'is_active' => isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1,
            'display_order' => (int) ($input['display_order'] ?? 0),
            'updated_at' => now(),
        ];

        if ($id) {
            $existing = $db->table('fee_discount_masters')->where('id', $id)->first();
            if (!$existing) {
                throw new \RuntimeException('Discount Master record not found.');
            }
            $db->table('fee_discount_masters')->where('id', $id)->update($data);
            return $db->table('fee_discount_masters')->where('id', $id)->first();
        }

        $data['created_by'] = $adminId;
        $data['created_by_name'] = $adminName;
        $data['created_at'] = now();
        $newId = $db->table('fee_discount_masters')->insertGetId($data);

        return $db->table('fee_discount_masters')->where('id', $newId)->first();
    }

    public function toggleDiscountMasterStatus(int $id, string $conn = 'dynamic'): object
    {
        $this->ensureTablesExist($conn);
        $db = DB::connection($conn);
        $existing = $db->table('fee_discount_masters')->where('id', $id)->first();
        if (!$existing) {
            throw new \RuntimeException('Discount Master record not found.');
        }

        $next = $existing->is_active ? 0 : 1;
        $db->table('fee_discount_masters')->where('id', $id)->update([
            'is_active' => $next,
            'updated_at' => now(),
        ]);

        return $db->table('fee_discount_masters')->where('id', $id)->first();
    }

    /**
     * Sync checked/unchecked configured Discount Master checkboxes for a student.
     * Newly checked -> creates centralized adjustment; unchecked -> revokes existing master adjustment.
     *
     * @param  array<int, int|string>  $selectedMasterIds
     * @return array<string, mixed>
     */
    public function syncMasterDiscountsForStudent(
        int $studentId,
        array $selectedMasterIds,
        ?int $adminId,
        string $adminName,
        string $conn = 'dynamic'
    ): array {
        $this->ensureTablesExist($conn);

        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $selectedMasterIds), fn ($id) => $id > 0)));
        $masters = $this->listDiscountMasters($conn, false)->keyBy('id');

        $currentActive = DB::connection($conn)
            ->table('student_fee_adjustments')
            ->where('student_id', $studentId)
            ->where('status', 'active')
            ->whereNotNull('discount_master_id')
            ->get()
            ->keyBy(fn ($row) => (int) $row->discount_master_id);

        $applied = [];
        $revoked = [];
        $warnings = [];

        // Revoke master discounts that were unchecked (safely protecting any already-paid installments)
        foreach ($currentActive as $masterId => $adj) {
            if (!in_array((int) $masterId, $selectedIds, true)) {
                $masterName = $masters->get((int) $masterId)->name ?? "Discount #{$masterId}";
                try {
                    $result = $this->revokeAdjustment(
                        (int) $adj->id,
                        'Unchecked in Student Fees Master',
                        $adminId,
                        $adminName,
                        $conn
                    );
                    $revoked[] = (int) $masterId;
                    if (!empty($result->partial_paid_lock)) {
                        $warnings[] = "{$masterName}: Paid installment(s) ({$result->locked_labels}) remained locked so past records stay unchanged; discount removed only for unpaid terms.";
                    }
                } catch (\Throwable $e) {
                    $warnings[] = "{$masterName}: {$e->getMessage()}";
                }
            }
        }

        // Apply newly checked master discounts
        foreach ($selectedIds as $masterId) {
            if ($currentActive->has($masterId)) {
                continue;
            }
            $master = $masters->get($masterId);
            if (!$master || !$master->is_active) {
                continue;
            }

            try {
                $this->createAdjustment(
                    $studentId,
                    [
                        'discount_master_id' => $masterId,
                        'head_name' => $master->head_name,
                        'term_str' => $master->term_str,
                        'adjustment_category' => $master->adjustment_category,
                        'calculation_mode' => $master->calculation_mode,
                        'input_value' => (float) $master->discount_value,
                        'reference_code' => $master->code,
                        'reason' => 'Discount Master: ' . $master->name,
                    ],
                    $adminId,
                    $adminName,
                    $conn
                );
                $applied[] = $masterId;
            } catch (\Throwable $e) {
                $warnings[] = $master->name . ': ' . $e->getMessage();
            }
        }

        return [
            'applied' => $applied,
            'revoked' => $revoked,
            'warnings' => $warnings,
            'summary' => $this->getStudentAdjustmentSummary($studentId, null, $conn),
        ];
    }
}
