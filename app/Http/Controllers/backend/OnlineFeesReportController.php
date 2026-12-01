<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use App\Services\PaymentGatewayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OnlineFeesReportController extends Controller
{
    protected PaymentGatewayService $gatewayService;

    public function __construct(PaymentGatewayService $gatewayService)
    {
        $this->gatewayService = $gatewayService;
    }

    /**
     * Display the Advanced Online Fees Collection Report.
     */
    public function index(Request $request)
    {
        $availableSessions = $this->discoverAvailableSessions();
        $defaultSession = $this->resolveDefaultSession($availableSessions);
        $selectedSession = $request->input('session', $defaultSession);

        $targetDatabases = $this->resolveTargetDatabases($selectedSession, $availableSessions);
        $dropdownOptions = $this->getFilterDropdownOptions($targetDatabases);

        $allTransactions = $this->fetchFilteredTransactions($request, $targetDatabases);
        $summary = $this->buildSummaryMetrics($allTransactions);
        $dateWiseSummary = $this->buildPeriodSummary($allTransactions, 'Y-m-d', 'd M Y');
        $monthWiseSummary = $this->buildPeriodSummary($allTransactions, 'Y-m', 'F Y');

        $sortBy = $request->input('sort_by', 'payment_date');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $sortedTransactions = $this->sortTransactions($allTransactions, $sortBy, $sortDir);

        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $currentPage = Paginator::resolveCurrentPage('page');
        $pageItems = $sortedTransactions->slice(($currentPage - 1) * $perPage, $perPage)->values();

        // Automatically enrich visible unsynced rows with Razorpay payment method & status,
        // and attach itemized fee components for inline expand (+) rows.
        $this->autoEnrichPageItems($pageItems);
        $this->attachPageBreakdownItems($pageItems);

        $transactions = new LengthAwarePaginator(
            $pageItems,
            $sortedTransactions->count(),
            $perPage,
            $currentPage,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );
        $transactions->appends($request->query());

        return view('backend.online_fees_report.index', [
            'transactions' => $transactions,
            'summary' => $summary,
            'dateWiseSummary' => $dateWiseSummary,
            'monthWiseSummary' => $monthWiseSummary,
            'availableSessions' => $availableSessions,
            'selectedSession' => $selectedSession,
            'classes' => $dropdownOptions['classes'],
            'sections' => $dropdownOptions['sections'],
            'paymentMethods' => $dropdownOptions['paymentMethods'],
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'perPage' => $perPage,
            'activeTab' => $request->input('view_tab', 'transactions'),
        ]);
    }

    /**
     * Export filtered transactions to Excel-compatible CSV (UTF-8 BOM).
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $availableSessions = $this->discoverAvailableSessions();
        $defaultSession = $this->resolveDefaultSession($availableSessions);
        $selectedSession = $request->input('session', $defaultSession);
        $targetDatabases = $this->resolveTargetDatabases($selectedSession, $availableSessions);

        $allTransactions = $this->fetchFilteredTransactions($request, $targetDatabases);
        $sortBy = $request->input('sort_by', 'payment_date');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $rows = $this->sortTransactions($allTransactions, $sortBy, $sortDir);

        $filename = 'online_fees_collection_report_' . now()->format('Y-m-d_His') . '.csv';

        return new StreamedResponse(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel rendering
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Sr. No.',
                'Payment Date & Time',
                'Academic Session',
                'Receipt Number',
                'Transaction ID',
                'Razorpay Payment ID',
                'Razorpay Order ID',
                'Student Name',
                'Scholar No.',
                'Class',
                'Section',
                'Fee Type / Description',
                'Total Fee Amount (INR)',
                'Amount Paid (INR)',
                'Late Fee (INR)',
                'Discount (%)',
                'Payment Method',
                'Payment Status',
            ]);

            foreach ($rows as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row->effective_datetime ? Carbon::parse($row->effective_datetime)->format('d-m-Y h:i A') : 'N/A',
                    $row->session_label,
                    $row->receipt_number ?: 'N/A',
                    $row->transaction_id,
                    $row->razorpay_payment_id ?: 'N/A',
                    $row->order_id ?: 'N/A',
                    $row->student_name,
                    $row->admission_no ?: 'N/A',
                    $row->class_name ?: 'N/A',
                    $row->section_name ?: 'N/A',
                    $row->fee_description,
                    number_format((float) $row->total_fee_amount, 2, '.', ''),
                    number_format((float) $row->amount_paid, 2, '.', ''),
                    number_format((float) $row->total_late_fee, 2, '.', ''),
                    (int) $row->max_discount,
                    $row->effective_method_label,
                    strtoupper($row->effective_status),
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Return full details of a single transaction for modal view (including gateway metadata).
     */
    public function transactionDetails(Request $request, string $transactionId)
    {
        $availableSessions = $this->discoverAvailableSessions();
        $sessionDb = $request->input('session');
        $dbsToSearch = ($sessionDb && isset($availableSessions[$sessionDb]))
            ? [$sessionDb]
            : array_keys($availableSessions);

        foreach ($dbsToSearch as $dbName) {
            $detail = $this->withSessionDatabase($dbName, function (string $conn) use ($dbName, $transactionId) {
                if (!Schema::connection($conn)->hasTable('student_online_fee_payments')) {
                    return null;
                }

                $items = DB::connection($conn)
                    ->table('student_online_fee_payments')
                    ->where('transaction_id', $transactionId)
                    ->orderBy('id')
                    ->get();

                if ($items->isEmpty()) {
                    return null;
                }

                $first = $items->first();
                $student = DB::connection($conn)
                    ->table('student_registration')
                    ->where('id', $first->student_id)
                    ->first();

                $gatewayPaymentId = $items->pluck('payment_gateway_transaction_id')->filter()->first();
                $orderId = property_exists($first, 'order_id') ? $items->pluck('order_id')->filter()->first() : null;

                $receipt = $this->findSingleReceipt($conn, $transactionId, $gatewayPaymentId);
                $meta = $this->getOrFetchGatewayMeta($conn, $transactionId, $gatewayPaymentId, $orderId);

                $studentJson = ($student && !empty($student->json_str)) ? json_decode($student->json_str, true) : [];
                $receiptJson = ($receipt && !empty($receipt->str_json)) ? json_decode($receipt->str_json, true) : [];

                $sectionName = $student->section_name ?? ($studentJson['section_name'] ?? null);
                $studentName = $student->student_name ?? ($receipt->name_student ?? ('Student #' . $first->student_id));
                $scholarNo = $student->scholar_no ?? ($receiptJson['name_scholarno'] ?? null);
                $className = $student->class_name ?? null;

                if (!$className && !empty($receiptJson['name_classsection'])) {
                    $className = trim(explode(' ', str_replace('"', '', $receiptJson['name_classsection']))[0] ?? '');
                }

                $effectiveStatus = $this->resolveEffectiveStatus($first->status, $meta->gateway_status ?? null);
                $effectiveMethod = $this->resolveEffectiveMethod($meta->payment_method ?? null, $receiptJson['payment_by_select'] ?? null);

                return [
                    'transaction_id' => $transactionId,
                    'academic_session' => str_replace('_', '-', $dbName),
                    'db_name' => $dbName,
                    'student' => [
                        'id' => $first->student_id,
                        'name' => $studentName,
                        'admission_no' => $scholarNo ?: 'N/A',
                        'class_name' => $className ?: 'N/A',
                        'section_name' => $sectionName ?: 'N/A',
                        'father_name' => trim(str_replace('"', '', $studentJson['fathername'] ?? ($receiptJson['name_father'] ?? ''))) ?: 'N/A',
                        'mobile' => $student->mobile_number ?? $student->phone_number ?? ($meta->contact ?? 'N/A'),
                    ],
                    'payment' => [
                        'status' => $effectiveStatus,
                        'db_status' => $first->status,
                        'gateway_status' => $meta->gateway_status ?? null,
                        'method' => $effectiveMethod,
                        'method_detail' => $meta->method_detail ?? null,
                        'razorpay_payment_id' => $gatewayPaymentId ?: ($meta->razorpay_payment_id ?? null),
                        'razorpay_order_id' => $orderId ?: ($meta->razorpay_order_id ?? null),
                        'receipt_number' => $receipt ? (!empty($receipt->recpt_chain) ? $receipt->recpt_chain : 'RCP-' . $receipt->id) : null,
                        'receipt_id' => $receipt->id ?? null,
                        'payment_date' => $first->payment_date ? Carbon::parse($first->payment_date)->format('d M Y, h:i A') : null,
                        'created_at' => $first->created_at ? Carbon::parse($first->created_at)->format('d M Y, h:i A') : null,
                        'settlement_date' => $first->settlement_date ? Carbon::parse($first->settlement_date)->format('d M Y, h:i A') : null,
                        'total_fee_amount' => (float) $items->sum('fees_due'),
                        'amount_paid' => $effectiveStatus === 'paid' ? (float) $items->sum('allocated_amount') : 0.0,
                        'refunded_amount' => $effectiveStatus === 'refunded' ? (float) $items->sum('allocated_amount') : (float) ($meta->amount_refunded ?? 0),
                        'total_late_fee' => (float) $items->sum('late_fee'),
                        'discount_percent' => (int) $items->max('discount'),
                        'razorpay_fee' => $meta->razorpay_fee ?? null,
                        'razorpay_tax' => $meta->razorpay_tax ?? null,
                        'payer_email' => $meta->email ?? null,
                        'payer_contact' => $meta->contact ?? null,
                        'error_code' => $meta->error_code ?? null,
                        'error_description' => $meta->error_description ?? null,
                    ],
                    'items' => $items->map(function ($item) {
                        return [
                            'fee_account' => $item->fee_account,
                            'fee_term' => $item->fee_term,
                            'fees_due' => (float) $item->fees_due,
                            'allocated_amount' => (float) $item->allocated_amount,
                            'late_fee' => (float) $item->late_fee,
                            'discount' => (int) $item->discount,
                        ];
                    })->values(),
                ];
            });

            if ($detail !== null) {
                return response()->json(['success' => true, 'data' => $detail]);
            }
        }

        return response()->json(['success' => false, 'message' => 'Transaction record not found.'], 404);
    }

    /**
     * Sync missing payment method & gateway status (including failed/refunded) from Razorpay API.
     */
    public function syncGatewayDetails(Request $request)
    {
        $availableSessions = $this->discoverAvailableSessions();
        $defaultSession = $this->resolveDefaultSession($availableSessions);
        $selectedSession = $request->input('session', $defaultSession);
        $targetDatabases = $this->resolveTargetDatabases($selectedSession, $availableSessions);

        $syncedCount = 0;
        $updatedFailedCount = 0;
        $limit = 25;

        foreach ($targetDatabases as $dbName) {
            if ($syncedCount >= $limit) {
                break;
            }

            $this->withSessionDatabase($dbName, function (string $conn) use (&$syncedCount, &$updatedFailedCount, $limit) {
                if (!Schema::connection($conn)->hasTable('student_online_fee_payments') || !Schema::connection($conn)->hasTable('online_payment_gateway_meta')) {
                    return;
                }

                $hasOrderId = Schema::connection($conn)->hasColumn('student_online_fee_payments', 'order_id');
                $selects = [
                    'p.transaction_id',
                    DB::raw("MAX(NULLIF(p.payment_gateway_transaction_id, '')) as gw_id"),
                    DB::raw('MAX(p.status) as db_status'),
                ];
                if ($hasOrderId) {
                    $selects[] = DB::raw("MAX(NULLIF(p.order_id, '')) as order_id");
                }

                $candidates = DB::connection($conn)
                    ->table('student_online_fee_payments as p')
                    ->leftJoin('online_payment_gateway_meta as m', 'p.transaction_id', '=', 'm.transaction_id')
                    ->whereNull('m.id')
                    ->where(function ($q) use ($hasOrderId) {
                        $q->where(function ($inner) {
                            $inner->whereNotNull('p.payment_gateway_transaction_id')
                                ->where('p.payment_gateway_transaction_id', '!=', '');
                        });
                        if ($hasOrderId) {
                            $q->orWhere(function ($inner) {
                                $inner->whereNotNull('p.order_id')
                                    ->where('p.order_id', '!=', '');
                            });
                        }
                    })
                    ->select($selects)
                    ->groupBy('p.transaction_id')
                    ->orderByDesc(DB::raw('MAX(p.id)'))
                    ->limit($limit - $syncedCount)
                    ->get();

                foreach ($candidates as $cand) {
                    $meta = $this->getOrFetchGatewayMeta(
                        $conn,
                        $cand->transaction_id,
                        $cand->gw_id ?? null,
                        $cand->order_id ?? null
                    );

                    if ($meta) {
                        $syncedCount++;
                        if (($meta->gateway_status ?? '') === 'failed') {
                            $updatedFailedCount++;
                        }
                    }
                }
            });
        }

        return response()->json([
            'success' => true,
            'synced_count' => $syncedCount,
            'failed_detected' => $updatedFailedCount,
            'message' => $syncedCount > 0
                ? "Synced {$syncedCount} transaction(s) with Razorpay metadata" . ($updatedFailedCount > 0 ? " ({$updatedFailedCount} failed attempt(s) identified)." : '.')
                : 'All eligible transactions with Razorpay IDs are already synced.',
        ]);
    }

    /* -------------------------------------------------------------------------- */
    /* Query & Aggregation Helpers                                                */
    /* -------------------------------------------------------------------------- */

    protected function fetchFilteredTransactions(Request $request, array $targetDatabases): Collection
    {
        $all = collect();

        foreach ($targetDatabases as $dbName) {
            $rows = $this->withSessionDatabase($dbName, function (string $conn) use ($dbName) {
                if (!Schema::connection($conn)->hasTable('student_online_fee_payments')) {
                    return collect();
                }

                $hasOrderId = Schema::connection($conn)->hasColumn('student_online_fee_payments', 'order_id');
                $hasMeta = Schema::connection($conn)->hasTable('online_payment_gateway_meta');

                $query = DB::connection($conn)
                    ->table('student_online_fee_payments as p')
                    ->leftJoin('student_registration as s', 'p.student_id', '=', 's.id');

                if ($hasMeta) {
                    $query->leftJoin('online_payment_gateway_meta as m', 'p.transaction_id', '=', 'm.transaction_id');
                }

                $selects = [
                    'p.transaction_id',
                    DB::raw('MAX(p.student_id) as student_id'),
                    DB::raw("MAX(NULLIF(p.payment_gateway_transaction_id, '')) as razorpay_payment_id"),
                    DB::raw('MAX(p.status) as db_status'),
                    DB::raw('MAX(p.payment_date) as payment_date'),
                    DB::raw('MIN(p.created_at) as created_at'),
                    DB::raw('MAX(p.settlement_date) as settlement_date'),
                    DB::raw('SUM(p.fees_due) as total_fee_amount'),
                    DB::raw('SUM(p.allocated_amount) as allocated_sum'),
                    DB::raw('SUM(p.late_fee) as total_late_fee'),
                    DB::raw('MAX(p.discount) as max_discount'),
                    DB::raw('MAX(p.lumsum) as is_lumsum'),
                    DB::raw('COUNT(*) as item_count'),
                    DB::raw("GROUP_CONCAT(DISTINCT p.fee_account ORDER BY p.id SEPARATOR ', ') as fee_heads_summary"),
                    DB::raw("GROUP_CONCAT(CONCAT(p.fee_account, ' (', p.fee_term, ')') ORDER BY p.id SEPARATOR ', ') as fee_description"),
                    DB::raw('MAX(s.student_name) as reg_student_name'),
                    DB::raw('MAX(s.scholar_no) as reg_scholar_no'),
                    DB::raw('MAX(s.class_name) as reg_class_name'),
                    DB::raw("MAX(COALESCE(NULLIF(s.section_name, ''), JSON_UNQUOTE(JSON_EXTRACT(s.json_str, '$.section_name')))) as reg_section_name"),
                    DB::raw('MAX(s.session_name) as reg_session_name'),
                ];

                if ($hasOrderId) {
                    $selects[] = DB::raw("MAX(NULLIF(p.order_id, '')) as order_id");
                } else {
                    $selects[] = DB::raw('NULL as order_id');
                }

                if ($hasMeta) {
                    $selects[] = DB::raw('MAX(m.gateway_status) as gateway_status');
                    $selects[] = DB::raw('MAX(m.payment_method) as meta_payment_method');
                    $selects[] = DB::raw('MAX(m.method_detail) as method_detail');
                    $selects[] = DB::raw('MAX(m.razorpay_payment_id) as meta_payment_id');
                    $selects[] = DB::raw('MAX(m.razorpay_order_id) as meta_order_id');
                    $selects[] = DB::raw('MAX(m.error_description) as error_description');
                } else {
                    $selects[] = DB::raw('NULL as gateway_status');
                    $selects[] = DB::raw('NULL as meta_payment_method');
                    $selects[] = DB::raw('NULL as method_detail');
                    $selects[] = DB::raw('NULL as meta_payment_id');
                    $selects[] = DB::raw('NULL as meta_order_id');
                    $selects[] = DB::raw('NULL as error_description');
                }

                $grouped = $query->select($selects)->groupBy('p.transaction_id')->get();
                if ($grouped->isEmpty()) {
                    return collect();
                }

                // Batch fetch matching receipts from feesreceiptchallan
                $receiptsMap = $this->batchLoadReceipts($conn, $grouped);

                return $grouped->map(function ($row) use ($dbName, $receiptsMap) {
                    $gwId = $row->razorpay_payment_id ?: $row->meta_payment_id;
                    $orderId = $row->order_id ?: $row->meta_order_id;
                    $oldKey = $gwId ? ($row->transaction_id . '__' . $gwId) : null;
                    $frc = ($oldKey && isset($receiptsMap['byOld'][$oldKey]))
                        ? $receiptsMap['byOld'][$oldKey]
                        : ($receiptsMap['byChallan'][$row->transaction_id] ?? null);

                    $frcJson = ($frc && !empty($frc->str_json)) ? json_decode($frc->str_json, true) : [];

                    $studentName = $row->reg_student_name ?: ($frc->name_student ?? ('Student #' . $row->student_id));
                    $admissionNo = $row->reg_scholar_no ?: ($frcJson['name_scholarno'] ?? null);
                    $className = $row->reg_class_name;
                    $sectionName = $row->reg_section_name;

                    if ((!$className || !$sectionName) && !empty($frcJson['name_classsection'])) {
                        $clean = trim(str_replace('"', '', $frcJson['name_classsection']));
                        $parts = preg_split('/\s+/', $clean, 2);
                        $className = $className ?: ($parts[0] ?? null);
                        $sectionName = $sectionName ?: ($parts[1] ?? null);
                    }

                    $effectiveStatus = $this->resolveEffectiveStatus($row->db_status, $row->gateway_status);
                    $effectiveMethod = $this->resolveEffectiveMethod($row->meta_payment_method, $frcJson['payment_by_select'] ?? null, $gwId);

                    $totalFee = (float) $row->total_fee_amount;
                    $allocSum = (float) $row->allocated_sum;
                    $amountPaid = $effectiveStatus === 'paid' ? $allocSum : 0.0;
                    $refundedAmount = $effectiveStatus === 'refunded' ? $allocSum : 0.0;

                    $effectiveDatetime = ($effectiveStatus === 'paid' || $effectiveStatus === 'refunded')
                        ? ($row->payment_date ?: $row->created_at)
                        : ($row->created_at ?: $row->payment_date);

                    return (object) [
                        'transaction_id' => $row->transaction_id,
                        'student_id' => $row->student_id,
                        'student_name' => $studentName,
                        'admission_no' => $admissionNo,
                        'class_name' => $className,
                        'section_name' => $sectionName,
                        'db_name' => $dbName,
                        'session_label' => str_replace('_', '-', $dbName),
                        'fee_heads_summary' => $row->fee_heads_summary ?: $row->fee_description,
                        'fee_description' => $row->fee_description,
                        'is_lumsum' => ((int) ($row->is_lumsum ?? 0)) === 1,
                        'item_count' => (int) $row->item_count,
                        'breakdown_items' => collect(),
                        'total_fee_amount' => $totalFee,
                        'allocated_sum' => $allocSum,
                        'amount_paid' => $amountPaid,
                        'refunded_amount' => $refundedAmount,
                        'total_late_fee' => (float) $row->total_late_fee,
                        'max_discount' => (int) $row->max_discount,
                        'db_status' => $row->db_status,
                        'gateway_status' => $row->gateway_status,
                        'effective_status' => $effectiveStatus,
                        'effective_method' => strtolower($effectiveMethod['code']),
                        'effective_method_label' => $effectiveMethod['label'],
                        'method_detail' => $row->method_detail,
                        'razorpay_payment_id' => $gwId,
                        'order_id' => $orderId,
                        'receipt_id' => $frc->id ?? null,
                        'receipt_number' => $frc ? (!empty($frc->recpt_chain) ? $frc->recpt_chain : 'RCP-' . $frc->id) : null,
                        'payment_date' => $row->payment_date,
                        'created_at' => $row->created_at,
                        'settlement_date' => $row->settlement_date,
                        'effective_datetime' => $effectiveDatetime,
                        'error_description' => $row->error_description,
                    ];
                });
            });

            $all = $all->concat($rows);
        }

        // Apply multi-criteria filters
        return $this->applyFilters($all, $request)->values();
    }

    protected function applyFilters(Collection $rows, Request $request): Collection
    {
        $fromDate = trim((string) $request->input('from_date', ''));
        $toDate = trim((string) $request->input('to_date', ''));
        $className = trim((string) $request->input('class_name', ''));
        $sectionName = trim((string) $request->input('section_name', ''));
        $studentName = trim((string) $request->input('student_name', ''));
        $admissionNo = trim((string) $request->input('admission_no', ''));
        $status = strtolower(trim((string) $request->input('status', 'all')));
        $paymentMethod = strtolower(trim((string) $request->input('payment_method', 'all')));
        $searchTxn = trim((string) $request->input('search_txn', ''));

        return $rows->filter(function ($row) use (
            $fromDate,
            $toDate,
            $className,
            $sectionName,
            $studentName,
            $admissionNo,
            $status,
            $paymentMethod,
            $searchTxn
        ) {
            if ($fromDate !== '' || $toDate !== '') {
                if (empty($row->effective_datetime)) {
                    return false;
                }
                $rowDate = substr((string) $row->effective_datetime, 0, 10);
                if ($fromDate !== '' && $rowDate < $fromDate) {
                    return false;
                }
                if ($toDate !== '' && $rowDate > $toDate) {
                    return false;
                }
            }

            if ($className !== '' && $className !== 'all') {
                if (strcasecmp((string) $row->class_name, $className) !== 0) {
                    return false;
                }
            }

            if ($sectionName !== '' && $sectionName !== 'all') {
                if (strcasecmp((string) $row->section_name, $sectionName) !== 0) {
                    return false;
                }
            }

            if ($studentName !== '') {
                if (stripos((string) $row->student_name, $studentName) === false) {
                    return false;
                }
            }

            if ($admissionNo !== '') {
                if (stripos((string) $row->admission_no, $admissionNo) === false) {
                    return false;
                }
            }

            if ($status !== '' && $status !== 'all') {
                if ($row->effective_status !== $status) {
                    return false;
                }
            }

            if ($paymentMethod !== '' && $paymentMethod !== 'all') {
                if ($row->effective_method !== $paymentMethod) {
                    return false;
                }
            }

            if ($searchTxn !== '') {
                $haystack = implode(' ', [
                    (string) $row->transaction_id,
                    (string) $row->razorpay_payment_id,
                    (string) $row->order_id,
                    (string) $row->receipt_number,
                ]);
                if (stripos($haystack, $searchTxn) === false) {
                    return false;
                }
            }

            return true;
        });
    }

    protected function buildSummaryMetrics(Collection $rows): array
    {
        $paid = $rows->where('effective_status', 'paid');
        $pending = $rows->where('effective_status', 'pending');
        $failed = $rows->where('effective_status', 'failed');
        $refunded = $rows->where('effective_status', 'refunded');

        return [
            'total_collection' => (float) $paid->sum('amount_paid'),
            'successful_count' => $paid->count(),
            'successful_amount' => (float) $paid->sum('amount_paid'),
            'pending_count' => $pending->count(),
            'pending_amount' => (float) $pending->sum('total_fee_amount'),
            'failed_count' => $failed->count(),
            'failed_amount' => (float) $failed->sum('total_fee_amount'),
            'refunded_count' => $refunded->count(),
            'refunded_amount' => (float) $refunded->sum('refunded_amount'),
            'total_transactions' => $rows->count(),
        ];
    }

    protected function buildPeriodSummary(Collection $rows, string $groupFormat, string $labelFormat): Collection
    {
        return $rows
            ->filter(fn($row) => !empty($row->effective_datetime))
            ->groupBy(function ($row) use ($groupFormat) {
                return Carbon::parse($row->effective_datetime)->format($groupFormat);
            })
            ->map(function (Collection $group, string $periodKey) use ($labelFormat) {
                $paid = $group->where('effective_status', 'paid');
                $pending = $group->where('effective_status', 'pending');
                $failed = $group->where('effective_status', 'failed');
                $refunded = $group->where('effective_status', 'refunded');

                return (object) [
                    'period_key' => $periodKey,
                    'period_label' => Carbon::parse($group->first()->effective_datetime)->format($labelFormat),
                    'total_transactions' => $group->count(),
                    'paid_count' => $paid->count(),
                    'paid_amount' => (float) $paid->sum('amount_paid'),
                    'pending_count' => $pending->count(),
                    'pending_amount' => (float) $pending->sum('total_fee_amount'),
                    'failed_count' => $failed->count(),
                    'failed_amount' => (float) $failed->sum('total_fee_amount'),
                    'refunded_count' => $refunded->count(),
                    'refunded_amount' => (float) $refunded->sum('refunded_amount'),
                ];
            })
            ->sortByDesc('period_key')
            ->values();
    }

    protected function sortTransactions(Collection $rows, string $sortBy, string $sortDir): Collection
    {
        $descending = $sortDir === 'desc';

        $callback = match ($sortBy) {
            'amount' => fn($r) => $r->effective_status === 'paid' ? $r->amount_paid : $r->total_fee_amount,
            'student_name' => fn($r) => strtolower((string) $r->student_name),
            default => fn($r) => (string) ($r->effective_datetime ?? ''),
        };

        return $descending
            ? $rows->sortByDesc($callback)->values()
            : $rows->sortBy($callback)->values();
    }

    protected function batchLoadReceipts(string $conn, Collection $grouped): array
    {
        $byOld = [];
        $byChallan = [];

        if (!Schema::connection($conn)->hasTable('feesreceiptchallan')) {
            return compact('byOld', 'byChallan');
        }

        $oldKeys = $grouped
            ->filter(fn($r) => !empty($r->razorpay_payment_id ?: $r->meta_payment_id))
            ->map(fn($r) => $r->transaction_id . '__' . ($r->razorpay_payment_id ?: $r->meta_payment_id))
            ->unique()
            ->values()
            ->all();

        if (!empty($oldKeys)) {
            foreach (array_chunk($oldKeys, 200) as $chunk) {
                $recs = DB::connection($conn)
                    ->table('feesreceiptchallan')
                    ->whereIn('old_fee_rec_no', $chunk)
                    ->where(function ($q) {
                        $q->whereNull('is_delete')->orWhere('is_delete', 0);
                    })
                    ->get(['id', 'student_id', 'recpt_chain', 'name_student', 'old_fee_rec_no', 'str_json']);

                foreach ($recs as $rec) {
                    $byOld[$rec->old_fee_rec_no] = $rec;
                    $json = json_decode($rec->str_json ?? '{}', true);
                    if (!empty($json['challan_id'])) {
                        $byChallan[$json['challan_id']] = $rec;
                    }
                }
            }
        }

        return compact('byOld', 'byChallan');
    }

    protected function findSingleReceipt(string $conn, string $transactionId, ?string $gatewayPaymentId)
    {
        if (!Schema::connection($conn)->hasTable('feesreceiptchallan')) {
            return null;
        }

        $query = DB::connection($conn)
            ->table('feesreceiptchallan')
            ->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            });

        if ($gatewayPaymentId) {
            $rec = (clone $query)->where('old_fee_rec_no', $transactionId . '__' . $gatewayPaymentId)->first();
            if ($rec) {
                return $rec;
            }
        }

        return $query->where('old_fee_rec_no', 'like', $transactionId . '__%')->first();
    }

    protected function getOrFetchGatewayMeta(string $conn, string $transactionId, ?string $paymentId, ?string $orderId)
    {
        $hasMetaTable = Schema::connection($conn)->hasTable('online_payment_gateway_meta');
        if ($hasMetaTable) {
            $existing = DB::connection($conn)
                ->table('online_payment_gateway_meta')
                ->where('transaction_id', $transactionId)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $paymentData = null;
        if (!empty($paymentId)) {
            $paymentData = $this->gatewayService->fetchPaymentDetails($paymentId);
        } elseif (!empty($orderId)) {
            $orderPayments = $this->gatewayService->fetchOrderPayments($orderId);
            if (!empty($orderPayments) && is_array($orderPayments)) {
                // Prefer captured/refunded over failed/created
                foreach ($orderPayments as $attempt) {
                    if (in_array($attempt['status'] ?? '', ['captured', 'refunded'], true)) {
                        $paymentData = $attempt;
                        break;
                    }
                }
                if (!$paymentData) {
                    $paymentData = end($orderPayments);
                }
            }
        }

        if (!$paymentData || !is_array($paymentData)) {
            return null;
        }

        $method = $paymentData['method'] ?? null;
        $methodDetail = $this->extractMethodDetail($paymentData);

        $record = [
            'transaction_id' => $transactionId,
            'razorpay_payment_id' => $paymentData['id'] ?? $paymentId,
            'razorpay_order_id' => $paymentData['order_id'] ?? $orderId,
            'gateway_status' => $paymentData['status'] ?? null,
            'payment_method' => $method,
            'method_detail' => $methodDetail,
            'email' => $paymentData['email'] ?? null,
            'contact' => $paymentData['contact'] ?? null,
            'razorpay_fee' => isset($paymentData['fee']) ? round(((float) $paymentData['fee']) / 100, 2) : null,
            'razorpay_tax' => isset($paymentData['tax']) ? round(((float) $paymentData['tax']) / 100, 2) : null,
            'amount_refunded' => isset($paymentData['amount_refunded']) ? round(((float) $paymentData['amount_refunded']) / 100, 2) : null,
            'error_code' => $paymentData['error_code'] ?? null,
            'error_description' => $paymentData['error_description'] ?? null,
            'raw_payload' => json_encode($paymentData),
            'synced_at' => now(),
            'updated_at' => now(),
            'created_at' => now(),
        ];

        if ($hasMetaTable) {
            try {
                DB::connection($conn)->table('online_payment_gateway_meta')->updateOrInsert(
                    ['transaction_id' => $transactionId],
                    $record
                );
            } catch (\Throwable $e) {
                Log::warning('Unable to cache online_payment_gateway_meta', ['error' => $e->getMessage()]);
            }
        }

        return (object) $record;
    }

    protected function extractMethodDetail(array $paymentData): ?string
    {
        $method = $paymentData['method'] ?? '';
        if ($method === 'upi') {
            return $paymentData['vpa'] ?? ($paymentData['upi']['vpa'] ?? null);
        }
        if ($method === 'card' && !empty($paymentData['card'])) {
            $card = $paymentData['card'];
            $network = $card['network'] ?? '';
            $type = $card['type'] ?? '';
            $last4 = $card['last4'] ?? '';
            return trim("{$network} {$type}" . ($last4 ? " •••• {$last4}" : ''));
        }
        if ($method === 'netbanking') {
            return $paymentData['bank'] ?? null;
        }
        if ($method === 'wallet') {
            return $paymentData['wallet'] ?? null;
        }
        return null;
    }

    protected function resolveEffectiveStatus(?string $dbStatus, ?string $gatewayStatus): string
    {
        $db = strtolower((string) $dbStatus);
        $gw = strtolower((string) $gatewayStatus);

        if ($db === 'refunded' || $gw === 'refunded') {
            return 'refunded';
        }
        if ($db === 'paid' || $gw === 'captured') {
            return 'paid';
        }
        if ($gw === 'failed') {
            return 'failed';
        }
        return 'pending';
    }

    protected function resolveEffectiveMethod(?string $metaMethod, ?string $receiptPaymentBy, ?string $gatewayPaymentId = null): array
    {
        $m = strtolower(trim((string) $metaMethod));
        if ($m !== '') {
            $labels = [
                'upi' => 'UPI',
                'card' => 'Card',
                'netbanking' => 'Netbanking',
                'wallet' => 'Wallet',
                'emi' => 'EMI',
                'paylater' => 'Pay Later',
            ];
            return ['code' => $m, 'label' => $labels[$m] ?? ucfirst($m)];
        }

        if (!empty($receiptPaymentBy) && strcasecmp(trim($receiptPaymentBy), 'online') !== 0) {
            return ['code' => 'online', 'label' => ucfirst(strtolower(trim($receiptPaymentBy)))];
        }

        if (!empty($gatewayPaymentId)) {
            return ['code' => 'online', 'label' => 'Razorpay'];
        }

        return ['code' => 'online', 'label' => 'N/A'];
    }

    protected function discoverAvailableSessions(): array
    {
        $sessions = [];

        try {
            $dbs = DB::select("SHOW DATABASES LIKE '20%'");
            foreach ($dbs as $dbObj) {
                $dbName = array_values((array) $dbObj)[0];
                if (preg_match('/^\d{4}_\d{4}$/', $dbName)) {
                    $hasTable = $this->withSessionDatabase($dbName, fn($conn) => Schema::connection($conn)->hasTable('student_online_fee_payments'));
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
                        if (Schema::connection($conn)->hasTable('student_online_fee_payments')) {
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

    protected function resolveDefaultSession(array $availableSessions): string
    {
        $cookieYear = $_COOKIE['selectedYear'] ?? null;
        if ($cookieYear && isset($availableSessions[$cookieYear])) {
            return $cookieYear;
        }

        $mysqlDb = Config::get('database.connections.mysql.database');
        if ($mysqlDb && isset($availableSessions[$mysqlDb])) {
            return $mysqlDb;
        }

        return !empty($availableSessions) ? 'all' : '';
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

    protected function getFilterDropdownOptions(array $targetDatabases): array
    {
        $classes = collect();
        $sections = collect();

        foreach ($targetDatabases as $dbName) {
            $this->withSessionDatabase($dbName, function (string $conn) use (&$classes, &$sections) {
                if (Schema::connection($conn)->hasTable('class_name')) {
                    $cls = DB::connection($conn)
                        ->table('class_name')
                        ->where(function ($q) {
                            $q->whereNull('is_delete')->orWhere('is_delete', 0);
                        })
                        ->orderBy('id')
                        ->pluck('class_name');
                    $classes = $classes->concat($cls);
                }

                if (Schema::connection($conn)->hasTable('student_registration')) {
                    $regClasses = DB::connection($conn)
                        ->table('student_registration')
                        ->whereNotNull('class_name')
                        ->where('class_name', '!=', '')
                        ->distinct()
                        ->pluck('class_name');
                    $classes = $classes->concat($regClasses);

                    $secs = DB::connection($conn)
                        ->table('student_registration')
                        ->whereNotNull('section_name')
                        ->where('section_name', '!=', '')
                        ->distinct()
                        ->pluck('section_name');
                    $sections = $sections->concat($secs);
                }
            });
        }

        return [
            'classes' => $classes->filter()->unique()->values(),
            'sections' => $sections->filter()->unique()->sort()->values(),
            'paymentMethods' => [
                'upi' => 'UPI',
                'card' => 'Card',
                'netbanking' => 'Netbanking',
                'wallet' => 'Wallet',
                'online' => 'Online (General / Unsynced)',
            ],
        ];
    }

    /**
     * Automatically fetch & cache Razorpay payment method/status for visible unsynced page rows.
     */
    protected function autoEnrichPageItems(Collection $pageItems): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        if (empty($this->gatewayService->getRazorpayKeyId()) || empty($this->gatewayService->getRazorpayKeySecret())) {
            return;
        }

        $enriched = 0;
        foreach ($pageItems as $item) {
            if ($enriched >= 25) {
                break;
            }
            if (!empty($item->gateway_status) || (!empty($item->effective_method) && $item->effective_method !== 'online')) {
                continue;
            }
            if (empty($item->razorpay_payment_id) && empty($item->order_id)) {
                continue;
            }

            $meta = $this->withSessionDatabase($item->db_name, function (string $conn) use ($item) {
                return $this->getOrFetchGatewayMeta(
                    $conn,
                    $item->transaction_id,
                    $item->razorpay_payment_id,
                    $item->order_id
                );
            });

            if ($meta) {
                $enriched++;
                $item->gateway_status = $meta->gateway_status ?? $item->gateway_status;
                $item->method_detail = $meta->method_detail ?? $item->method_detail;
                $item->razorpay_payment_id = $item->razorpay_payment_id ?: ($meta->razorpay_payment_id ?? null);
                $item->effective_status = $this->resolveEffectiveStatus($item->db_status, $item->gateway_status);
                $method = $this->resolveEffectiveMethod($meta->payment_method ?? null, null, $item->razorpay_payment_id);
                $item->effective_method = strtolower($method['code']);
                $item->effective_method_label = $method['label'];
            }
        }
    }

    /**
     * Batch-load itemized fee components for all visible transactions on the current page.
     */
    protected function attachPageBreakdownItems(Collection $pageItems): void
    {
        if ($pageItems->isEmpty()) {
            return;
        }

        $byDb = $pageItems->groupBy('db_name');
        foreach ($byDb as $dbName => $items) {
            $txnIds = $items->pluck('transaction_id')->unique()->values()->all();
            if (empty($txnIds)) {
                continue;
            }

            $groupedRows = $this->withSessionDatabase((string) $dbName, function (string $conn) use ($txnIds) {
                if (!Schema::connection($conn)->hasTable('student_online_fee_payments')) {
                    return collect();
                }

                return DB::connection($conn)
                    ->table('student_online_fee_payments')
                    ->whereIn('transaction_id', $txnIds)
                    ->orderBy('id')
                    ->get(['transaction_id', 'fee_account', 'fee_term', 'fees_due', 'allocated_amount', 'late_fee', 'discount', 'lumsum'])
                    ->groupBy('transaction_id');
            });

            foreach ($items as $item) {
                $item->breakdown_items = $groupedRows->get($item->transaction_id, collect())->values();
            }
        }
    }

    protected function withSessionDatabase(string $dbName, callable $callback)
    {
        $currentDynamicDb = Config::get('database.connections.dynamic.database');
        if ($currentDynamicDb === $dbName) {
            return $callback('dynamic');
        }

        $tempConn = 'online_report_session';
        $baseConfig = Config::get('database.connections.dynamic') ?: Config::get('database.connections.mysql');
        $baseConfig['database'] = $dbName;

        Config::set("database.connections.{$tempConn}", $baseConfig);
        DB::purge($tempConn);

        try {
            return $callback($tempConn);
        } finally {
            DB::purge($tempConn);
        }
    }
}
