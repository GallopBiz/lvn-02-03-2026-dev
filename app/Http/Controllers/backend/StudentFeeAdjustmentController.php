<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use App\Services\Fees\StudentFeeAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class StudentFeeAdjustmentController extends Controller
{
    public function __construct(
        Request $request,
        private readonly StudentFeeAdjustmentService $adjustmentService
    ) {
        if (!empty($request->session)) {
            $dbName = $request->session;
        } elseif (!empty($request->session_name)) {
            $dbName = $request->session_name;
        } elseif (isset($_COOKIE['selectedYear'])) {
            $dbName = $_COOKIE['selectedYear'];
        } elseif (session()->has('db_names')) {
            $dbName = session('db_names');
        } else {
            $dbName = env('DB_DATABASE', '2025_2026');
        }

        $dynamicConfig = Config::get('database.connections.dynamic');
        if (is_array($dynamicConfig) && ($dynamicConfig['driver'] ?? '') !== 'sqlite') {
            $dynamicConfig['database'] = $dbName;
            Config::set('database.connections.dynamic', $dynamicConfig);
            DB::purge('dynamic');
            DB::reconnect('dynamic');
        }
    }

    public function summary(int $studentId): JsonResponse
    {
        try {
            $summary = $this->adjustmentService->getStudentAdjustmentSummary($studentId, null, 'dynamic');
            if (!$summary['student']) {
                return response()->json(['success' => false, 'message' => 'Student not found.'], 404);
            }

            return response()->json([
                'success' => true,
                'summary' => $summary,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function previewProration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'base_amount' => 'required|numeric|min:0',
            'facility_start_date' => 'nullable|date',
            'facility_end_date' => 'nullable|date',
            'target_session' => 'nullable|string|max:32',
            'session_name' => 'nullable|string|max:32',
            'total_units' => 'nullable|numeric|min:1|max:366',
            'billable_units' => 'nullable|numeric|min:0|max:366',
        ]);

        $preview = $this->adjustmentService->calculateProratedPeriod(
            (float) $validated['base_amount'],
            $validated['facility_start_date'] ?? null,
            $validated['facility_end_date'] ?? null,
            $validated['target_session'] ?? ($validated['session_name'] ?? null),
            isset($validated['total_units']) ? (float) $validated['total_units'] : 12.0,
            isset($validated['billable_units']) ? (float) $validated['billable_units'] : null,
            'dynamic'
        );

        return response()->json([
            'success' => true,
            'preview' => $preview,
        ]);
    }

    public function store(Request $request, int $studentId): JsonResponse
    {
        $validated = $request->validate([
            'head_name' => 'required|string|max:100',
            'term_str' => 'nullable|string|max:20',
            'adjustment_category' => 'required|string|max:40',
            'calculation_mode' => 'required|string|max:30',
            'input_value' => 'nullable|numeric|min:0',
            'base_amount' => 'nullable|numeric|min:0',
            'facility_start_date' => 'nullable|date',
            'facility_end_date' => 'nullable|date',
            'total_units' => 'nullable|numeric|min:1|max:366',
            'billable_units' => 'nullable|numeric|min:0|max:366',
            'target_session' => 'nullable|string|max:32',
            'session_name' => 'nullable|string|max:32',
            'reference_code' => 'nullable|string|max:100',
            'reason' => 'required|string|min:3|max:500',
        ]);

        if (!empty($validated['target_session']) && empty($validated['session_name'])) {
            $validated['session_name'] = $validated['target_session'];
        }

        $user = Auth::user();
        $adminId = $user ? (int) $user->id : null;
        $adminName = $user ? trim((string) ($user->name ?? $user->username ?? 'Admin')) : 'Admin';

        try {
            $result = $this->adjustmentService->createAdjustment(
                $studentId,
                $validated,
                $adminId,
                $adminName,
                'dynamic'
            );

            return response()->json([
                'success' => true,
                'message' => 'Fee adjustment saved and applied consistently across Fees Master, Challan, Online Portal, and Ledger.',
                'adjustment' => $result['adjustment'],
                'summary' => $result['summary'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $user = Auth::user();
        $adminId = $user ? (int) $user->id : null;
        $adminName = $user ? trim((string) ($user->name ?? $user->username ?? 'Admin')) : 'Admin';

        try {
            $revoked = $this->adjustmentService->revokeAdjustment(
                $id,
                (string) ($validated['reason'] ?? 'Revoked by administrator'),
                $adminId,
                $adminName,
                'dynamic'
            );

            $summary = $this->adjustmentService->getStudentAdjustmentSummary(
                (int) $revoked->student_id,
                $revoked->session_name ?? null,
                'dynamic'
            );

            $message = !empty($revoked->partial_paid_lock)
                ? "Discount removed for remaining unpaid terms. Paid installment(s) ({$revoked->locked_labels}) remained locked so past records stay unchanged."
                : 'Fee adjustment revoked cleanly.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'adjustment' => $revoked,
                'summary' => $summary,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function syncMasters(Request $request, int $studentId): JsonResponse
    {
        $validated = $request->validate([
            'discount_master_ids' => 'nullable|array',
            'discount_master_ids.*' => 'integer|min:1',
        ]);

        $user = Auth::user();
        $adminId = $user ? (int) $user->id : null;
        $adminName = $user ? trim((string) ($user->name ?? $user->username ?? 'Admin')) : 'Admin';

        try {
            $result = $this->adjustmentService->syncMasterDiscountsForStudent(
                $studentId,
                $validated['discount_master_ids'] ?? [],
                $adminId,
                $adminName,
                'dynamic'
            );

            return response()->json([
                'success' => true,
                'message' => 'Configured discounts updated successfully.',
                'applied' => $result['applied'],
                'revoked' => $result['revoked'],
                'warnings' => $result['warnings'],
                'summary' => $result['summary'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
