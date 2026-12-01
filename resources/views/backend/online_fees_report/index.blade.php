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
        padding: 16px 18px;
        height: 100%;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .summary-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
    }
    .kpi-label {
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        margin-bottom: 6px;
    }
    .kpi-value {
        font-size: 1.45rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
    }
    .kpi-sub {
        font-size: 0.78rem;
        color: #64748b;
        margin-top: 4px;
    }
    .filter-label {
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 4px;
    }
    .report-table thead th {
        background-color: #f1f5f9;
        color: #0f172a;
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        border-bottom: 2px solid #cbd5e1;
        white-space: nowrap;
        vertical-align: middle;
    }
    .report-table-scroll {
        max-height: 68vh;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        background-color: #ffffff;
    }
    .sticky-report-table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
        margin-bottom: 0 !important;
        --sticky-col-2-left: 52px;
        --sticky-col-3-left: 245px;
    }
    .sticky-report-table th,
    .sticky-report-table td {
        border-top: 0 !important;
        border-left: 0 !important;
        border-right: 1px solid #e2e8f0 !important;
        border-bottom: 1px solid #e2e8f0 !important;
        box-sizing: border-box !important;
    }
    .sticky-report-table thead th {
        position: sticky;
        top: 0;
        z-index: 20;
        background-color: #f1f5f9 !important;
        border-bottom: 2px solid #cbd5e1 !important;
    }
    .sticky-col-1 {
        position: sticky;
        left: 0;
        z-index: 15 !important;
        min-width: 52px;
        background-color: #ffffff !important;
    }
    .sticky-col-2 {
        position: sticky;
        left: var(--sticky-col-2-left, 52px);
        z-index: 15 !important;
        min-width: 185px;
        white-space: nowrap;
        background-color: #ffffff !important;
    }
    .sticky-col-3 {
        position: sticky;
        left: var(--sticky-col-3-left, 245px);
        z-index: 15 !important;
        min-width: 220px;
        white-space: nowrap;
        background-color: #ffffff !important;
        box-shadow: 4px 0 8px -3px rgba(15, 23, 42, 0.16);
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
    .report-table tbody td {
        font-size: 0.85rem;
        color: #1e293b;
        vertical-align: middle;
        border-color: #e2e8f0;
    }
    .status-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        text-transform: uppercase;
    }
    .status-paid { background-color: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-pending { background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .status-failed { background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .status-refunded { background-color: #ede9fe; color: #5b21b6; border: 1px solid #c4b5fd; }
    .method-pill {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 600;
        background-color: #f1f5f9;
        color: #334155;
        border: 1px solid #cbd5e1;
    }
    .item-count-badge, .section-pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 6px;
        font-size: 0.72rem;
        font-weight: 700;
        background-color: #e2e8f0;
        color: #0f172a !important;
        border: 1px solid #cbd5e1;
    }
    .lumsum-pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 6px;
        font-size: 0.7rem;
        font-weight: 700;
        background-color: #dbeafe;
        color: #1e40af !important;
        border: 1px solid #93c5fd;
    }
    .btn-toggle-breakdown {
        cursor: pointer;
        background-color: #f1f5f9;
        color: #1e293b !important;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        padding: 2px 8px;
        font-size: 0.72rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .btn-toggle-breakdown:hover,
    .btn-toggle-breakdown.expanded {
        background-color: #e0f2fe;
        color: #0369a1 !important;
        border-color: #7dd3fc;
    }
    .breakdown-row > td {
        background-color: #f8fafc !important;
        padding: 12px 18px !important;
    }
    .count-pill-success {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 700;
        background-color: #dcfce7;
        color: #166534 !important;
        border: 1px solid #86efac;
    }
    .count-pill-warning {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 700;
        background-color: #fef3c7;
        color: #92400e !important;
        border: 1px solid #fcd34d;
    }
    .count-pill-danger {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 700;
        background-color: #fee2e2;
        color: #991b1b !important;
        border: 1px solid #fca5a5;
    }
    .mono-id {
        font-family: SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.76rem;
        color: #334155;
    }
    .nav-tabs .nav-link {
        color: #475569;
        font-weight: 600;
        border-radius: 8px 8px 0 0;
    }
    .nav-tabs .nav-link.active {
        color: #1d4ed8;
        background-color: #ffffff;
        border-color: #e2e8f0 #e2e8f0 #ffffff;
    }
    .sort-link {
        color: #0f172a;
        text-decoration: none;
    }
    .sort-link:hover {
        color: #2563eb;
        text-decoration: underline;
    }
    @media print {
        .no-print, .main-header, .side-content-wrap, .app-footer, .breadcrumb ul {
            display: none !important;
        }
        .main-content-wrap {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        .report-wrapper {
            background-color: #ffffff !important;
        }
        .report-card, .summary-kpi-card {
            box-shadow: none !important;
            border: 1px solid #cbd5e1 !important;
        }
        .tab-pane {
            display: block !important;
            opacity: 1 !important;
        }
        .report-table-scroll {
            max-height: none !important;
            overflow: visible !important;
        }
        .sticky-report-table th,
        .sticky-report-table td,
        .sticky-col-1,
        .sticky-col-2,
        .sticky-col-3 {
            position: static !important;
            box-shadow: none !important;
        }
        body {
            font-size: 11px !important;
        }
    }
</style>

@php
    $buildSortUrl = function (string $column) use ($sortBy, $sortDir) {
        $nextDir = ($sortBy === $column && $sortDir === 'desc') ? 'asc' : 'desc';
        return route('online-fees-report', array_merge(request()->query(), [
            'sort_by' => $column,
            'sort_dir' => $nextDir,
        ]));
    };
@endphp

<div class="main-content report-wrapper pt-3">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 px-1">
        <div>
            <h2 class="mb-1 font-weight-bold" style="color: #0f172a;">
                <i class="fa fa-chart-line text-primary mr-2"></i> Online Fees Collection Report
            </h2>
            <p class="mb-0 small" style="color: #475569;">
                Comprehensive audit of Razorpay fee transactions, receipts, payment methods, and date/month summaries across sessions.
            </p>
        </div>
        <div class="mt-3 mt-md-0 d-flex flex-wrap gap-2 no-print">
            <button type="button" id="btnSyncGateway" class="btn btn-outline-primary btn-sm font-weight-bold mr-2 mb-1">
                <i class="fa fa-sync-alt mr-1"></i> Sync Razorpay Method &amp; Status
            </button>
            <a href="{{ route('online-fees-report.export', request()->query()) }}" class="btn btn-success btn-sm font-weight-bold mr-2 mb-1">
                <i class="fa fa-file-excel mr-1"></i> Export Excel / CSV
            </a>
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm font-weight-bold mb-1">
                <i class="fa fa-print mr-1"></i> Print Report
            </button>
        </div>
    </div>

    <div id="syncAlertContainer" class="no-print"></div>

    <!-- Summary Dashboard Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #10b981;">
                <div class="kpi-label">Total Online Collection</div>
                <div class="kpi-value" style="color: #065f46;">&#8377;{{ number_format($summary['total_collection'], 2) }}</div>
                <div class="kpi-sub">Verified paid receipts</div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #059669;">
                <div class="kpi-label">Successful Payments</div>
                <div class="kpi-value" style="color: #047857;">{{ number_format($summary['successful_count']) }}</div>
                <div class="kpi-sub">&#8377;{{ number_format($summary['successful_amount'], 2) }}</div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #f59e0b;">
                <div class="kpi-label">Pending Payments</div>
                <div class="kpi-value" style="color: #b45309;">{{ number_format($summary['pending_count']) }}</div>
                <div class="kpi-sub">&#8377;{{ number_format($summary['pending_amount'], 2) }} due</div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #ef4444;">
                <div class="kpi-label">Failed Payments</div>
                <div class="kpi-value" style="color: #b91c1c;">{{ number_format($summary['failed_count']) }}</div>
                <div class="kpi-sub">&#8377;{{ number_format($summary['failed_amount'], 2) }}</div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #8b5cf6;">
                <div class="kpi-label">Refunded Amount</div>
                <div class="kpi-value" style="color: #6d28d9;">&#8377;{{ number_format($summary['refunded_amount'], 2) }}</div>
                <div class="kpi-sub">{{ number_format($summary['refunded_count']) }} transaction(s)</div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="summary-kpi-card" style="border-left: 4px solid #2563eb;">
                <div class="kpi-label">Total Transactions</div>
                <div class="kpi-value" style="color: #1d4ed8;">{{ number_format($summary['total_transactions']) }}</div>
                <div class="kpi-sub">Unique checkout txns</div>
            </div>
        </div>
    </div>

    <!-- Advanced Multi-Filter Card -->
    <div class="report-card p-3 p-md-4 mb-4 no-print">
        <form id="onlineFeesFilterForm" method="GET" action="{{ route('online-fees-report') }}">
            <input type="hidden" name="view_tab" id="viewTabInput" value="{{ $activeTab }}">
            <div class="row">
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="from_date">From Date</label>
                    <input type="date" class="form-control form-control-sm" id="from_date" name="from_date" value="{{ request('from_date') }}">
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="to_date">To Date</label>
                    <input type="date" class="form-control form-control-sm" id="to_date" name="to_date" value="{{ request('to_date') }}">
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="session">Academic Session</label>
                    <select class="form-control form-control-sm" id="session" name="session">
                        <option value="all" {{ $selectedSession === 'all' ? 'selected' : '' }}>All Sessions</option>
                        @foreach($availableSessions as $dbKey => $label)
                            <option value="{{ $dbKey }}" {{ $selectedSession === $dbKey ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="class_name">Class</label>
                    <select class="form-control form-control-sm" id="class_name" name="class_name">
                        <option value="all">All Classes</option>
                        @foreach($classes as $cls)
                            <option value="{{ $cls }}" {{ request('class_name') === $cls ? 'selected' : '' }}>{{ $cls }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="section_name">Section</label>
                    <select class="form-control form-control-sm" id="section_name" name="section_name">
                        <option value="all">All Sections</option>
                        @foreach($sections as $sec)
                            <option value="{{ $sec }}" {{ request('section_name') === $sec ? 'selected' : '' }}>{{ $sec }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="status">Payment Status</label>
                    <select class="form-control form-control-sm" id="status" name="status">
                        <option value="all" {{ request('status', 'all') === 'all' ? 'selected' : '' }}>All Statuses</option>
                        <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>Paid / Successful</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Failed</option>
                        <option value="refunded" {{ request('status') === 'refunded' ? 'selected' : '' }}>Refunded</option>
                    </select>
                </div>

                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="student_name">Student Name</label>
                    <input type="text" class="form-control form-control-sm" id="student_name" name="student_name" value="{{ request('student_name') }}" placeholder="Search student name...">
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="admission_no">Scholar No.</label>
                    <input type="text" class="form-control form-control-sm" id="admission_no" name="admission_no" value="{{ request('admission_no') }}" placeholder="e.g. 8133">
                </div>
                <div class="col-lg-2 col-md-4 col-sm-6 form-group mb-3">
                    <label class="filter-label" for="payment_method">Payment Method</label>
                    <select class="form-control form-control-sm" id="payment_method" name="payment_method">
                        <option value="all">All Methods</option>
                        @foreach($paymentMethods as $code => $label)
                            <option value="{{ $code }}" {{ request('payment_method') === $code ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6 form-group mb-3">
                    <label class="filter-label" for="search_txn">Transaction / Razorpay / Order / Receipt ID</label>
                    <input type="text" class="form-control form-control-sm" id="search_txn" name="search_txn" value="{{ request('search_txn') }}" placeholder="txn_..., pay_..., order_..., RCP-...">
                </div>
                <div class="col-lg-3 col-md-6 form-group mb-3">
                    <label class="filter-label">Sort &amp; Page Size</label>
                    <div class="d-flex">
                        <select class="form-control form-control-sm mr-1" name="sort_by">
                            <option value="payment_date" {{ $sortBy === 'payment_date' ? 'selected' : '' }}>Sort: Date</option>
                            <option value="amount" {{ $sortBy === 'amount' ? 'selected' : '' }}>Sort: Amount</option>
                            <option value="student_name" {{ $sortBy === 'student_name' ? 'selected' : '' }}>Sort: Student</option>
                        </select>
                        <select class="form-control form-control-sm mr-1" name="sort_dir" style="max-width: 90px;">
                            <option value="desc" {{ $sortDir === 'desc' ? 'selected' : '' }}>Desc</option>
                            <option value="asc" {{ $sortDir === 'asc' ? 'selected' : '' }}>Asc</option>
                        </select>
                        <select class="form-control form-control-sm" name="per_page" style="max-width: 78px;">
                            @foreach([15, 25, 50, 100] as $size)
                                <option value="{{ $size }}" {{ $perPage === $size ? 'selected' : '' }}>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center pt-2 border-top" style="border-color: #f1f5f9 !important;">
                <div class="small" style="color: #64748b;">
                    Showing <strong>{{ $transactions->firstItem() ?? 0 }}</strong> to <strong>{{ $transactions->lastItem() ?? 0 }}</strong> of <strong>{{ $transactions->total() }}</strong> unique online transaction(s).
                </div>
                <div>
                    <a href="{{ route('online-fees-report') }}" class="btn btn-outline-secondary btn-sm mr-2">
                        <i class="fa fa-eraser mr-1"></i> Clear Filters
                    </a>
                    <button type="submit" class="btn btn-primary btn-sm font-weight-bold px-4">
                        <i class="fa fa-filter mr-1"></i> Apply Filters
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Report View Tabs -->
    <ul class="nav nav-tabs mb-0 px-1 no-print" id="reportTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link {{ $activeTab === 'transactions' ? 'active' : '' }}" data-tab-target="#tab-transactions" data-tab-value="transactions" data-toggle="tab" data-bs-toggle="tab" href="#tab-transactions" role="tab">
                <i class="fa fa-list-alt mr-1"></i> Transactions Ledger ({{ $summary['total_transactions'] }})
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link {{ $activeTab === 'date_wise' ? 'active' : '' }}" data-tab-target="#tab-date-wise" data-tab-value="date_wise" data-toggle="tab" data-bs-toggle="tab" href="#tab-date-wise" role="tab">
                <i class="fa fa-calendar-day mr-1"></i> Date-wise Collection ({{ $dateWiseSummary->count() }})
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link {{ $activeTab === 'month_wise' ? 'active' : '' }}" data-tab-target="#tab-month-wise" data-tab-value="month_wise" data-toggle="tab" data-bs-toggle="tab" href="#tab-month-wise" role="tab">
                <i class="fa fa-calendar-alt mr-1"></i> Month-wise Collection ({{ $monthWiseSummary->count() }})
            </a>
        </li>
    </ul>

    <div class="tab-content report-card p-3" style="border-top-left-radius: 0;">
        <!-- TAB 1: TRANSACTIONS LEDGER -->
        <div class="tab-pane fade {{ $activeTab === 'transactions' ? 'show active' : '' }}" id="tab-transactions" role="tabpanel">
            <div class="report-table-scroll mb-3">
                <table class="table table-hover report-table sticky-report-table">
                    <thead>
                        <tr>
                            <th class="sticky-col-1">#</th>
                            <th class="sticky-col-2">
                                <a href="{{ $buildSortUrl('payment_date') }}" class="sort-link">
                                    Payment Date &amp; Time
                                    @if($sortBy === 'payment_date')
                                        <i class="fa fa-sort-{{ $sortDir === 'asc' ? 'up' : 'down' }} ml-1"></i>
                                    @endif
                                </a>
                            </th>
                            <th class="sticky-col-3">Student &amp; Scholar No.</th>
                            <th>Class / Section</th>
                            <th>Session</th>
                            <th>Fee Summary</th>
                            <th class="text-right">Total Fee</th>
                            <th class="text-right">
                                <a href="{{ $buildSortUrl('amount') }}" class="sort-link">
                                    Amount Paid
                                    @if($sortBy === 'amount')
                                        <i class="fa fa-sort-{{ $sortDir === 'asc' ? 'up' : 'down' }} ml-1"></i>
                                    @endif
                                </a>
                            </th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Payment &amp; Transaction IDs</th>
                            <th>Receipt No.</th>
                            <th class="text-center no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $idx => $txn)
                            <tr>
                                <td class="sticky-col-1">{{ $transactions->firstItem() + $idx }}</td>
                                <td class="sticky-col-2" style="white-space: nowrap;">
                                    @if($txn->effective_datetime)
                                        <div class="font-weight-bold">{{ \Carbon\Carbon::parse($txn->effective_datetime)->format('d M Y') }}</div>
                                        <div class="small" style="color: #64748b;">{{ \Carbon\Carbon::parse($txn->effective_datetime)->format('h:i A') }}</div>
                                    @else
                                        <span class="text-muted">N/A</span>
                                    @endif
                                </td>
                                <td class="sticky-col-3">
                                    <div class="font-weight-bold" style="color: #0f172a;">{{ $txn->student_name }}</div>
                                    <div class="small" style="color: #475569;">Scholar No.: <strong>{{ $txn->admission_no ?: 'N/A' }}</strong></div>
                                </td>
                                <td style="white-space: nowrap;">
                                    <div class="font-weight-bold" style="color: #0f172a;">{{ $txn->class_name ?: 'N/A' }}</div>
                                    @if($txn->section_name)
                                        <div class="small" style="color: #475569;">{{ $txn->section_name }}</div>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">{{ $txn->session_label }}</td>
                                <td style="min-width: 220px; max-width: 280px;">
                                    <div class="font-weight-bold" style="color: #0f172a;" title="{{ $txn->fee_description }}">
                                        {{ \Illuminate\Support\Str::limit($txn->fee_heads_summary, 42) }}
                                    </div>
                                    <div class="mt-1 d-flex flex-wrap align-items-center" style="gap: 4px;">
                                        @if(!empty($txn->is_lumsum))
                                            <span class="lumsum-pill">Lump-Sum</span>
                                        @endif
                                        <button type="button"
                                                class="btn-toggle-breakdown no-print"
                                                data-target="#breakdown-{{ $idx }}"
                                                title="Expand individual fee components">
                                            <i class="fa fa-plus-circle"></i>
                                            <span>{{ $txn->item_count }} item{{ $txn->item_count > 1 ? 's' : '' }}</span>
                                        </button>
                                    </div>
                                </td>
                                <td class="text-right font-weight-bold" style="white-space: nowrap;">&#8377;{{ number_format($txn->total_fee_amount, 2) }}</td>
                                <td class="text-right font-weight-bold" style="white-space: nowrap; color: {{ $txn->effective_status === 'paid' ? '#065f46' : '#475569' }};">
                                    @if($txn->effective_status === 'paid')
                                        &#8377;{{ number_format($txn->amount_paid, 2) }}
                                    @elseif($txn->effective_status === 'refunded')
                                        <span style="color: #6d28d9;">&#8377;{{ number_format($txn->refunded_amount, 2) }}</span>
                                    @else
                                        &#8377;0.00
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    <span class="method-pill">{{ $txn->effective_method_label }}</span>
                                    @if($txn->method_detail)
                                        <div class="small mt-1" style="color: #64748b;">{{ $txn->method_detail }}</div>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    <span class="status-badge status-{{ $txn->effective_status }}">
                                        {{ strtoupper($txn->effective_status) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="mono-id" style="white-space: nowrap;"><strong>Pay:</strong> {{ $txn->razorpay_payment_id ?: 'N/A' }}</div>
                                    <div class="mono-id" style="white-space: nowrap;"><strong>Txn:</strong> {{ $txn->transaction_id }}</div>
                                </td>
                                <td style="white-space: nowrap;">
                                    @if($txn->receipt_number)
                                        <span class="badge" style="background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;">{{ $txn->receipt_number }}</span>
                                    @else
                                        <span class="small" style="color: #94a3b8;">&mdash;</span>
                                    @endif
                                </td>
                                <td class="text-center no-print">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm btn-view-details"
                                            data-transaction="{{ $txn->transaction_id }}"
                                            data-session="{{ $txn->db_name }}">
                                        <i class="fa fa-eye"></i> View
                                    </button>
                                </td>
                            </tr>
                            @if(!empty($txn->breakdown_items) && $txn->breakdown_items->count() > 0)
                                <tr class="breakdown-row d-none no-print" id="breakdown-{{ $idx }}">
                                    <td colspan="13">
                                        <div class="p-3 rounded border bg-white shadow-sm">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <strong class="small" style="color: #0f172a;">
                                                    <i class="fa fa-layer-group text-primary mr-1"></i>
                                                    Fee Components Breakdown &mdash; {{ $txn->student_name }}
                                                    <span class="mono-id ml-1">({{ $txn->transaction_id }})</span>
                                                </strong>
                                                @if(!empty($txn->is_lumsum))
                                                    <span class="lumsum-pill">Lump-Sum Payment Applied</span>
                                                @endif
                                            </div>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered mb-0" style="font-size: 0.8rem;">
                                                    <thead style="background-color: #f1f5f9;">
                                                        <tr>
                                                            <th style="width: 45px;">#</th>
                                                            <th>Fee Head</th>
                                                            <th>Term</th>
                                                            <th class="text-right">Fees Due</th>
                                                            <th class="text-right">Late Fee</th>
                                                            <th class="text-right">Discount</th>
                                                            <th class="text-right">Allocated / Paid</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($txn->breakdown_items as $bIdx => $bItem)
                                                            <tr>
                                                                <td>{{ $bIdx + 1 }}</td>
                                                                <td class="font-weight-bold">{{ $bItem->fee_account }}</td>
                                                                <td>{{ $bItem->fee_term }}</td>
                                                                <td class="text-right">&#8377;{{ number_format((float) $bItem->fees_due, 2) }}</td>
                                                                <td class="text-right">&#8377;{{ number_format((float) $bItem->late_fee, 2) }}</td>
                                                                <td class="text-right">{{ (int) $bItem->discount }}%</td>
                                                                <td class="text-right font-weight-bold" style="color: #065f46;">&#8377;{{ number_format((float) $bItem->allocated_amount, 2) }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                    <tfoot>
                                                        <tr style="background-color: #f8fafc;">
                                                            <th colspan="3" class="text-right">Transaction Total:</th>
                                                            <th class="text-right">&#8377;{{ number_format($txn->total_fee_amount, 2) }}</th>
                                                            <th class="text-right">&#8377;{{ number_format($txn->total_late_fee, 2) }}</th>
                                                            <th class="text-right">{{ (int) $txn->max_discount }}%</th>
                                                            <th class="text-right" style="color: #065f46;">
                                                                &#8377;{{ number_format($txn->effective_status === 'paid' ? $txn->amount_paid : $txn->allocated_sum, 2) }}
                                                            </th>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="13" class="text-center py-5" style="color: #64748b;">
                                    <i class="fa fa-inbox fa-2x mb-2 d-block"></i>
                                    No online fee transactions match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap no-print">
                <div class="small" style="color: #64748b;">
                    Page {{ $transactions->currentPage() }} of {{ $transactions->lastPage() }}
                </div>
                <div>
                    {{ $transactions->links('pagination::bootstrap-4') }}
                </div>
            </div>
        </div>

        <!-- TAB 2: DATE-WISE COLLECTION -->
        <div class="tab-pane fade {{ $activeTab === 'date_wise' ? 'show active' : '' }}" id="tab-date-wise" role="tabpanel">
            <h5 class="font-weight-bold mb-3" style="color: #0f172a;">Date-wise Online Collection Summary</h5>
            <div class="report-table-scroll">
                <table class="table table-hover report-table sticky-report-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th class="text-center">Total Txns</th>
                            <th class="text-center">Successful</th>
                            <th class="text-right">Collected Amount</th>
                            <th class="text-center">Pending</th>
                            <th class="text-right">Pending Due</th>
                            <th class="text-center">Failed</th>
                            <th class="text-center">Refunded</th>
                            <th class="text-right">Refunded Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($dateWiseSummary as $day)
                            <tr>
                                <td class="font-weight-bold">{{ $day->period_label }}</td>
                                <td class="text-center">{{ $day->total_transactions }}</td>
                                <td class="text-center"><span class="count-pill-success">{{ $day->paid_count }}</span></td>
                                <td class="text-right font-weight-bold" style="color: #065f46;">&#8377;{{ number_format($day->paid_amount, 2) }}</td>
                                <td class="text-center"><span class="count-pill-warning">{{ $day->pending_count }}</span></td>
                                <td class="text-right">&#8377;{{ number_format($day->pending_amount, 2) }}</td>
                                <td class="text-center"><span class="count-pill-danger">{{ $day->failed_count }}</span></td>
                                <td class="text-center">{{ $day->refunded_count }}</td>
                                <td class="text-right" style="color: #6d28d9;">&#8377;{{ number_format($day->refunded_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">No date-wise records available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 3: MONTH-WISE COLLECTION -->
        <div class="tab-pane fade {{ $activeTab === 'month_wise' ? 'show active' : '' }}" id="tab-month-wise" role="tabpanel">
            <h5 class="font-weight-bold mb-3" style="color: #0f172a;">Month-wise Online Collection Summary</h5>
            <div class="report-table-scroll">
                <table class="table table-hover report-table sticky-report-table">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="text-center">Total Txns</th>
                            <th class="text-center">Successful</th>
                            <th class="text-right">Collected Amount</th>
                            <th class="text-center">Pending</th>
                            <th class="text-right">Pending Due</th>
                            <th class="text-center">Failed</th>
                            <th class="text-center">Refunded</th>
                            <th class="text-right">Refunded Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($monthWiseSummary as $month)
                            <tr>
                                <td class="font-weight-bold">{{ $month->period_label }}</td>
                                <td class="text-center">{{ $month->total_transactions }}</td>
                                <td class="text-center"><span class="count-pill-success">{{ $month->paid_count }}</span></td>
                                <td class="text-right font-weight-bold" style="color: #065f46;">&#8377;{{ number_format($month->paid_amount, 2) }}</td>
                                <td class="text-center"><span class="count-pill-warning">{{ $month->pending_count }}</span></td>
                                <td class="text-right">&#8377;{{ number_format($month->pending_amount, 2) }}</td>
                                <td class="text-center"><span class="count-pill-danger">{{ $month->failed_count }}</span></td>
                                <td class="text-center">{{ $month->refunded_count }}</td>
                                <td class="text-right" style="color: #6d28d9;">&#8377;{{ number_format($month->refunded_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">No month-wise records available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Transaction Detail Modal -->
<div class="modal fade no-print" id="transactionDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content" style="border-radius: 10px; border: 1px solid #cbd5e1;">
            <div class="modal-header" style="background-color: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                <h5 class="modal-title font-weight-bold" style="color: #0f172a;">
                    <i class="fa fa-receipt text-primary mr-2"></i> Online Payment Transaction Details
                </h5>
                <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="transactionDetailBody">
                <div class="text-center py-5">
                    <i class="fa fa-spinner fa-spin fa-2x text-primary"></i>
                    <p class="mt-2 text-muted">Loading transaction &amp; Razorpay details...</p>
                </div>
            </div>
            <div class="modal-footer" style="background-color: #f8fafc; border-top: 1px solid #e2e8f0;">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Explicit reliable tab switching (compatible with both Bootstrap 4 and Bootstrap 5)
    var tabLinks = document.querySelectorAll('#reportTabs .nav-link');
    var tabPanes = document.querySelectorAll('.tab-content .tab-pane');
    var viewTabInput = document.getElementById('viewTabInput');

    tabLinks.forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            var targetSelector = link.getAttribute('data-tab-target') || link.getAttribute('href');
            var tabValue = link.getAttribute('data-tab-value');

            tabLinks.forEach(function (l) { l.classList.remove('active'); });
            tabPanes.forEach(function (pane) {
                pane.classList.remove('show', 'active');
            });

            link.classList.add('active');
            if (targetSelector) {
                var targetPane = document.querySelector(targetSelector);
                if (targetPane) {
                    targetPane.classList.add('show', 'active');
                }
            }
            if (viewTabInput && tabValue) {
                viewTabInput.value = tabValue;
            }
            syncStickyColumnOffsets();
        });
    });

    // Dynamically measure sticky column widths so col-1, col-2, and col-3 never overlap
    function syncStickyColumnOffsets() {
        var table = document.querySelector('#tab-transactions .sticky-report-table');
        if (!table) return;
        var th1 = table.querySelector('thead th.sticky-col-1');
        var th2 = table.querySelector('thead th.sticky-col-2');
        if (!th1 || !th2) return;

        var w1 = Math.round(th1.getBoundingClientRect().width);
        var w2 = Math.round(th2.getBoundingClientRect().width);
        if (w1 > 0 && w2 > 0) {
            table.style.setProperty('--sticky-col-2-left', w1 + 'px');
            table.style.setProperty('--sticky-col-3-left', (w1 + w2) + 'px');
        }
    }

    syncStickyColumnOffsets();
    window.addEventListener('resize', syncStickyColumnOffsets);

    // Helper to open/close modal cleanly across Bootstrap 4 (4.1.3 jQuery) and Bootstrap 5
    function showDetailModal() {
        var modalEl = document.getElementById('transactionDetailModal');
        if (!modalEl) return;
        if (window.jQuery && typeof jQuery(modalEl).modal === 'function') {
            jQuery(modalEl).modal('show');
        } else if (window.bootstrap && window.bootstrap.Modal && typeof window.bootstrap.Modal.getOrCreateInstance === 'function') {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            modalEl.style.display = 'block';
            modalEl.classList.add('show');
        }
    }

    function hideDetailModal() {
        var modalEl = document.getElementById('transactionDetailModal');
        if (!modalEl) return;
        if (window.jQuery && typeof jQuery(modalEl).modal === 'function') {
            jQuery(modalEl).modal('hide');
        } else {
            modalEl.style.display = 'none';
            modalEl.classList.remove('show');
        }
    }

    var closeModalBtns = document.querySelectorAll('#transactionDetailModal [data-dismiss="modal"], #transactionDetailModal [data-bs-dismiss="modal"]');
    closeModalBtns.forEach(function (closeBtn) {
        closeBtn.addEventListener('click', function () {
            hideDetailModal();
        });
    });

    // Inline expand (+) / collapse (-) fee components breakdown
    document.addEventListener('click', function (e) {
        var toggleBtn = e.target.closest('.btn-toggle-breakdown');
        if (!toggleBtn) return;

        var targetSel = toggleBtn.getAttribute('data-target');
        var breakdownRow = targetSel ? document.querySelector(targetSel) : null;
        if (!breakdownRow) return;

        var icon = toggleBtn.querySelector('i');
        var isHidden = breakdownRow.classList.contains('d-none');

        if (isHidden) {
            breakdownRow.classList.remove('d-none');
            toggleBtn.classList.add('expanded');
            if (icon) {
                icon.classList.remove('fa-plus-circle');
                icon.classList.add('fa-minus-circle');
            }
        } else {
            breakdownRow.classList.add('d-none');
            toggleBtn.classList.remove('expanded');
            if (icon) {
                icon.classList.remove('fa-minus-circle');
                icon.classList.add('fa-plus-circle');
            }
        }
    });

    // Sync Razorpay method and status button
    var btnSync = document.getElementById('btnSyncGateway');
    if (btnSync) {
        btnSync.addEventListener('click', function () {
            var originalHtml = btnSync.innerHTML;
            btnSync.disabled = true;
            btnSync.innerHTML = '<i class="fa fa-spinner fa-spin mr-1"></i> Syncing...';

            fetch("{{ route('online-fees-report.sync-gateway') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    session: document.getElementById('session') ? document.getElementById('session').value : 'all'
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var alertBox = document.getElementById('syncAlertContainer');
                if (data.success) {
                    alertBox.innerHTML = '<div class="alert alert-success alert-dismissible fade show">' +
                        '<strong>Sync Complete:</strong> ' + (data.message || '') +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button></div>';
                    if (data.synced_count > 0) {
                        setTimeout(function () { window.location.reload(); }, 900);
                    }
                } else {
                    alertBox.innerHTML = '<div class="alert alert-warning">Unable to sync Razorpay details.</div>';
                }
            })
            .catch(function () {
                document.getElementById('syncAlertContainer').innerHTML =
                    '<div class="alert alert-danger">Network error while syncing with Razorpay.</div>';
            })
            .finally(function () {
                btnSync.disabled = false;
                btnSync.innerHTML = originalHtml;
            });
        });
    }

    // View transaction details modal
    var detailButtons = document.querySelectorAll('.btn-view-details');
    detailButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var txnId = btn.getAttribute('data-transaction');
            var sessionDb = btn.getAttribute('data-session');
            var modalBody = document.getElementById('transactionDetailBody');

            modalBody.innerHTML = '<div class="text-center py-5">' +
                '<i class="fa fa-spinner fa-spin fa-2x text-primary"></i>' +
                '<p class="mt-2 text-muted">Fetching transaction details...</p></div>';

            showDetailModal();

            var url = "{{ url('online-fees-report/details') }}/" + encodeURIComponent(txnId) + "?session=" + encodeURIComponent(sessionDb);
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success || !res.data) {
                        modalBody.innerHTML = '<div class="alert alert-danger">Could not load transaction details.</div>';
                        return;
                    }
                    var d = res.data;
                    var s = d.student;
                    var p = d.payment;

                    var itemsHtml = '';
                    (d.items || []).forEach(function (item, i) {
                        itemsHtml += '<tr>' +
                            '<td>' + (i + 1) + '</td>' +
                            '<td>' + escapeHtml(item.fee_account) + '</td>' +
                            '<td>' + escapeHtml(item.fee_term) + '</td>' +
                            '<td class="text-right">&#8377;' + Number(item.fees_due).toFixed(2) + '</td>' +
                            '<td class="text-right">&#8377;' + Number(item.late_fee).toFixed(2) + '</td>' +
                            '<td class="text-right">' + Number(item.discount) + '%</td>' +
                            '<td class="text-right font-weight-bold">&#8377;' + Number(item.allocated_amount).toFixed(2) + '</td>' +
                            '</tr>';
                    });

                    var errorAlert = '';
                    if (p.error_description || p.error_code) {
                        errorAlert = '<div class="alert alert-danger mb-3"><strong>Failure Reason:</strong> ' +
                            escapeHtml((p.error_code ? p.error_code + ': ' : '') + (p.error_description || '')) + '</div>';
                    }

                    modalBody.innerHTML = errorAlert +
                        '<div class="row mb-3">' +
                            '<div class="col-md-6 mb-2">' +
                                '<div class="p-3 rounded border" style="background-color:#f8fafc;">' +
                                    '<h6 class="font-weight-bold mb-2" style="color:#0f172a;">Student Information</h6>' +
                                    '<div class="small"><strong>Name:</strong> ' + escapeHtml(s.name) + '</div>' +
                                    '<div class="small"><strong>Scholar No.:</strong> ' + escapeHtml(s.admission_no) + '</div>' +
                                    '<div class="small"><strong>Class / Section:</strong> ' + escapeHtml(s.class_name + ' - ' + s.section_name) + '</div>' +
                                    '<div class="small"><strong>Father Name:</strong> ' + escapeHtml(s.father_name) + '</div>' +
                                    '<div class="small"><strong>Mobile:</strong> ' + escapeHtml(s.mobile) + '</div>' +
                                    '<div class="small"><strong>Session:</strong> ' + escapeHtml(d.academic_session) + '</div>' +
                                '</div>' +
                            '</div>' +
                            '<div class="col-md-6 mb-2">' +
                                '<div class="p-3 rounded border" style="background-color:#f8fafc;">' +
                                    '<h6 class="font-weight-bold mb-2" style="color:#0f172a;">Gateway &amp; Receipt Summary</h6>' +
                                    '<div class="small"><strong>Status:</strong> <span class="status-badge status-' + escapeHtml(p.status) + '">' + escapeHtml(p.status.toUpperCase()) + '</span></div>' +
                                    '<div class="small mt-1"><strong>Payment Method:</strong> ' + escapeHtml(p.method.label || p.method) + (p.method_detail ? ' (' + escapeHtml(p.method_detail) + ')' : '') + '</div>' +
                                    '<div class="small"><strong>Receipt No.:</strong> ' + escapeHtml(p.receipt_number || 'Not Generated') + '</div>' +
                                    '<div class="small"><strong>Transaction ID:</strong> <span class="mono-id">' + escapeHtml(d.transaction_id) + '</span></div>' +
                                    '<div class="small"><strong>Razorpay Payment ID:</strong> <span class="mono-id">' + escapeHtml(p.razorpay_payment_id || 'N/A') + '</span></div>' +
                                    '<div class="small"><strong>Razorpay Order ID:</strong> <span class="mono-id">' + escapeHtml(p.razorpay_order_id || 'N/A') + '</span></div>' +
                                    '<div class="small"><strong>Initiated At:</strong> ' + escapeHtml(p.created_at || 'N/A') + '</div>' +
                                    '<div class="small"><strong>Payment Date:</strong> ' + escapeHtml(p.payment_date || 'N/A') + '</div>' +
                                    (p.settlement_date ? '<div class="small"><strong>Settled At:</strong> ' + escapeHtml(p.settlement_date) + '</div>' : '') +
                                    (p.razorpay_fee !== null ? '<div class="small"><strong>Gateway Fee / Tax:</strong> &#8377;' + Number(p.razorpay_fee).toFixed(2) + ' / &#8377;' + Number(p.razorpay_tax || 0).toFixed(2) + '</div>' : '') +
                                    (p.payer_email ? '<div class="small"><strong>Payer Email:</strong> ' + escapeHtml(p.payer_email) + '</div>' : '') +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<h6 class="font-weight-bold mb-2" style="color:#0f172a;">Fee Breakdown</h6>' +
                        '<div class="table-responsive">' +
                            '<table class="table table-sm table-bordered mb-0">' +
                                '<thead class="thead-light"><tr>' +
                                    '<th>#</th><th>Fee Head</th><th>Term</th><th class="text-right">Fee Due</th><th class="text-right">Late Fee</th><th class="text-right">Discount</th><th class="text-right">Allocated</th>' +
                                '</tr></thead>' +
                                '<tbody>' + itemsHtml + '</tbody>' +
                                '<tfoot><tr>' +
                                    '<th colspan="3" class="text-right">Totals:</th>' +
                                    '<th class="text-right">&#8377;' + Number(p.total_fee_amount).toFixed(2) + '</th>' +
                                    '<th class="text-right">&#8377;' + Number(p.total_late_fee).toFixed(2) + '</th>' +
                                    '<th class="text-right">' + Number(p.discount_percent) + '%</th>' +
                                    '<th class="text-right text-success">&#8377;' + Number(p.status === 'paid' ? p.amount_paid : 0).toFixed(2) + '</th>' +
                                '</tr></tfoot>' +
                            '</table>' +
                        '</div>';
                })
                .catch(function () {
                    modalBody.innerHTML = '<div class="alert alert-danger">Error loading transaction details.</div>';
                });
        });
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
});
</script>

@endsection
