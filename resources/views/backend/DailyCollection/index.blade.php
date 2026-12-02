@extends('backend.layouts.main')
@section('main-container')

<style>
    .report-wrapper {
        background-color: #f8fafc;
        min-height: 100vh;
        padding-bottom: 40px;
    }
    .report-card {
        background-color: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
    }
    .summary-kpi-card {
        background-color: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 15px 17px;
        height: 100%;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .summary-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
    }
    .kpi-label {
        font-size: 0.76rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        margin-bottom: 5px;
    }
    .kpi-value {
        font-size: 1.4rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
    }
    .kpi-sub {
        font-size: 0.76rem;
        color: #64748b;
        margin-top: 4px;
    }
    .filter-label {
        font-size: 0.76rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 4px;
    }
    .preset-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
        margin-bottom: 12px;
    }
    .btn-preset {
        padding: 3px 10px;
        font-size: 0.76rem;
        font-weight: 600;
        border-radius: 6px;
        background-color: #f1f5f9;
        border: 1px solid #cbd5e1;
        color: #334155;
        cursor: pointer;
        transition: all 0.12s;
    }
    .btn-preset:hover {
        background-color: #e2e8f0;
        color: #0f172a;
    }
    .report-table-scroll {
        max-height: 66vh;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background-color: #ffffff;
    }
    .sticky-report-table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
        margin-bottom: 0 !important;
        --sticky-col-2-left: 48px;
        --sticky-col-3-left: 145px;
    }
    .sticky-report-table th,
    .sticky-report-table td {
        border-top: 0 !important;
        border-left: 0 !important;
        border-right: 1px solid #e2e8f0 !important;
        border-bottom: 1px solid #e2e8f0 !important;
        box-sizing: border-box !important;
        vertical-align: middle !important;
        font-size: 0.84rem;
    }
    .sticky-report-table thead th {
        position: sticky;
        top: 0;
        z-index: 20;
        background-color: #f1f5f9 !important;
        color: #0f172a;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        border-bottom: 2px solid #cbd5e1 !important;
        white-space: nowrap;
    }
    .sticky-col-1 {
        position: sticky;
        left: 0;
        z-index: 15 !important;
        min-width: 48px;
        background-color: #ffffff !important;
    }
    .sticky-col-2 {
        position: sticky;
        left: var(--sticky-col-2-left, 48px);
        z-index: 15 !important;
        min-width: 96px;
        white-space: nowrap;
        background-color: #ffffff !important;
    }
    .sticky-col-3 {
        position: sticky;
        left: var(--sticky-col-3-left, 145px);
        z-index: 15 !important;
        min-width: 195px;
        white-space: nowrap;
        background-color: #ffffff !important;
        box-shadow: 4px 0 8px -3px rgba(15, 23, 42, 0.14);
        border-right: 2px solid #cbd5e1 !important;
    }
    .sticky-report-table thead th.sticky-col-1,
    .sticky-report-table thead th.sticky-col-2,
    .sticky-report-table thead th.sticky-col-3 {
        z-index: 40 !important;
        background-color: #f1f5f9 !important;
    }
    .sticky-report-table tbody tr:hover td.sticky-col-1,
    .sticky-report-table tbody tr:hover td.sticky-col-2,
    .sticky-report-table tbody tr:hover td.sticky-col-3 {
        background-color: #f8fafc !important;
    }
    .mode-pill {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.73rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .mode-cash { background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .mode-online { background-color: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
    .mode-other { background-color: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
    .head-pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 5px;
        font-size: 0.72rem;
        font-weight: 600;
        background-color: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
        margin: 1px 2px 1px 0;
    }
    .mono-id {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.74rem;
        color: #475569;
    }
    .num-col {
        text-align: right !important;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    /* Executive Voucher Detail Modal */
    .voucher-modal-content {
        background-color: #ffffff;
        border: 1px solid #cbd5e1;
        border-top: 4px solid #0f172a;
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
    }
    .voucher-modal-header {
        background-color: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        padding: 14px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .voucher-modal-title {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: #0f172a;
    }
    .voucher-modal-body {
        background-color: #ffffff;
        padding: 18px 20px;
        color: #1e293b;
    }
    .voucher-info-card {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 12px 14px;
        height: 100%;
    }
    .voucher-info-heading {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        padding-bottom: 6px;
        margin-bottom: 8px;
        border-bottom: 1px solid #cbd5e1;
    }
    .voucher-kv-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 10px;
        font-size: 0.81rem;
        padding: 3px 0;
        border-bottom: 1px dashed #e2e8f0;
    }
    .voucher-kv-row:last-child {
        border-bottom: none;
    }
    .voucher-kv-key {
        color: #64748b;
        font-weight: 500;
        flex-shrink: 0;
    }
    .voucher-kv-val {
        color: #0f172a;
        font-weight: 600;
        text-align: right;
        word-break: break-word;
    }
    .voucher-breakdown-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: hidden;
    }
    .voucher-breakdown-table thead th {
        background-color: #f1f5f9;
        color: #0f172a;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 8px 11px;
        border-bottom: 1px solid #cbd5e1;
    }
    .voucher-breakdown-table tbody td {
        padding: 8px 11px;
        font-size: 0.82rem;
        color: #1e293b;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .voucher-breakdown-table tfoot th,
    .voucher-breakdown-table tfoot td {
        background-color: #f8fafc;
        color: #0f172a;
        font-size: 0.84rem;
        font-weight: 700;
        padding: 9px 11px;
        border-top: 1px solid #cbd5e1;
    }
    .voucher-term-chip {
        display: inline-block;
        background-color: #f1f5f9;
        border: 1px solid #cbd5e1;
        color: #334155;
        padding: 1px 7px;
        border-radius: 4px;
        font-size: 0.72rem;
        font-weight: 600;
    }
    .voucher-words-bar {
        background-color: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-radius: 7px;
        padding: 9px 13px;
        font-size: 0.8rem;
        color: #065f46;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .voucher-modal-footer {
        background-color: #ffffff;
        border-top: 1px solid #e2e8f0;
        padding: 12px 20px;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
    }
    .btn-modal-print {
        background-color: #0f172a;
        color: #ffffff !important;
        border: 1px solid #0f172a;
        padding: 6px 14px;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
    }
    .btn-modal-print:hover {
        background-color: #1e293b;
    }
    .btn-modal-close {
        background-color: #ffffff;
        color: #334155;
        border: 1px solid #cbd5e1;
        padding: 6px 14px;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-modal-close:hover {
        background-color: #f8fafc;
        color: #0f172a;
    }
</style>

<div class="main-content pt-3 report-wrapper">
    <div class="container-fluid">
        <!-- Header Bar -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div>
                <h3 class="mb-0 font-weight-bold" style="color: #0f172a;">
                    <i class="fa fa-wallet text-primary mr-2"></i>Daily Collection Report
                </h3>
                <small class="text-muted">
                    Comprehensive register across Cash, Bank, and Online receipts with Roman class display &amp; instant receipt printing.
                </small>
            </div>
            <div class="mt-2 mt-md-0 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-dark btn-sm font-weight-bold mr-2 mb-1" onclick="printSummaryReport()">
                    <i class="fa fa-print mr-1"></i> Print Register
                </button>
                <a href="{{ route('backend.dailycollection.export', request()->query()) }}" class="btn btn-success btn-sm font-weight-bold mb-1">
                    <i class="fa fa-file-csv mr-1"></i> Export CSV
                </a>
            </div>
        </div>

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                {{ session('error') }}
                <button type="button" class="close" data-dismiss="alert">&times;</button>
            </div>
        @endif

        <!-- KPI Summary Cards -->
        <div class="row mb-3">
            <div class="col-xl-3 col-md-6 mb-2">
                <div class="summary-kpi-card" style="border-left: 4px solid #1e40af;">
                    <div class="kpi-label">Total Collection</div>
                    <div class="kpi-value text-primary">&#8377;{{ number_format($summary['total_collected'], 2) }}</div>
                    <div class="kpi-sub">{{ number_format($summary['total_vouchers']) }} total vouchers</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-2">
                <div class="summary-kpi-card" style="border-left: 4px solid #059669;">
                    <div class="kpi-label">Cash &amp; Cash-in-Bank</div>
                    <div class="kpi-value text-success">&#8377;{{ number_format($summary['cash_total'], 2) }}</div>
                    <div class="kpi-sub">{{ number_format($summary['cash_count']) }} cash vouchers</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-2">
                <div class="summary-kpi-card" style="border-left: 4px solid #0284c7;">
                    <div class="kpi-label">Online / Gateway</div>
                    <div class="kpi-value" style="color: #0369a1;">&#8377;{{ number_format($summary['online_total'], 2) }}</div>
                    <div class="kpi-sub">{{ number_format($summary['online_count']) }} online / UPI / card receipts</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-2">
                <div class="summary-kpi-card" style="border-left: 4px solid #d97706;">
                    <div class="kpi-label">Cheque / NEFT / Other</div>
                    <div class="kpi-value" style="color: #b45309;">&#8377;{{ number_format($summary['other_total'], 2) }}</div>
                    <div class="kpi-sub">{{ number_format($summary['other_count']) }} other instrument receipts</div>
                </div>
            </div>
        </div>

        <!-- Advanced Filters -->
        <div class="report-card p-3 mb-3">
            <div class="preset-bar">
                <span class="small font-weight-bold text-muted mr-1"><i class="fa fa-bolt mr-1"></i>Quick Range:</span>
                <button type="button" class="btn-preset" onclick="applyDatePreset('today')">Today</button>
                <button type="button" class="btn-preset" onclick="applyDatePreset('yesterday')">Yesterday</button>
                <button type="button" class="btn-preset" onclick="applyDatePreset('month')">This Month</button>
                <button type="button" class="btn-preset" onclick="applyDatePreset('fy_2025')">FY 2025-26</button>
                <button type="button" class="btn-preset" onclick="applyDatePreset('fy_2026')">FY 2026-27</button>
                <button type="button" class="btn-preset" onclick="applyDatePreset('all')">All Dates</button>
            </div>

            <form method="GET" action="{{ route('backend.dailycollection.index') }}" id="filterForm">
                <div class="row">
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Session</div>
                        <select name="session" id="session" class="form-control form-control-sm">
                            <option value="all" {{ $selectedSession === 'all' ? 'selected' : '' }}>All Sessions</option>
                            @foreach($availableSessions as $dbKey => $label)
                                <option value="{{ $dbKey }}" {{ $selectedSession === $dbKey ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">From Date</div>
                        <input type="date" name="from_date" id="from_date" class="form-control form-control-sm" value="{{ $filters['from_date'] }}">
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">To Date</div>
                        <input type="date" name="to_date" id="to_date" class="form-control form-control-sm" value="{{ $filters['to_date'] }}">
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Class (Roman)</div>
                        <select name="class_name" class="form-control form-control-sm">
                            <option value="">All Classes</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls }}" {{ strcasecmp($filters['class_name'], $cls) === 0 ? 'selected' : '' }}>{{ $cls }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Section</div>
                        <select name="section_name" class="form-control form-control-sm">
                            <option value="">All Sections</option>
                            @foreach($sections as $sec)
                                <option value="{{ $sec }}" {{ strcasecmp($filters['section_name'], $sec) === 0 ? 'selected' : '' }}>{{ $sec }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Payment Mode</div>
                        <select name="payment_mode" class="form-control form-control-sm">
                            <option value="">All Modes</option>
                            @foreach($paymentModes as $pm)
                                <option value="{{ $pm }}" {{ strcasecmp($filters['payment_mode'], $pm) === 0 ? 'selected' : '' }}>{{ $pm }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Fee Head</div>
                        <select name="fee_head" class="form-control form-control-sm">
                            <option value="">All Fee Heads</option>
                            @foreach($feeHeads as $fh)
                                <option value="{{ $fh }}" {{ strcasecmp($filters['fee_head'], $fh) === 0 ? 'selected' : '' }}>{{ $fh }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Sort By</div>
                        <select name="sort_by" class="form-control form-control-sm">
                            <option value="payment_date" {{ $filters['sort_by'] === 'payment_date' ? 'selected' : '' }}>Payment Date</option>
                            <option value="id" {{ $filters['sort_by'] === 'id' ? 'selected' : '' }}>Voucher No.</option>
                            <option value="amount" {{ $filters['sort_by'] === 'amount' ? 'selected' : '' }}>Amount Received</option>
                        </select>
                    </div>
                    <div class="col-lg-1 col-md-4 col-sm-6 mb-2">
                        <div class="filter-label">Rows</div>
                        <select name="per_page" class="form-control form-control-sm">
                            @foreach([25, 50, 100] as $pp)
                                <option value="{{ $pp }}" {{ (int)$filters['per_page'] === $pp ? 'selected' : '' }}>{{ $pp }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4 col-md-8 mb-2">
                        <div class="filter-label">Search (Voucher #, Scholar #, Student, Txn/Pay ID)</div>
                        <input type="text" name="search" class="form-control form-control-sm"
                               placeholder="e.g. 4719, 7883, Jeevisha, pay_..."
                               value="{{ $filters['search'] }}">
                    </div>
                    <div class="col-lg-3 col-md-4 mb-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-sm font-weight-bold mr-2">
                            <i class="fa fa-filter mr-1"></i> Apply Filters
                        </button>
                        <a href="{{ route('backend.dailycollection.index') }}" class="btn btn-outline-secondary btn-sm">
                            <i class="fa fa-undo mr-1"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Collection Table -->
        <div class="report-card p-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                <div class="small text-muted">
                    Showing <strong>{{ $collections->firstItem() ?? 0 }}</strong> - <strong>{{ $collections->lastItem() ?? 0 }}</strong> of
                    <strong>{{ number_format($collections->total()) }}</strong> vouchers
                </div>
                <div class="small font-weight-bold text-success">
                    Filtered Total: &#8377;{{ number_format($summary['total_collected'], 2) }}
                </div>
            </div>

            @if($collections->count() > 0)
                <div class="report-table-scroll">
                    <table class="table table-sm table-hover sticky-report-table" id="dailyCollectionTable">
                        <thead>
                            <tr>
                                <th class="sticky-col-1 text-center">#</th>
                                <th class="sticky-col-2">Voucher No.</th>
                                <th class="sticky-col-3">Student &amp; Scholar No.</th>
                                <th>Class &amp; Section</th>
                                <th>Payment Mode &amp; Ref</th>
                                <th>Payment Date</th>
                                <th class="num-col">Amount</th>
                                <th class="text-center" style="min-width: 145px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($collections as $item)
                            <tr>
                                <td class="sticky-col-1 text-center text-muted font-weight-bold">
                                    {{ ($collections->currentPage() - 1) * $collections->perPage() + $loop->iteration }}
                                </td>
                                <td class="sticky-col-2 font-weight-bold">
                                    #{{ $item->id }}
                                    <div class="small text-muted">{{ $item->session_label }}</div>
                                </td>
                                <td class="sticky-col-3">
                                    <div class="font-weight-bold text-dark">{{ $item->student_name }}</div>
                                    <div class="small text-muted">Scholar No.: <strong>{{ $item->scholar_no }}</strong></div>
                                </td>
                                <td>
                                    <div class="font-weight-bold text-dark">{{ $item->roman_class }}</div>
                                    @if($item->section_name && $item->section_name !== '-')
                                        <div class="small text-muted">{{ $item->section_name }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="mode-pill mode-{{ $item->mode_category }}">
                                        {{ $item->payment_mode_display }}
                                    </span>
                                    @if(!empty($item->gateway_payment_id))
                                        <div class="mono-id mt-1">{{ $item->gateway_payment_id }}</div>
                                    @elseif(!empty($item->transaction_id))
                                        <div class="mono-id mt-1">{{ $item->transaction_id }}</div>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    {{ $item->payment_date_display }}
                                </td>
                                <td class="num-col font-weight-bold text-success">
                                    &#8377;{{ number_format((float) $item->amount_received, 2) }}
                                    @if($item->late_fee_received > 0)
                                        <div class="small text-danger font-weight-normal">+&#8377;{{ number_format($item->late_fee_received, 2) }} late</div>
                                    @endif
                                </td>
                                <td class="text-center" style="white-space: nowrap;">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-xs btn-sm btn-view-receipt"
                                            data-id="{{ $item->id }}"
                                            data-session="{{ $item->session_db }}"
                                            title="View Details">
                                        <i class="fa fa-eye"></i> View
                                    </button>
                                    <a href="{{ route('backend.dailycollection.printReceipt', ['id' => $item->id, 'session' => $item->session_db]) }}"
                                       target="_blank"
                                       class="btn btn-outline-dark btn-xs btn-sm"
                                       title="Print Receipt">
                                        <i class="fa fa-print"></i> Print
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-3 d-flex justify-content-center">
                    {{ $collections->appends(request()->except('page'))->links('pagination::bootstrap-4') }}
                </div>
            @else
                <div class="text-center py-5 text-muted">
                    <i class="fa fa-folder-open fa-2x mb-2"></i>
                    <p class="mb-0">No collection vouchers found matching the selected filters.</p>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- View Receipt Details Modal -->
<div class="modal fade" id="receiptDetailModal" tabindex="-1" role="dialog" aria-labelledby="receiptDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content voucher-modal-content">
            <div class="modal-header voucher-modal-header">
                <h5 class="modal-title voucher-modal-title" id="receiptDetailModalLabel">
                    <i class="fa fa-receipt text-primary mr-2"></i>Fee Receipt Voucher Details
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: #475569; opacity: 1;">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body voucher-modal-body" id="receiptDetailBody">
                <div class="text-center py-4 text-muted">Loading...</div>
            </div>
            <div class="modal-footer voucher-modal-footer">
                <a href="#" id="modalPrintReceiptBtn" target="_blank" class="btn-modal-print">
                    <i class="fa fa-print mr-1"></i> Print Official Receipt
                </a>
                <button type="button" class="btn-modal-close" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Clean Summary Register Print Template (off-screen HTML template read by iframe printer) -->
<div id="summaryPrintTemplate" class="d-none">
    <div style="text-align: center; margin-bottom: 10px;">
        <img src="{{ asset('assets/backend/images/LVN-logo.png') }}" alt="LVN Logo" style="max-height: 60px; width: auto;" />
        <div style="font-size: 15px; font-weight: 700; margin-top: 6px;">Daily Collection Summary Register</div>
        <div style="font-size: 11px; color: #475569; margin-top: 2px;">
            Session: <strong>{{ $selectedSession === 'all' ? 'All Sessions' : str_replace('_', '-', $selectedSession) }}</strong> |
            Date Range: <strong>{{ $filters['from_date'] ?: 'Start' }}</strong> to <strong>{{ $filters['to_date'] ?: 'Latest' }}</strong> |
            Printed: {{ now()->format('d M Y, h:i A') }}
        </div>
    </div>

    <div style="display: flex; gap: 10px; margin-bottom: 12px; font-size: 11px;">
        <div style="flex:1; border:1px solid #cbd5e1; padding:6px 10px; border-radius:4px;">
            <strong>Total Collection:</strong> &#8377;{{ number_format($summary['total_collected'], 2) }} ({{ $summary['total_vouchers'] }})
        </div>
        <div style="flex:1; border:1px solid #cbd5e1; padding:6px 10px; border-radius:4px;">
            <strong>Cash / Counter:</strong> &#8377;{{ number_format($summary['cash_total'], 2) }} ({{ $summary['cash_count'] }})
        </div>
        <div style="flex:1; border:1px solid #cbd5e1; padding:6px 10px; border-radius:4px;">
            <strong>Online / Gateway:</strong> &#8377;{{ number_format($summary['online_total'], 2) }} ({{ $summary['online_count'] }})
        </div>
        <div style="flex:1; border:1px solid #cbd5e1; padding:6px 10px; border-radius:4px;">
            <strong>Cheque / NEFT / Other:</strong> &#8377;{{ number_format($summary['other_total'], 2) }} ({{ $summary['other_count'] }})
        </div>
    </div>

    @if(!empty($summary['mode_breakdown']))
    <div style="margin-bottom: 10px; font-size: 11px;">
        <strong>Mode Summary:</strong>
        @foreach($summary['mode_breakdown'] as $mb)
            <span style="display:inline-block; margin-right:10px;">{{ $mb['label'] }}: &#8377;{{ number_format($mb['total'], 2) }} ({{ $mb['count'] }})</span>
        @endforeach
    </div>
    @endif

    @if($totalPrintableTruncated)
    <div style="font-size: 10.5px; color: #b91c1c; margin-bottom: 6px;">
        * Showing first 500 vouchers in printed register. Use CSV Export for full dump.
    </div>
    @endif

    <table style="width:100%; border-collapse:collapse; font-size:11px;">
        <thead>
            <tr style="background:#f1f5f9;">
                <th style="border:1px solid #cbd5e1; padding:5px;">#</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Voucher</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Scholar</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Student Name</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Class &amp; Sec</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Mode</th>
                <th style="border:1px solid #cbd5e1; padding:5px;">Date</th>
                <th style="border:1px solid #cbd5e1; padding:5px; text-align:right;">Amount (&#8377;)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($printableCollections as $idx => $pRow)
            <tr>
                <td style="border:1px solid #cbd5e1; padding:4px 5px; text-align:center;">{{ $idx + 1 }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">#{{ $pRow->id }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">{{ $pRow->scholar_no }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">{{ $pRow->student_name }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">{{ $pRow->class_section_display }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">{{ $pRow->payment_mode_display }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px;">{{ $pRow->payment_date_display }}</td>
                <td style="border:1px solid #cbd5e1; padding:4px 5px; text-align:right;">{{ number_format((float)$pRow->amount_received, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="background:#f8fafc; font-weight:700;">
                <td colspan="7" style="border:1px solid #cbd5e1; padding:6px; text-align:right;">Grand Total ({{ $summary['total_vouchers'] }} Vouchers):</td>
                <td style="border:1px solid #cbd5e1; padding:6px; text-align:right;">&#8377;{{ number_format($summary['total_collected'], 2) }}</td>
            </tr>
        </tfoot>
    </table>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Sync sticky left column offsets dynamically
    function syncStickyColumnOffsets() {
        var table = document.getElementById('dailyCollectionTable');
        if (!table) return;
        var col1 = table.querySelector('thead th.sticky-col-1');
        var col2 = table.querySelector('thead th.sticky-col-2');
        if (!col1 || !col2) return;
        var w1 = Math.ceil(col1.getBoundingClientRect().width);
        var w2 = Math.ceil(col2.getBoundingClientRect().width);
        table.style.setProperty('--sticky-col-2-left', w1 + 'px');
        table.style.setProperty('--sticky-col-3-left', (w1 + w2) + 'px');
    }

    syncStickyColumnOffsets();
    window.addEventListener('resize', syncStickyColumnOffsets);

    function showModal() {
        var el = document.getElementById('receiptDetailModal');
        if (!el) return;
        if (window.jQuery && typeof jQuery(el).modal === 'function') {
            jQuery(el).modal('show');
        } else {
            el.style.display = 'block';
            el.classList.add('show');
        }
    }

    function hideModal() {
        var el = document.getElementById('receiptDetailModal');
        if (!el) return;
        if (window.jQuery && typeof jQuery(el).modal === 'function') {
            jQuery(el).modal('hide');
        } else {
            el.style.display = 'none';
            el.classList.remove('show');
        }
    }

    document.querySelectorAll('#receiptDetailModal [data-dismiss="modal"]').forEach(function (btn) {
        btn.addEventListener('click', hideModal);
    });

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    document.querySelectorAll('.btn-view-receipt').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var voucherId = btn.getAttribute('data-id');
            var sessionDb = btn.getAttribute('data-session');
            var modalBody = document.getElementById('receiptDetailBody');
            var printBtn = document.getElementById('modalPrintReceiptBtn');

            modalBody.innerHTML = '<div class="text-center py-5">' +
                '<i class="fa fa-spinner fa-spin fa-2x text-primary"></i>' +
                '<p class="mt-2 text-muted">Loading receipt details...</p></div>';
            if (printBtn) {
                printBtn.href = "{{ url('daily-collection/print-receipt') }}/" + encodeURIComponent(voucherId) + "?session=" + encodeURIComponent(sessionDb);
            }

            showModal();

            var url = "{{ url('daily-collection/receipt-details') }}/" + encodeURIComponent(voucherId) + "?session=" + encodeURIComponent(sessionDb);
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success || !res.data) {
                        modalBody.innerHTML = '<div class="alert alert-danger">Could not load receipt details.</div>';
                        return;
                    }
                    var d = res.data;
                    var s = d.student;
                    var r = d.receipt;
                    var t = d.totals;

                    if (printBtn && d.print_url) {
                        printBtn.href = d.print_url;
                    }

                    function formatInr(val) {
                        return Number(val || 0).toLocaleString('en-IN', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    }

                    var itemsRows = '';
                    (d.items || []).forEach(function (item, idx) {
                        itemsRows += '<tr>' +
                            '<td class="text-center text-muted">' + (idx + 1) + '</td>' +
                            '<td><strong>' + escapeHtml(item.head_name) + '</strong></td>' +
                            '<td class="text-center"><span class="voucher-term-chip">' + escapeHtml(item.term) + '</span></td>' +
                            '<td class="num-col">&#8377;' + formatInr(item.due_amount) + '</td>' +
                            '<td class="num-col font-weight-bold" style="color:#047857;">&#8377;' + formatInr(item.paid_amount) + '</td>' +
                            '</tr>';
                    });

                    modalBody.innerHTML =
                        '<div class="row mb-3">' +
                            '<div class="col-md-6 mb-2">' +
                                '<div class="voucher-info-card">' +
                                    '<div class="voucher-info-heading">Student Information</div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Student Name</span><span class="voucher-kv-val">' + escapeHtml(s.name) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Scholar No.</span><span class="voucher-kv-val">' + escapeHtml(s.scholar_no) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Class &amp; Section</span><span class="voucher-kv-val">' + escapeHtml(s.class_section) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Father\'s Name</span><span class="voucher-kv-val">' + escapeHtml(s.father_name) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Session</span><span class="voucher-kv-val">' + escapeHtml(d.session_label) + '</span></div>' +
                                '</div>' +
                            '</div>' +
                            '<div class="col-md-6 mb-2">' +
                                '<div class="voucher-info-card">' +
                                    '<div class="voucher-info-heading">Voucher &amp; Payment Summary</div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Voucher No.</span><span class="voucher-kv-val">#' + escapeHtml(r.voucher_no) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Payment Date</span><span class="voucher-kv-val">' + escapeHtml(r.payment_date) + '</span></div>' +
                                    '<div class="voucher-kv-row"><span class="voucher-kv-key">Payment Mode</span><span class="voucher-kv-val">' + escapeHtml(r.payment_mode) + '</span></div>' +
                                    (r.transaction_id ? '<div class="voucher-kv-row"><span class="voucher-kv-key">Transaction ID</span><span class="voucher-kv-val mono-id">' + escapeHtml(r.transaction_id) + '</span></div>' : '') +
                                    (r.gateway_payment_id ? '<div class="voucher-kv-row"><span class="voucher-kv-key">Razorpay Pay ID</span><span class="voucher-kv-val mono-id">' + escapeHtml(r.gateway_payment_id) + '</span></div>' : '') +
                                    (r.remarks ? '<div class="voucher-kv-row"><span class="voucher-kv-key">Remarks</span><span class="voucher-kv-val">' + escapeHtml(r.remarks) + '</span></div>' : '') +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="font-weight-bold mb-2" style="font-size:0.85rem; color:#0f172a;">Fee Heads Breakdown</div>' +
                        '<div class="table-responsive">' +
                            '<table class="voucher-breakdown-table">' +
                                '<thead><tr>' +
                                    '<th class="text-center" style="width:42px;">#</th><th>Fee Head</th><th class="text-center">Term</th><th class="num-col">Due</th><th class="num-col">Received</th>' +
                                '</tr></thead>' +
                                '<tbody>' + itemsRows + '</tbody>' +
                                '<tfoot><tr>' +
                                    '<th colspan="3" class="text-right">Total Received</th>' +
                                    '<th class="num-col">&#8377;' + formatInr(t.due_total) + '</th>' +
                                    '<th class="num-col" style="color:#047857;">&#8377;' + formatInr(t.amount_received) + '</th>' +
                                '</tr></tfoot>' +
                            '</table>' +
                        '</div>' +
                        '<div class="voucher-words-bar">' +
                            '<span><strong>Amount in Words:</strong> ' + escapeHtml(t.amount_in_words) + '</span>' +
                            '<strong style="font-size:0.9rem; color:#047857;">&#8377;' + formatInr(t.amount_received) + '</strong>' +
                        '</div>';
                })
                .catch(function () {
                    modalBody.innerHTML = '<div class="alert alert-danger">Error loading receipt details.</div>';
                });
        });
    });
});

function formatYmd(d) {
    var m = ('0' + (d.getMonth() + 1)).slice(-2);
    var day = ('0' + d.getDate()).slice(-2);
    return d.getFullYear() + '-' + m + '-' + day;
}

function applyDatePreset(preset) {
    var fromEl = document.getElementById('from_date');
    var toEl = document.getElementById('to_date');
    var formEl = document.getElementById('filterForm');
    if (!fromEl || !toEl || !formEl) return;

    var now = new Date();
    if (preset === 'today') {
        var today = formatYmd(now);
        fromEl.value = today;
        toEl.value = today;
    } else if (preset === 'yesterday') {
        var y = new Date(now);
        y.setDate(y.getDate() - 1);
        var ys = formatYmd(y);
        fromEl.value = ys;
        toEl.value = ys;
    } else if (preset === 'month') {
        var first = new Date(now.getFullYear(), now.getMonth(), 1);
        fromEl.value = formatYmd(first);
        toEl.value = formatYmd(now);
    } else if (preset === 'fy_2025') {
        fromEl.value = '2025-04-01';
        toEl.value = '2026-03-31';
    } else if (preset === 'fy_2026') {
        fromEl.value = '2026-04-01';
        toEl.value = '2027-03-31';
    } else if (preset === 'all') {
        fromEl.value = '';
        toEl.value = '';
    }
    formEl.submit();
}

function printSummaryReport() {
    var tpl = document.getElementById('summaryPrintTemplate');
    if (!tpl) return;

    var oldFrame = document.getElementById('dailyCollectionPrintFrame');
    if (oldFrame) oldFrame.remove();

    var frame = document.createElement('iframe');
    frame.id = 'dailyCollectionPrintFrame';
    frame.style.position = 'fixed';
    frame.style.width = '0';
    frame.style.height = '0';
    frame.style.border = '0';
    document.body.appendChild(frame);

    var doc = frame.contentWindow.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Daily Collection Register</title>' +
        '<style>@page{size:A4 landscape;margin:10mm;}body{font-family:Arial,sans-serif;color:#0f172a;margin:0;}*{ -webkit-print-color-adjust:exact; print-color-adjust:exact; }</style>' +
        '</head><body>' + tpl.innerHTML + '</body></html>');
    doc.close();

    setTimeout(function () {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    }, 350);
}
</script>

@endsection
