<?php

namespace App\Http\Controllers\backend;

use App\Academic\AcademicHelper;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyCollectionController extends Controller
{
    /**
     * Display the advanced Daily Collection Report with multi-session support,
     * payment mode KPI breakdown, filters, receipt inspection, and printing.
     */
    public function index(Request $request)
    {
        $availableSessions = $this->discoverAvailableSessions();
        $defaultSession = $this->resolveDefaultSession($request, $availableSessions);
        $selectedSession = $request->input('session', $defaultSession);
        $targetDatabases = $this->resolveTargetDatabases($selectedSession, $availableSessions);

        $filters = $this->extractFilters($request);
        $dropdownOptions = $this->getFilterDropdownOptions($targetDatabases);
        $allCollections = $this->fetchFilteredCollections($filters, $targetDatabases);

        $summary = $this->computeSummary($allCollections);

        $sortBy = in_array($request->input('sort_by'), ['payment_date', 'id', 'amount'], true)
            ? $request->input('sort_by')
            : 'payment_date';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $sortedCollections = $this->sortCollections($allCollections, $sortBy, $sortDir);

        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }

        $currentPage = Paginator::resolveCurrentPage('page');
        $pageItems = $sortedCollections->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $paginatedCollections = new LengthAwarePaginator(
            $pageItems,
            $sortedCollections->count(),
            $perPage,
            $currentPage,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );
        $paginatedCollections->appends($request->except('page'));

        // Subset up to 500 vouchers for clean Summary Register printing without freezing the DOM
        $printableCollections = $sortedCollections->take(500)->values();

        return view('backend.DailyCollection.index', [
            'collections' => $paginatedCollections,
            'printableCollections' => $printableCollections,
            'totalPrintableTruncated' => $sortedCollections->count() > 500,
            'summary' => $summary,
            'availableSessions' => $availableSessions,
            'selectedSession' => $selectedSession,
            'classes' => $dropdownOptions['classes'],
            'sections' => $dropdownOptions['sections'],
            'paymentModes' => $dropdownOptions['paymentModes'],
            'feeHeads' => $dropdownOptions['feeHeads'],
            'fromDate' => $filters['from_date'],
            'toDate' => $filters['to_date'],
            'year' => $filters['year'],
            'filters' => [
                'session' => $selectedSession,
                'from_date' => $filters['from_date'],
                'to_date' => $filters['to_date'],
                'year' => $filters['year'],
                'class_name' => $filters['class_name'],
                'section_name' => $filters['section_name'],
                'payment_mode' => $filters['payment_mode'],
                'fee_head' => $filters['fee_head'],
                'search' => $filters['search'],
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Stream filtered collection records as CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $availableSessions = $this->discoverAvailableSessions();
        $defaultSession = $this->resolveDefaultSession($request, $availableSessions);
        $selectedSession = $request->input('session', $defaultSession);
        $targetDatabases = $this->resolveTargetDatabases($selectedSession, $availableSessions);

        $filters = $this->extractFilters($request);
        $collections = $this->sortCollections(
            $this->fetchFilteredCollections($filters, $targetDatabases),
            $request->input('sort_by', 'payment_date'),
            $request->input('sort_dir', 'desc')
        );

        $headers = [
            'Sr. No',
            'Session',
            'Voucher No.',
            'Scholar No',
            'Class',
            'Section',
            'Student Name',
            'Father Name',
            'Fee Heads',
            'Payment Date',
            'Payment Mode',
            'Gateway / Ref ID',
            'Late Fee',
            'Amount Received',
        ];

        $rows = [];
        $index = 1;
        foreach ($collections as $item) {
            $rows[] = [
                $index++,
                $item->session_label,
                $item->id,
                $item->scholar_no,
                $item->roman_class,
                $item->section_name,
                $item->student_name,
                $item->father_name,
                implode('; ', $item->head_names),
                $item->payment_date_display,
                $item->payment_mode_display,
                $item->gateway_payment_id ?: ($item->transaction_id ?: '-'),
                number_format((float) $item->late_fee_received, 2, '.', ''),
                number_format((float) $item->amount_received, 2, '.', ''),
            ];
        }

        $filename = 'daily_collection_' . now()->format('Ymd_His') . '.csv';

        return Response::stream(function () use ($headers, $rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ]);
    }

    /**
     * Legacy route preserved for financial-year CSV export.
     */
    public function exportYearly(Request $request)
    {
        $year = $request->input('year');
        if (!$year || !is_numeric($year)) {
            return redirect()->back()->with('error', 'Year is required for export.');
        }

        return $this->export($request);
    }

    /**
     * Return JSON voucher details for the View Details modal.
     */
    public function receiptDetails(Request $request, int $id): JsonResponse
    {
        $record = $this->findChallanWithSession($id, $request->input('session'));
        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Receipt voucher not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $record->id,
                'session_db' => $record->session_db,
                'session_label' => $record->session_label,
                'print_url' => route('backend.dailycollection.printReceipt', [
                    'id' => $record->id,
                    'session' => $record->session_db,
                ]),
                'student' => [
                    'name' => $record->student_name,
                    'scholar_no' => $record->scholar_no,
                    'class_roman' => $record->roman_class,
                    'section' => $record->section_name,
                    'class_section' => $record->class_section_display,
                    'father_name' => $record->father_name,
                ],
                'receipt' => [
                    'voucher_no' => $record->id,
                    'payment_date' => $record->payment_date_display,
                    'payment_mode' => $record->payment_mode_display,
                    'mode_detail' => $record->gateway_method_label,
                    'transaction_id' => $record->transaction_id,
                    'gateway_payment_id' => $record->gateway_payment_id,
                    'remarks' => $record->remarks,
                ],
                'items' => $record->items,
                'totals' => [
                    'due_total' => $record->due_total,
                    'sub_total_received' => $record->sub_total_received,
                    'late_fee_received' => $record->late_fee_received,
                    'advance_received' => $record->advance_received,
                    'old_advance_adjusted' => $record->old_advance_received,
                    'amount_received' => $record->amount_received,
                    'amount_in_words' => $this->convertAmountToWords($record->amount_received),
                ],
            ],
        ]);
    }

    /**
     * Render standalone printable official receipt for a daily collection voucher.
     */
    public function printReceipt(Request $request, int $id)
    {
        $record = $this->findChallanWithSession($id, $request->input('session'));
        if (!$record) {
            return redirect()
                ->route('backend.dailycollection.index')
                ->with('error', 'Receipt voucher #' . $id . ' not found or has been deleted.');
        }

        return view('backend.DailyCollection.print_receipt', [
            'receipt' => $record,
            'amountInWords' => $this->convertAmountToWords($record->amount_received),
        ]);
    }

    /**
     * Extract normalized filter inputs, preserving ?year=YYYY compatibility.
     */
    protected function extractFilters(Request $request): array
    {
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));
        $year = trim((string) $request->input('year', ''));

        if ($year !== '' && is_numeric($year) && $fromDate === '' && $toDate === '') {
            $startYear = (int) $year;
            $fromDate = $startYear . '-04-01';
            $toDate = ($startYear + 1) . '-03-31';
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'year' => $year,
            'class_name' => trim((string) $request->input('class_name', '')),
            'section_name' => trim((string) $request->input('section_name', '')),
            'payment_mode' => trim((string) $request->input('payment_mode', '')),
            'fee_head' => trim((string) $request->input('fee_head', '')),
            'search' => trim((string) $request->input('search', '')),
        ];
    }

    /**
     * Fetch and filter challan receipts across target session databases.
     */
    protected function fetchFilteredCollections(array $filters, array $targetDatabases): Collection
    {
        $all = collect();

        foreach ($targetDatabases as $dbName) {
            $sessionRows = $this->withSessionDatabase($dbName, function (string $conn) use ($dbName) {
                if (!Schema::connection($conn)->hasTable('feesreceiptchallan')) {
                    return collect();
                }

                $rows = DB::connection($conn)
                    ->table('feesreceiptchallan')
                    ->where(function ($q) {
                        $q->whereNull('is_delete')->orWhere('is_delete', 0);
                    })
                    ->orderByDesc('id')
                    ->get();

                if ($rows->isEmpty()) {
                    return collect();
                }

                $studentIds = $rows->pluck('student_id')->filter()->unique()->values()->all();
                $studentsById = collect();
                if (!empty($studentIds) && Schema::connection($conn)->hasTable('student_registration')) {
                    $studentsById = DB::connection($conn)
                        ->table('student_registration')
                        ->whereIn('id', $studentIds)
                        ->get(['id', 'scholar_no', 'student_name', 'class_name', 'section_name', 'json_str'])
                        ->keyBy('id');
                }

                $gatewayMethods = $this->fetchGatewayMethodsForRows($conn, $rows);
                $paidOnlinePayments = $this->fetchPaidOnlinePaymentsForRows($conn);

                return $rows->map(function ($row) use ($dbName, $studentsById, $gatewayMethods, $paidOnlinePayments) {
                    $student = !empty($row->student_id) ? $studentsById->get($row->student_id) : null;
                    return $this->normalizeChallanRow($row, $dbName, $student, $gatewayMethods, $paidOnlinePayments);
                });
            });

            if ($sessionRows instanceof Collection) {
                $all = $all->concat($sessionRows);
            }
        }

        return $all->filter(function ($item) use ($filters) {
            if ($item->mode_category === 'online' && !$item->is_paid_online) {
                return false;
            }

            if ($filters['from_date'] !== '' || $filters['to_date'] !== '') {
                if (empty($item->normalized_date)) {
                    return false;
                }
                if ($filters['from_date'] !== '' && $item->normalized_date < $filters['from_date']) {
                    return false;
                }
                if ($filters['to_date'] !== '' && $item->normalized_date > $filters['to_date']) {
                    return false;
                }
            }

            if ($filters['class_name'] !== '') {
                $targetClass = strtolower(AcademicHelper::toRoman($filters['class_name']) ?: $filters['class_name']);
                $rowRoman = strtolower($item->roman_class);
                $rowRaw = strtolower($item->raw_class);
                if ($rowRoman !== $targetClass && $rowRaw !== strtolower($filters['class_name'])) {
                    return false;
                }
            }

            if ($filters['section_name'] !== '') {
                if (strcasecmp($item->section_name, $filters['section_name']) !== 0) {
                    return false;
                }
            }

            if ($filters['payment_mode'] !== '') {
                if (strcasecmp($item->payment_mode_key, $filters['payment_mode']) !== 0) {
                    return false;
                }
            }

            if ($filters['fee_head'] !== '') {
                $needle = strtoupper($filters['fee_head']);
                $hasHead = collect($item->head_names)->contains(fn($h) => strtoupper(trim($h)) === $needle);
                if (!$hasHead) {
                    return false;
                }
            }

            if ($filters['search'] !== '') {
                $q = strtolower($filters['search']);
                $haystack = strtolower(implode(' ', [
                    (string) $item->id,
                    (string) $item->scholar_no,
                    (string) $item->student_name,
                    (string) $item->father_name,
                    (string) $item->transaction_id,
                    (string) $item->gateway_payment_id,
                    (string) $item->payment_mode_display,
                ]));
                if (!str_contains($haystack, $q)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /**
     * Find a single challan voucher across sessions (or in a specific session DB).
     */
    protected function findChallanWithSession(int $id, ?string $preferredSession = null): ?object
    {
        $availableSessions = $this->discoverAvailableSessions();
        $candidates = array_keys($availableSessions);

        if ($preferredSession && isset($availableSessions[$preferredSession])) {
            array_unshift($candidates, $preferredSession);
            $candidates = array_values(array_unique($candidates));
        }

        foreach ($candidates as $dbName) {
            $found = $this->withSessionDatabase($dbName, function (string $conn) use ($id, $dbName) {
                if (!Schema::connection($conn)->hasTable('feesreceiptchallan')) {
                    return null;
                }

                $row = DB::connection($conn)
                    ->table('feesreceiptchallan')
                    ->where('id', $id)
                    ->where(function ($q) {
                        $q->whereNull('is_delete')->orWhere('is_delete', 0);
                    })
                    ->first();

                if (!$row) {
                    return null;
                }

                $student = null;
                if (!empty($row->student_id) && Schema::connection($conn)->hasTable('student_registration')) {
                    $student = DB::connection($conn)
                        ->table('student_registration')
                        ->where('id', $row->student_id)
                        ->first(['id', 'scholar_no', 'student_name', 'class_name', 'section_name', 'json_str']);
                }

                $gatewayMethods = $this->fetchGatewayMethodsForRows($conn, collect([$row]));

                return $this->normalizeChallanRow($row, $dbName, $student, $gatewayMethods);
            });

            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Fetch Razorpay payment_method map keyed by razorpay_payment_id for challan rows.
     */
    protected function fetchGatewayMethodsForRows(string $conn, Collection $rows): Collection
    {
        try {
            if (!Schema::connection($conn)->hasTable('online_payment_gateway_meta')) {
                return collect();
            }

            $paymentIds = $rows->map(function ($row) {
                if (!empty($row->old_fee_rec_no) && str_contains((string) $row->old_fee_rec_no, '__')) {
                    $parts = explode('__', (string) $row->old_fee_rec_no, 2);
                    return trim($parts[1] ?? '');
                }
                return null;
            })->filter()->unique()->values()->all();

            if (empty($paymentIds)) {
                return collect();
            }

            return DB::connection($conn)
                ->table('online_payment_gateway_meta')
                ->whereIn('razorpay_payment_id', $paymentIds)
                ->pluck('payment_method', 'razorpay_payment_id');
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Fetch paid online fee payment references for the daily collection report.
     */
    protected function fetchPaidOnlinePaymentsForRows(string $conn): Collection
    {
        try {
            if (!Schema::connection($conn)->hasTable('student_online_fee_payments')) {
                return collect();
            }

            return DB::connection($conn)
                ->table('student_online_fee_payments')
                ->where('status', 'paid')
                ->get(['transaction_id', 'payment_gateway_transaction_id']);
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Normalize a raw feesreceiptchallan row with Roman class formatting, parsed items, and payment mode metadata.
     */
    protected function normalizeChallanRow(object $row, string $dbName, ?object $student, Collection $gatewayMethods, ?Collection $paidOnlinePayments = null): object
    {
        $json = json_decode($row->str_json ?? '{}', true) ?: [];
        $studentJson = $student ? (json_decode($student->json_str ?? '{}', true) ?: []) : [];

        // Extract student metadata safely without JSON quote artifacts
        $studentNameRaw = trim((string) ($row->name_student ?: ($student->student_name ?? '')));
        $studentName = $studentNameRaw !== '' ? ucwords(strtolower($studentNameRaw)) : 'N/A';

        $scholarNo = trim((string) ($json['name_scholarno'] ?? ($student->scholar_no ?? '')));
        if ($scholarNo === '' || strtolower($scholarNo) === 'null') {
            $scholarNo = '-';
        }

        $fatherRaw = $this->cleanQuoteArtifacts((string) ($json['name_father'] ?? ($studentJson['fathername'] ?? '')));
        $fatherName = $fatherRaw !== '' ? ucwords(strtolower($fatherRaw)) : '-';

        // Parse class & section cleanly and format class in Roman numerals
        $rawClassSection = $this->cleanQuoteArtifacts((string) ($json['name_classsection'] ?? ''));
        $rawClass = '';
        $sectionName = '';

        if ($rawClassSection !== '' && strtolower($rawClassSection) !== 'xyz') {
            if (preg_match('/^(.*?)\s*[\-|–|\|]\s*(.+)$/', $rawClassSection, $m)) {
                $rawClass = trim($m[1]);
                $sectionName = trim($m[2]);
            } elseif (preg_match('/^([^\s]+)\s+(.+)$/', $rawClassSection, $m)) {
                $rawClass = trim($m[1]);
                $sectionName = trim($m[2]);
            } else {
                $rawClass = $rawClassSection;
            }
        }

        if ($rawClass === '' && $student) {
            $rawClass = trim((string) ($student->class_name ?? ($studentJson['classname'] ?? '')));
        }
        if ($sectionName === '' && $student) {
            $sectionName = $this->cleanQuoteArtifacts((string) ($student->section_name ?? ($studentJson['section_name'] ?? '')));
        }

        $romanClass = AcademicHelper::toRoman($rawClass) ?: ($rawClass ?: '-');
        $classSectionDisplay = AcademicHelper::formatClassSection($rawClass, $sectionName) ?: $romanClass;

        // Parse transaction / Razorpay reference IDs when online
        $transactionId = trim((string) ($json['challan_id'] ?? ''));
        $gatewayPaymentId = '';
        if (!empty($row->old_fee_rec_no) && str_contains((string) $row->old_fee_rec_no, '__')) {
            [$parsedTxn, $parsedPay] = explode('__', (string) $row->old_fee_rec_no, 2);
            if ($transactionId === '') {
                $transactionId = trim($parsedTxn);
            }
            $gatewayPaymentId = trim($parsedPay);
        }

        $gatewayMethodRaw = $gatewayPaymentId !== '' ? ($gatewayMethods->get($gatewayPaymentId) ?? null) : null;
        $gatewayMethodLabel = $gatewayMethodRaw ? strtoupper(trim((string) $gatewayMethodRaw)) : null;

        // Parse payment mode
        $rawMode = trim((string) ($json['payment_by_select'] ?? ''));
        if ($rawMode === '' || strtolower($rawMode) === 'null') {
            $rawMode = 'Unspecified';
        }
        $paymentModeKey = $rawMode;
        $paymentModeDisplay = $gatewayMethodLabel
            ? "{$rawMode} ({$gatewayMethodLabel})"
            : $rawMode;

        $modeLower = strtolower($rawMode);
        if (in_array($modeLower, ['cash', 'cash in bank'], true)) {
            $modeCategory = 'cash';
        } elseif (
            in_array($modeLower, ['online', 'paytm', 'online pay', 'upi', 'netbanking', 'wallet'], true)
            || $gatewayPaymentId !== ''
            || strcasecmp((string) ($json['from_employee'] ?? ''), 'RAZORPAY') === 0
        ) {
            $modeCategory = 'online';
        } else {
            $modeCategory = 'other';
        }

        $isPaidOnline = false;
        if ($modeCategory === 'online') {
            $isPaidOnline = $paidOnlinePayments
                ? $paidOnlinePayments->contains(function ($payment) use ($transactionId, $gatewayPaymentId) {
                    $paidTransactionId = trim((string) ($payment->transaction_id ?? ''));
                    $paidGatewayId = trim((string) ($payment->payment_gateway_transaction_id ?? ''));

                    return (
                        $transactionId !== ''
                        && $paidTransactionId !== ''
                        && strcasecmp($transactionId, $paidTransactionId) === 0
                    ) || (
                        $gatewayPaymentId !== ''
                        && $paidGatewayId !== ''
                        && strcasecmp($gatewayPaymentId, $paidGatewayId) === 0
                    );
                })
                : false;
        }

        // Parse fee breakdown items and financials
        $parsedItems = $this->parseReceiptItems($json, $row->due_upto ?? null);
        $dueTotal = (float) ($json['total_dueamount'] ?? $json['grand_total_due'] ?? $parsedItems['due_sum']);
        $subTotalReceived = (float) ($json['sub_total_received'] ?? 0);
        $lateFeeReceived = (float) ($json['late_fees_rate_received'] ?? 0);
        $advanceReceived = (float) ($json['advance_received'] ?? 0);
        $oldAdvanceReceived = (float) ($json['old_advance_fees_received'] ?? 0);
        $grandTotalReceived = (float) ($json['grand_total_received'] ?? 0);
        $byCash = (float) ($json['by_cash'] ?? 0);

        $amountReceived = $grandTotalReceived > 0
            ? $grandTotalReceived
            : ($subTotalReceived > 0 ? $subTotalReceived : ($byCash > 0 ? $byCash : $parsedItems['paid_sum']));

        // Normalize payment date
        $rawDate = $json['payment_date'] ?? ($row->created_at ?? null);
        [$normalizedDate, $displayDate, $sortTs] = $this->parseDateValues($rawDate);

        $remarks = trim((string) ($json['received_amount_details_remarks'] ?? $json['fee_commitment_remarks'] ?? ''));

        return (object) [
            'id' => (int) $row->id,
            'student_id' => $row->student_id,
            'session_db' => $dbName,
            'session_label' => str_replace('_', '-', $dbName),
            'scholar_no' => $scholarNo,
            'student_name' => $studentName,
            'father_name' => $fatherName,
            'raw_class' => $rawClass,
            'roman_class' => $romanClass,
            'section_name' => $sectionName ?: '-',
            'class_section_display' => $classSectionDisplay,
            'items' => $parsedItems['items'],
            'head_names' => $parsedItems['head_names'],
            'due_total' => $dueTotal,
            'sub_total_received' => $subTotalReceived,
            'late_fee_received' => $lateFeeReceived,
            'advance_received' => $advanceReceived,
            'old_advance_received' => $oldAdvanceReceived,
            'amount_received' => $amountReceived,
            'payment_mode_key' => $paymentModeKey,
            'payment_mode_display' => $paymentModeDisplay,
            'mode_category' => $modeCategory,
            'is_paid_online' => $isPaidOnline,
            'gateway_method_label' => $gatewayMethodLabel,
            'transaction_id' => $transactionId,
            'gateway_payment_id' => $gatewayPaymentId,
            'raw_payment_date' => $rawDate,
            'normalized_date' => $normalizedDate,
            'payment_date_display' => $displayDate,
            'sort_timestamp' => $sortTs,
            'remarks' => $remarks,
        ];
    }

    /**
     * Parse str_json comma-separated fee heads, late fees, and advance into clean line items.
     */
    protected function parseReceiptItems(array $json, ?string $fallbackTerm = null): array
    {
        $headNames = array_map('trim', explode(',', (string) ($json['head_name'] ?? '')));
        $headDue = array_map('trim', explode(',', (string) ($json['head_due_amount'] ?? '')));
        $headRec = array_map('trim', explode(',', (string) ($json['head_rec_ammount'] ?? ($json['head_rec_amount'] ?? ''))));
        $headTerms = array_map('trim', explode(',', (string) ($json['term_str'] ?? '')));

        $items = [];
        $uniqueHeads = [];
        $dueSum = 0.0;
        $paidSum = 0.0;

        $count = max(count($headNames), count($headRec));
        for ($i = 0; $i < $count; $i++) {
            $name = strtoupper(trim($headNames[$i] ?? ''));
            $recAmt = (float) ($headRec[$i] ?? 0);
            $dueAmt = (float) ($headDue[$i] ?? $recAmt);
            $term = trim($headTerms[$i] ?? '') ?: '-';

            if ($name !== '' && ($recAmt > 0 || $dueAmt > 0)) {
                $items[] = [
                    'head_name' => $name,
                    'term' => $term,
                    'due_amount' => $dueAmt,
                    'paid_amount' => $recAmt,
                ];
                $uniqueHeads[$name] = $name;
                $dueSum += $dueAmt;
                $paidSum += $recAmt;
            }
        }

        $lateFee = (float) ($json['late_fees_rate_received'] ?? 0);
        if ($lateFee > 0) {
            $items[] = [
                'head_name' => 'LATE FEES',
                'term' => '-',
                'due_amount' => (float) ($json['late_fees_rate_due'] ?? $lateFee),
                'paid_amount' => $lateFee,
            ];
            $uniqueHeads['LATE FEES'] = 'LATE FEES';
            $paidSum += $lateFee;
        }

        $advance = (float) ($json['advance_received'] ?? 0);
        if ($advance > 0) {
            $items[] = [
                'head_name' => 'ADVANCE FEES',
                'term' => '-',
                'due_amount' => $advance,
                'paid_amount' => $advance,
            ];
            $uniqueHeads['ADVANCE FEES'] = 'ADVANCE FEES';
            $paidSum += $advance;
        }

        $fallbackAmt = (float) ($json['sub_total_received'] ?? $json['by_cash'] ?? 0);
        if (empty($items) && $fallbackAmt > 0) {
            $items[] = [
                'head_name' => 'FEES RECEIVED',
                'term' => $fallbackTerm ?: '-',
                'due_amount' => $fallbackAmt,
                'paid_amount' => $fallbackAmt,
            ];
            $uniqueHeads['FEES RECEIVED'] = 'FEES RECEIVED';
            $paidSum = $fallbackAmt;
        }

        return [
            'items' => $items,
            'head_names' => array_values($uniqueHeads),
            'due_sum' => $dueSum,
            'paid_sum' => $paidSum,
        ];
    }

    /**
     * Compute KPI totals and payment-mode breakdown for filtered collections.
     */
    protected function computeSummary(Collection $collections): array
    {
        $cashItems = $collections->where('mode_category', 'cash');
        $onlineItems = $collections->where('mode_category', 'online');
        $otherItems = $collections->where('mode_category', 'other');

        $modeBreakdown = $collections
            ->groupBy('payment_mode_display')
            ->map(function (Collection $group, string $label) {
                return [
                    'label' => $label,
                    'count' => $group->count(),
                    'total' => (float) $group->sum('amount_received'),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();

        return [
            'total_vouchers' => $collections->count(),
            'total_collected' => (float) $collections->sum('amount_received'),
            'cash_total' => (float) $cashItems->sum('amount_received'),
            'cash_count' => $cashItems->count(),
            'online_total' => (float) $onlineItems->sum('amount_received'),
            'online_count' => $onlineItems->count(),
            'other_total' => (float) $otherItems->sum('amount_received'),
            'other_count' => $otherItems->count(),
            'mode_breakdown' => $modeBreakdown,
        ];
    }

    /**
     * Sort normalized collections by date, voucher ID, or amount.
     */
    protected function sortCollections(Collection $collections, string $sortBy, string $sortDir): Collection
    {
        $desc = $sortDir !== 'asc';

        return $collections->sort(function ($a, $b) use ($sortBy, $desc) {
            if ($sortBy === 'amount') {
                $cmp = $a->amount_received <=> $b->amount_received;
            } elseif ($sortBy === 'id') {
                $cmp = $a->id <=> $b->id;
            } else {
                $cmp = ($a->sort_timestamp ?: 0) <=> ($b->sort_timestamp ?: 0);
                if ($cmp === 0) {
                    $cmp = $a->id <=> $b->id;
                }
            }

            return $desc ? -$cmp : $cmp;
        })->values();
    }

    /**
     * Discover available session databases having feesreceiptchallan table.
     */
    protected function discoverAvailableSessions(): array
    {
        $sessions = [];

        try {
            $dbs = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($dbs as $dbObj) {
                $dbName = array_values((array) $dbObj)[0];
                if (preg_match('/^\d{4}_\d{4}$/', $dbName)) {
                    $hasTable = $this->withSessionDatabase($dbName, fn($conn) => Schema::connection($conn)->hasTable('feesreceiptchallan'));
                    if ($hasTable) {
                        $sessions[$dbName] = str_replace('_', '-', $dbName);
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback when SHOW DATABASES is restricted on shared hosting
        }

        if (empty($sessions)) {
            foreach (['dynamic', 'mysql'] as $conn) {
                $dbName = Config::get("database.connections.{$conn}.database");
                if ($dbName && !isset($sessions[$dbName])) {
                    try {
                        if (Schema::connection($conn)->hasTable('feesreceiptchallan')) {
                            $sessions[$dbName] = str_replace('_', '-', $dbName);
                        }
                    } catch (\Throwable $e) {
                        // Ignore
                    }
                }
            }
        }

        krsort($sessions);
        return $sessions;
    }

    protected function resolveDefaultSession(Request $request, array $availableSessions): string
    {
        $loggedSession = null;

        if ($request->hasSession()) {
            $loggedSession = $request->session()->get('selectedYear')
                ?: $request->session()->get('db_names');
        }

        $loggedSession = $loggedSession ?: $request->cookie('selectedYear');

        if (is_string($loggedSession)) {
            $loggedSession = trim($loggedSession);
            if (isset($availableSessions[$loggedSession])) {
                return $loggedSession;
            }
        }

        $mysqlDb = Config::get('database.connections.mysql.database');
        if ($mysqlDb && isset($availableSessions[$mysqlDb])) {
            return $mysqlDb;
        }

        return !empty($availableSessions) ? (string) array_key_first($availableSessions) : 'all';
    }

    protected function resolveTargetDatabases(?string $selectedSession, array $availableSessions): array
    {
        if ($selectedSession === 'all' || empty($selectedSession)) {
            return array_keys($availableSessions);
        }

        if (isset($availableSessions[$selectedSession])) {
            return [$selectedSession];
        }

        return array_keys($availableSessions);
    }

    /**
     * Build dropdown options (Roman classes, sections, payment modes, fee heads) across target DBs.
     */
    protected function getFilterDropdownOptions(array $targetDatabases): array
    {
        $classes = collect();
        $sections = collect();
        $modes = collect();
        $heads = collect();

        foreach ($targetDatabases as $dbName) {
            $this->withSessionDatabase($dbName, function (string $conn) use (&$classes, &$sections, &$modes, &$heads) {
                if (Schema::connection($conn)->hasTable('student_registration')) {
                    $regClasses = DB::connection($conn)
                        ->table('student_registration')
                        ->whereNotNull('class_name')
                        ->where('class_name', '!=', '')
                        ->where('class_name', '!=', 'xyz')
                        ->distinct()
                        ->pluck('class_name')
                        ->map(fn($c) => AcademicHelper::toRoman($c) ?: $c);
                    $classes = $classes->concat($regClasses);

                    $secs = DB::connection($conn)
                        ->table('student_registration')
                        ->whereNotNull('section_name')
                        ->where('section_name', '!=', '')
                        ->distinct()
                        ->pluck('section_name')
                        ->map(fn($s) => $this->cleanQuoteArtifacts((string) $s));
                    $sections = $sections->concat($secs);
                }

                if (Schema::connection($conn)->hasTable('feesreceiptchallan')) {
                    $dbModes = DB::connection($conn)
                        ->select("SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(str_json, '$.payment_by_select')) as m FROM feesreceiptchallan WHERE is_delete IS NULL OR is_delete = 0");
                    foreach ($dbModes as $mRow) {
                        $val = trim((string) ($mRow->m ?? ''));
                        if ($val === '' || strtolower($val) === 'null') {
                            $val = 'Unspecified';
                        }
                        $modes->push($val);
                    }

                    $headStrings = DB::connection($conn)
                        ->table('feesreceiptchallan')
                        ->where(function ($q) {
                            $q->whereNull('is_delete')->orWhere('is_delete', 0);
                        })
                        ->orderByDesc('id')
                        ->limit(500)
                        ->pluck('str_json');

                    foreach ($headStrings as $jsonStr) {
                        $decoded = json_decode((string) $jsonStr, true);
                        if (!empty($decoded['head_name'])) {
                            foreach (explode(',', (string) $decoded['head_name']) as $h) {
                                $cleanH = strtoupper(trim($h));
                                if ($cleanH !== '') {
                                    $heads->push($cleanH);
                                }
                            }
                        }
                    }
                }
            });
        }

        return [
            'classes' => $classes->filter()->unique()->values(),
            'sections' => $sections->filter()->unique()->sort()->values(),
            'paymentModes' => $modes->filter()->unique()->sort()->values(),
            'feeHeads' => $heads->filter()->unique()->sort()->values(),
        ];
    }

    /**
     * Execute a callback against a specific session database safely without altering default mysql connection.
     */
    protected function withSessionDatabase(string $dbName, callable $callback)
    {
        if (Config::get('database.connections.mysql.database') === $dbName) {
            return $callback('mysql');
        }

        $connName = 'dynamic';
        $original = Config::get("database.connections.{$connName}");
        if ($original && ($original['database'] ?? null) === $dbName) {
            return $callback($connName);
        }

        $config = $original ?: Config::get('database.connections.mysql');
        $config['database'] = $dbName;

        Config::set("database.connections.{$connName}", $config);
        DB::purge($connName);

        try {
            return $callback($connName);
        } finally {
            if ($original) {
                Config::set("database.connections.{$connName}", $original);
                DB::purge($connName);
            }
        }
    }

    protected function cleanQuoteArtifacts(string $value): string
    {
        $cleaned = str_replace(['"', "'", '\\'], '', $value);
        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');
    }

    /**
     * Parse mixed date formats into [Y-m-d, d M Y (time if present), timestamp].
     */
    protected function parseDateValues(?string $raw): array
    {
        $rawStr = trim((string) $raw);
        if ($rawStr === '' || strtolower($rawStr) === 'null') {
            return [null, 'N/A', 0];
        }

        try {
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $rawStr)) {
                $dt = Carbon::createFromFormat('d-m-Y', $rawStr)->startOfDay();
                return [$dt->format('Y-m-d'), $dt->format('d M Y'), $dt->timestamp];
            }

            $dt = Carbon::parse($rawStr);
            $hasTime = (bool) preg_match('/\d{2}:\d{2}/', $rawStr);
            $display = $hasTime ? $dt->format('d M Y, h:i A') : $dt->format('d M Y');
            return [$dt->format('Y-m-d'), $display, $dt->timestamp];
        } catch (\Throwable $e) {
            return [null, $rawStr, 0];
        }
    }

    /**
     * Convert numeric rupee amount into Indian English words.
     */
    protected function convertAmountToWords(float $number): string
    {
        $whole = (int) round($number);
        if ($whole <= 0) {
            return 'Zero Rupees Only';
        }

        $ones = [
            '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
        ];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $toWords = function (int $n) use (&$toWords, $ones, $tens): string {
            if ($n < 20) {
                return $ones[$n];
            }
            if ($n < 100) {
                return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
            }
            if ($n < 1000) {
                return trim($ones[intdiv($n, 100)] . ' Hundred ' . $toWords($n % 100));
            }
            if ($n < 100000) {
                return trim($toWords(intdiv($n, 1000)) . ' Thousand ' . $toWords($n % 1000));
            }
            if ($n < 10000000) {
                return trim($toWords(intdiv($n, 100000)) . ' Lakh ' . $toWords($n % 100000));
            }
            return trim($toWords(intdiv($n, 10000000)) . ' Crore ' . $toWords($n % 10000000));
        };

        return trim($toWords($whole)) . ' Rupees Only';
    }
}
