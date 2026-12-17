<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use App\Services\Fees\StudentFeeAdjustmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class FeeDiscountMasterController extends Controller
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

    public function index(Request $request)
    {
        $this->adjustmentService->ensureTablesExist('dynamic');

        $masters = $this->adjustmentService->listDiscountMasters('dynamic', false);
        $feeHeads = $this->adjustmentService->getAvailableFeeHeads('dynamic');
        $editing = null;
        if ($request->filled('edit_id')) {
            $editing = $masters->firstWhere('id', (int) $request->input('edit_id'));
        }

        $builtInDiscounts = [
            ['name' => 'Lumpsum Fees Deposit', 'component' => 'TUITION FEES', 'value' => '10%', 'source' => 'Predefined System Option (lum)'],
            ['name' => 'Siblings', 'component' => 'TUITION FEES', 'value' => '10%', 'source' => 'Predefined System Option (sibling)'],
            ['name' => 'Staff Ward', 'component' => 'TUITION FEES', 'value' => '50%', 'source' => 'Predefined System Option (staff)'],
            ['name' => 'LVNM / LSSM', 'component' => 'TUITION FEES', 'value' => '10%', 'source' => 'Predefined System Option (lssm)'],
            ['name' => 'RTE Admission Exemption', 'component' => 'ADMISSION / FULL', 'value' => '100% (RTE)', 'source' => 'Statutory Admission Type'],
        ];

        return view('backend.Fees-module.discount_exemption_master', compact(
            'masters',
            'feeHeads',
            'editing',
            'builtInDiscounts'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:150',
            'code' => 'nullable|string|max:80',
            'head_name' => 'nullable|string|max:500',
            'head_names' => 'nullable|array',
            'head_names.*' => 'string|max:100',
            'term_str' => 'required|string|max:20',
            'adjustment_category' => 'required|string|max:40',
            'calculation_mode' => 'required|in:percentage,fixed',
            'discount_value' => 'required|numeric|gt:0',
            'description' => 'nullable|string|max:500',
            'display_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        if (empty($validated['head_names']) && empty($validated['head_name'])) {
            return redirect()->back()->withInput()->with('error', 'Please select at least one Fee Component.');
        }

        $user = Auth::user();
        $adminId = $user ? (int) $user->id : null;
        $adminName = $user ? trim((string) ($user->name ?? $user->username ?? 'Admin')) : 'Admin';

        try {
            $this->adjustmentService->saveDiscountMaster($validated, $adminId, $adminName, null, 'dynamic');

            return redirect()
                ->route('discount-exemption-master')
                ->with('success', 'Discount / Exemption rule created. It is now automatically available in Student Fees Master.');
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, int $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:150',
            'code' => 'nullable|string|max:80',
            'head_name' => 'nullable|string|max:500',
            'head_names' => 'nullable|array',
            'head_names.*' => 'string|max:100',
            'term_str' => 'required|string|max:20',
            'adjustment_category' => 'required|string|max:40',
            'calculation_mode' => 'required|in:percentage,fixed',
            'discount_value' => 'required|numeric|gt:0',
            'description' => 'nullable|string|max:500',
            'display_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        if (empty($validated['head_names']) && empty($validated['head_name'])) {
            return redirect()->back()->withInput()->with('error', 'Please select at least one Fee Component.');
        }

        $validated['is_active'] = $request->has('is_active') ? (bool) $request->input('is_active') : false;

        $user = Auth::user();
        $adminId = $user ? (int) $user->id : null;
        $adminName = $user ? trim((string) ($user->name ?? $user->username ?? 'Admin')) : 'Admin';

        try {
            $this->adjustmentService->saveDiscountMaster($validated, $adminId, $adminName, $id, 'dynamic');

            return redirect()
                ->route('discount-exemption-master')
                ->with('success', 'Discount / Exemption rule updated successfully.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $updated = $this->adjustmentService->toggleDiscountMasterStatus($id, 'dynamic');
            $label = $updated->is_active ? 'activated' : 'deactivated';

            return redirect()
                ->route('discount-exemption-master')
                ->with('success', "Discount / Exemption '{$updated->name}' {$label}.");
        } catch (\Throwable $e) {
            return redirect()->route('discount-exemption-master')->with('error', $e->getMessage());
        }
    }
}
