<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Maintenanceheadmaster;
use App\Models\Maintenancegroupmaster;
use App\Models\CommanModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

class MaintenanceController extends Controller
{
    protected $db_name;

    public function __construct(Request $request)
    {
        $requestedDb = null;
        if (!empty($request->session) && is_string($request->session)) {
            $requestedDb = trim($request->session);
        } elseif (!empty($request->session_name) && is_string($request->session_name)) {
            $requestedDb = trim($request->session_name);
        } elseif (isset($_COOKIE['selectedYear']) && is_string($_COOKIE['selectedYear']) && preg_match('/^\d{4}_\d{4}$/', trim($_COOKIE['selectedYear']))) {
            $requestedDb = trim($_COOKIE['selectedYear']);
        }

        if ($requestedDb !== null && preg_match('/^[a-zA-Z0-9_]+$/', $requestedDb)) {
            $this->db_name = $requestedDb;
            $dynamicConfig = Config::get("database.connections.dynamic");
            $dynamicConfig['database'] = $this->db_name;
            Config::set('database.connections.dynamic', $dynamicConfig);
            DB::reconnect('dynamic');
        } else {
            $this->db_name = Config::get('database.connections.dynamic.database')
                ?: Config::get('database.connections.mysql.database')
                ?: '2023_2024';
        }
    }

    public function index()
    {
        $maintenances = Maintenanceheadmaster::where('is_delete', 0)->get();
        $maintenancegs = Maintenancegroupmaster::where('is_delete', 0)->get();
        $select_main = Maintenancegroupmaster::where('is_delete', 0)->get();
        return view('backend.Transport.maintenance-head-master', compact('select_main', 'maintenancegs', 'maintenances'));
    }

    public function view($id)
    {
        $maintenance_s = Maintenanceheadmaster::where('is_delete', 0)->whereId($id)->get();
        $maintenances = Maintenanceheadmaster::where('is_delete', 0)->orderBy('id', 'desc')->get();
        $maintenancegs = Maintenancegroupmaster::where('is_delete', 0)->orderBy('id', 'desc')->get();
        $select_main = Maintenancegroupmaster::where('is_delete', 0)->get();
        return view('backend.Transport.maintenance-head-master', compact('select_main', 'maintenancegs', 'maintenance_s', 'maintenances'));
    }

    public function editg($id)
    {
        $maintenance_groups = Maintenancegroupmaster::where('is_delete', 0)->whereId($id)->get();
        $maintenancegs = Maintenancegroupmaster::where('is_delete', 0)->orderBy('id', 'desc')->get();
        $maintenances = Maintenanceheadmaster::where('is_delete', 0)->orderBy('id', 'desc')->get();
        $select_main = Maintenancegroupmaster::where('is_delete', 0)->get();
        return view('backend.Transport.maintenance-head-master', compact('select_main', 'maintenance_groups', 'maintenancegs', 'maintenances'));
    }

    public function store(Request $request)
    {
        if (!empty($request->id)) {
            Maintenanceheadmaster::updateOrCreate(
                ['id' => $request->id],
                [
                    'maintenance_group_name' => $request->maintenance_group_name,
                    'maintenance_head_name' => $request->maintenance_head_name
                ]
            );
        } else {
            Maintenanceheadmaster::create($request->post());
        }
        return redirect()->action([MaintenanceController::class, 'index'])->with('success', 'Maintenance Master has been saved successfully.');
    }

    public function storeg(Request $request)
    {
        if (!empty($request->id)) {
            Maintenancegroupmaster::updateOrCreate(
                ['id' => $request->id],
                [
                    'maintenance_group_name' => $request->maintenance_group_name
                ]
            );
        } else {
            Maintenancegroupmaster::create($request->post());
        }
        return redirect()->action([MaintenanceController::class, 'index'])->with('success', 'Maintenance Master has been saved successfully.');
    }

    public function maintenancegroupmaster_delete($id)
    {
        $parts = explode('-', (string) $id);
        $recordId = count($parts) > 1 ? $parts[1] : $parts[0];
        $table = count($parts) > 1 ? $parts[0] : 'maintenancegroupmaster';

        if (!in_array($table, ['maintenancegroupmaster', 'maintenanceheadmaster'], true)) {
            return redirect()->back()->with('error', 'Record not removed');
        }

        $delete_resp = CommanModel::soft_delete($table, ['id' => $recordId]);
        if ($delete_resp == 'TRUE') {
            return redirect()->back()->with('success', 'Record successfully removed');
        }

        return redirect()->back()->with('error', 'Record not removed');
    }

    public function maintenanceheadpmaster_delete($id)
    {
        $parts = explode('-', (string) $id);
        $recordId = count($parts) > 1 ? $parts[1] : $parts[0];
        $table = count($parts) > 1 ? $parts[0] : 'maintenanceheadmaster';

        if (!in_array($table, ['maintenanceheadmaster', 'maintenancegroupmaster'], true)) {
            return redirect()->back()->with('error', 'Record not removed');
        }

        $delete_resp = CommanModel::soft_delete($table, ['id' => $recordId]);
        if ($delete_resp == 'TRUE') {
            return redirect()->back()->with('success', 'Record successfully removed');
        }

        return redirect()->back()->with('error', 'Record not removed');
    }

    public function delete($id)
    {
        $rtopapers = Maintenanceheadmaster::findOrFail($id);
        $rtopapers->delete();
        return redirect()->route('maintenance-head-master')->with('success', 'Bus Stop has been Deleted successfully.');
    }

    public function busMaintenanceForm(Request $request)
    {
        $editingEntry = null;
        if ($request->filled('edit')) {
            $connection = session()->get('db') ?: 'dynamic';
            $editingEntry = DB::connection($connection)->table('bus_maintenance')
                ->where('id', (int) $request->input('edit'))
                ->first();
        }

        return view('backend.Transport.bus_maintenance_entry', $this->buildBusMaintenanceViewData($request, $editingEntry));
    }

    public function editBusMaintenance(Request $request, $id)
    {
        $connection = session()->get('db') ?: 'dynamic';
        $editingEntry = DB::connection($connection)->table('bus_maintenance as bm')
            ->leftJoin('maintenancegroupmaster as gm', 'bm.maintenance_group_id', '=', 'gm.id')
            ->leftJoin('maintenanceheadmaster as hm', 'bm.maintenance_head_id', '=', 'hm.id')
            ->select('bm.*', 'gm.maintenance_group_name as group_name', 'hm.maintenance_head_name as head_name')
            ->where('bm.id', (int) $id)
            ->first();

        if (! $editingEntry) {
            return redirect()->route('transport.bus.maintenance.form')->with('error', 'Maintenance entry not found.');
        }

        return view('backend.Transport.bus_maintenance_entry', $this->buildBusMaintenanceViewData($request, $editingEntry));
    }

    public function printBusMaintenance(Request $request)
    {
        $connection = session()->get('db') ?: 'dynamic';
        $printMode = $request->input('print_mode') === 'group_wise' ? 'group_wise' : 'date_wise';

        [$query, $filters, $effectiveDateExpr] = $this->applyBusMaintenanceHistoryFilters($request, $connection);

        if ($printMode === 'group_wise') {
            $query->orderBy('gm.maintenance_group_name', 'asc')
                ->orderByRaw("{$effectiveDateExpr} ASC")
                ->orderBy('bm.id', 'asc');
        } else {
            $query->orderByRaw("{$effectiveDateExpr} ASC")
                ->orderBy('bm.id', 'asc');
        }

        $records = $query->get()->map(function ($row) {
            $rawDate = (!empty($row->invoice_date) && $row->invoice_date !== '0000-00-00')
                ? $row->invoice_date
                : ((!empty($row->maintenance_date) && $row->maintenance_date !== '0000-00-00')
                    ? $row->maintenance_date
                    : $row->created_at);
            $row->effective_date = $rawDate ? \Carbon\Carbon::parse($rawDate)->format('Y-m-d') : null;
            $row->effective_date_formatted = $rawDate ? \Carbon\Carbon::parse($rawDate)->format('d-m-Y') : 'N/A';
            $row->group_label = $row->group_name ?: 'Uncategorized';
            return $row;
        });

        $selectedGroupName = null;
        if (!empty($filters['group_id'])) {
            $selectedGroupName = DB::connection($connection)
                ->table('maintenancegroupmaster')
                ->where('id', (int) $filters['group_id'])
                ->value('maintenance_group_name');
        }

        $groupedRecords = $printMode === 'group_wise'
            ? $records->groupBy('group_label')
            : $records->groupBy(fn ($item) => $item->effective_date_formatted);

        $grandTotal = $records->sum(fn ($r) => (float) $r->amount);

        return view('backend.Transport.bus_maintenance_print', [
            'printMode' => $printMode,
            'records' => $records,
            'groupedRecords' => $groupedRecords,
            'grandTotal' => $grandTotal,
            'filters' => $filters,
            'selectedGroupName' => $selectedGroupName,
        ]);
    }

    /**
     * Apply search, date range, and group filters to bus_maintenance query.
     *
     * @return array{0:\Illuminate\Database\Query\Builder, 1:array<string,mixed>, 2:string}
     */
    private function applyBusMaintenanceHistoryFilters(Request $request, string $connection): array
    {
        $search = trim((string) $request->input('search', ''));
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $groupId = $request->filled('group_id') ? (int) $request->input('group_id') : null;
        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $effectiveDateExpr = "COALESCE(CASE WHEN CAST(bm.invoice_date AS CHAR) <> '0000-00-00' THEN bm.invoice_date END, CASE WHEN CAST(bm.maintenance_date AS CHAR) <> '0000-00-00' THEN bm.maintenance_date END, DATE(bm.created_at))";

        $query = DB::connection($connection)->table('bus_maintenance as bm')
            ->leftJoin('maintenancegroupmaster as gm', 'bm.maintenance_group_id', '=', 'gm.id')
            ->leftJoin('maintenanceheadmaster as hm', 'bm.maintenance_head_id', '=', 'hm.id')
            ->select('bm.*', 'gm.maintenance_group_name as group_name', 'hm.maintenance_head_name as head_name');

        if ($groupId) {
            $query->where('bm.maintenance_group_id', $groupId);
        }

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereRaw("{$effectiveDateExpr} >= ?", [$dateFrom]);
        } else {
            $dateFrom = '';
        }

        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereRaw("{$effectiveDateExpr} <= ?", [$dateTo]);
        } else {
            $dateTo = '';
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like, $effectiveDateExpr) {
                $q->where('bm.vehicle_no', 'like', $like)
                    ->orWhere('gm.maintenance_group_name', 'like', $like)
                    ->orWhere('hm.maintenance_head_name', 'like', $like)
                    ->orWhere('bm.amount', 'like', $like)
                    ->orWhere('bm.remarks', 'like', $like)
                    ->orWhere('bm.invoice_date', 'like', $like)
                    ->orWhereRaw("DATE_FORMAT({$effectiveDateExpr}, '%d-%m-%Y') LIKE ?", [$like]);
            });
        }

        return [
            $query,
            [
                'search' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'group_id' => $groupId,
                'per_page' => $perPage,
            ],
            $effectiveDateExpr,
        ];
    }

    /**
     * Build view payload (dropdowns, paginated history, resolved invoice links, and optional editing entry).
     */
    private function buildBusMaintenanceViewData(Request $request, ?object $editingEntry = null): array
    {
        $connection = session()->get('db') ?: 'dynamic';
        $vehicles = DB::connection($connection)->table('vehicel')->select('vehicelno')->get();
        $groups = DB::connection($connection)->table('maintenancegroupmaster')->where('is_delete', 0)->select('id', 'maintenance_group_name')->get();
        $heads = DB::connection($connection)->table('maintenanceheadmaster')->where('is_delete', 0)->select('id', 'maintenance_head_name')->get();

        [$query, $filters, $effectiveDateExpr] = $this->applyBusMaintenanceHistoryFilters($request, $connection);

        $history = $query
            ->orderByRaw("{$effectiveDateExpr} DESC")
            ->orderBy('bm.id', 'desc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $uploadDir = public_path('uploads/invoices');
        $diskFiles = is_dir($uploadDir)
            ? array_values(array_filter(scandir($uploadDir) ?: [], fn ($f) => $f !== '.' && $f !== '..'))
            : [];

        foreach ($history as $item) {
            $item->invoice_file_resolved = $this->resolveBusMaintenanceInvoiceFile($item->invoice_file ?? null, $diskFiles);
        }

        if ($editingEntry !== null) {
            $editingEntry->invoice_file_resolved = $this->resolveBusMaintenanceInvoiceFile($editingEntry->invoice_file ?? null, $diskFiles);
        }

        return [
            'vehicles' => $vehicles,
            'maintenance_groups' => $groups,
            'maintenance_heads' => $heads,
            'maintenances' => $history,
            'search' => $filters['search'],
            'dateFrom' => $filters['date_from'],
            'dateTo' => $filters['date_to'],
            'groupId' => $filters['group_id'],
            'perPage' => $filters['per_page'],
            'editingEntry' => $editingEntry,
        ];
    }

    private function resolveBusMaintenanceInvoiceFile(?string $storedFile, array $diskFiles): ?string
    {
        if (empty($storedFile)) {
            return null;
        }
        $storedName = basename((string) $storedFile);
        if (in_array($storedName, $diskFiles, true)) {
            return $storedName;
        }
        foreach ($diskFiles as $diskFile) {
            if (str_starts_with($diskFile, $storedName)) {
                return $diskFile;
            }
        }

        return $storedName;
    }

    /**
     * Extract normalized bus maintenance fields and persist optional uploaded invoice.
     */
    private function extractBusMaintenancePayload(Request $request): array
    {
        $data = $request->only([
            'vehicle_no',
            'maintenance_group_id',
            'maintenance_head_id',
            'invoice_date',
            'maintenance_date',
            'amount',
            'remarks',
        ]);

        $selectedDate = $request->input('invoice_date') ?: $request->input('maintenance_date');
        if (!empty($selectedDate)) {
            $formattedDate = \Carbon\Carbon::parse($selectedDate)->toDateString();
            $data['invoice_date'] = $formattedDate;
            $data['maintenance_date'] = $formattedDate;
        } else {
            $today = now()->toDateString();
            $data['invoice_date'] = $today;
            $data['maintenance_date'] = $today;
        }

        if ($request->hasFile('invoice_file')) {
            $file = $request->file('invoice_file');
            $uploadDir = public_path('uploads/invoices');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $ext = preg_replace('/[^a-z0-9]/', '', strtolower((string) $file->getClientOriginalExtension()));
            $rawBase = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
            $safeBase = Str::slug($rawBase) ?: 'invoice';
            $prefix = time() . '_' . Str::lower(Str::random(4)) . '_';
            $suffix = $ext !== '' ? '.' . $ext : '';
            // Keep stored filename <= 48 chars so VARCHAR(50) never truncates the extension
            $maxBaseLen = max(4, 48 - strlen($prefix) - strlen($suffix));
            $filename = substr($prefix . substr($safeBase, 0, $maxBaseLen) . $suffix, 0, 50);
            $file->move($uploadDir, $filename);
            $data['invoice_file'] = $filename;
        }

        return $data;
    }

    public function storeBusMaintenance(Request $request)
    {
        if ($request->filled('id')) {
            return $this->updateBusMaintenance($request, $request->input('id'));
        }

        $connection = session()->get('db') ?: 'dynamic';
        $data = $this->extractBusMaintenancePayload($request);
        $data['created_at'] = now();

        DB::connection($connection)->table('bus_maintenance')->insert($data);

        return redirect()->back()->with('success', 'Maintenance entry saved.');
    }

    public function updateBusMaintenance(Request $request, $id)
    {
        $connection = session()->get('db') ?: 'dynamic';
        $existing = DB::connection($connection)->table('bus_maintenance')->where('id', (int) $id)->first();
        if (! $existing) {
            return redirect()->route('transport.bus.maintenance.form')->with('error', 'Maintenance entry not found.');
        }

        $data = $this->extractBusMaintenancePayload($request);

        DB::connection($connection)->table('bus_maintenance')->where('id', (int) $id)->update($data);

        $redirectParams = array_filter($request->only(['search', 'per_page', 'page']), fn ($v) => $v !== null && $v !== '');

        return redirect()->route('transport.bus.maintenance.form', $redirectParams)
            ->with('success', 'Maintenance entry updated.');
    }

    public function deleteBusMaintenance($id)
    {
        $connection = session()->get('db') ?: 'dynamic';
        DB::connection($connection)->table('bus_maintenance')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Maintenance entry deleted.');
    }
}

