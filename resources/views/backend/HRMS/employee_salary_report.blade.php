@extends('backend.layouts.main')

@section('main-container')
<style>
    .salary-report-table-wrap {
        max-height: 70vh;
        overflow: auto;
        border: 1px solid #dee2e6;
    }
    #salaryReportTable thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #f8f9fa;
        box-shadow: inset 0 -1px 0 #dee2e6;
        white-space: nowrap;
    }
</style>
<div class="main-content">
    <div class="breadcrumb d-flex flex-wrap justify-content-between align-items-center">
        <h1>Generated Salary Report</h1>
        <a href="{{ route('employee.salary.report.export', request()->only(['month', 'year', 'search'])) }}" class="btn btn-success">
            Export Excel
        </a>
    </div>
    <div class="separator-breadcrumb border-top"></div>

    @php
        /**
         * Safely get amount by key from a single array (case-insensitive).
         * Returns float value or 0.
         */
        function getD($d, $k) {
            if (!is_array($d)) return 0.0;

            $keyLower = strtolower(trim($k));
            foreach ($d as $item) {
                $name = isset($item['name']) ? $item['name'] : (isset($item['key']) ? $item['key'] : null);
                if ($name && strtolower(trim((string) $name)) === $keyLower) {
                    return (float) ($item['amount'] ?? $item['value'] ?? 0);
                }

                // Also support objects where top-level keys are the names:
                // e.g. ["HRA" => 1000, "DA" => 500]
                if (is_string($item) && strtolower($item) === $keyLower) {
                    // If array contains plain strings, skip (no amount available).
                    continue;
                }
            }

            // If $d is an associative array with name => amount pairs:
            if (array_key_exists($k, $d)) {
                return (float) $d[$k];
            }
            // try case-insensitive associative lookup
            foreach ($d as $assocKey => $val) {
                if (is_string($assocKey) && strtolower($assocKey) === $keyLower) {
                    return (float) $val;
                }
            }

            return 0.0;
        }

        /**
         * Search additions first, then deductions for the given key.
         */
        function getAmount($additions, $deductions, $key) {
            $val = getD($additions, $key);
            if ($val !== 0.0) return $val;
            return getD($deductions, $key);
        }
    @endphp

    <div class="card">
        <div class="card-body">
            <form id="salaryReportFilterForm" method="GET" action="{{ url('employee-salary-report') }}" class="row g-2 mb-3 align-items-end">
                <div class="col-md-2">
                    <label for="month">Month</label>
                    <select name="month" class="form-control">
                        <option value="">All</option>
                        @foreach(range(1,12) as $m)
                            <option value="{{ $m }}" {{ request('month') == $m ? 'selected' : '' }}>
                                {{ date('F', mktime(0, 0, 0, $m, 1)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="year">Year</label>
                    <select name="year" class="form-control">
                        <option value="">All</option>
                        @for($y = date('Y'); $y >= 2020; $y--)
                            <option value="{{ $y }}" {{ request('year') == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="search">Search (Name or ESS Code)</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search...">
                </div>
                <div class="col-md-2">
                    <label for="per_page">Show Entries</label>
                    @php $selectedPerPage = (string) ($filters['per_page'] ?? request('per_page', '25')); @endphp
                    <select name="per_page" id="per_page" class="form-control" onchange="document.getElementById('salaryReportFilterForm').submit();">
                        <option value="10" {{ $selectedPerPage === '10' ? 'selected' : '' }}>10</option>
                        <option value="25" {{ $selectedPerPage === '25' ? 'selected' : '' }}>25</option>
                        <option value="50" {{ $selectedPerPage === '50' ? 'selected' : '' }}>50</option>
                        <option value="100" {{ $selectedPerPage === '100' ? 'selected' : '' }}>100</option>
                        <option value="all" {{ $selectedPerPage === 'all' ? 'selected' : '' }}>All</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary me-2">Filter</button>
                    <a href="{{ url('employee-salary-report') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            @if($salaryReports->count())
                <div class="table-responsive salary-report-table-wrap">
                    <table class="table table-bordered mb-0" id="salaryReportTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Employee ID</th>
                                <th>Name / ESS Code</th>
                                <th>Month</th>
                                <th>Year</th>
                                <th>Gross</th>
								<th>Basic Salary</th>
								<th>DA</th>
								<th>HRA</th>
                                <th>EPFA</th>
                                <th>ESIC</th>
                                <th>PT (Professional Tax)</th>
                                <!--<th>Leaves</th>-->
                                <th>Late</th>
                                <th>Unapplied Leave</th>
                                <th>Grain Loan</th>
								<th>Net</th>
                                <th>Avg Salary</th>
                                <th>Generated</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $grouped = $salaryReports->groupBy(function($item) {
                                    return $item->month . '-' . $item->year;
                                });
                                $rowSr = (method_exists($salaryReports, 'firstItem') && $salaryReports->firstItem())
                                    ? $salaryReports->firstItem()
                                    : 1;
                            @endphp

                            @foreach($grouped as $monthYear => $reports)
                                @php
                                    [$monthNum, $year] = explode('-', $monthYear);
                                    $monthName = date('F', mktime(0, 0, 0, $monthNum, 1));
                                @endphp

                                <tr class="table-primary">
                                    <td colspan="19"><strong>{{ $monthName }} {{ $year }}</strong></td>
                                </tr>

                                @foreach($reports->sortBy('employee_id') as $report)
                                    @php
                                        // Safe decode additions and deductions -> always arrays
                                        $additionsRaw = $report->additions ?? '[]';
                                        $deductionsRaw = $report->deductions ?? '[]';

                                        $additions = is_array($additionsRaw) ? $additionsRaw : (json_decode($additionsRaw, true) ?: []);
                                        $deductions = is_array($deductionsRaw) ? $deductionsRaw : (json_decode($deductionsRaw, true) ?: []);

                                        // Final safety: if decode returned null, ensure array
                                        if (!is_array($additions)) $additions = [];
                                        if (!is_array($deductions)) $deductions = [];
                                    @endphp
                                    <tr>
                                        <td>{{ $rowSr++ }}</td>
                                        <td>{{ $report->employee_id }}</td>
                                        <td>
                                            {{ $report->employee->first_name ?? 'N/A' }} {{ $report->employee->last_name ?? '' }}<br>
                                            <small>{{ $report->employee->biometricDetail->ess_emp_code ?? 'N/A' }}</small>
                                        </td>
                                        <td>{{ $monthName }}</td>
                                        <td>{{ $year }}</td>
                                        <td>{{ number_format($report->gross_salary, 2) }}</td>
                                        <td>{{ number_format($report->basic_salary ?? 0, 2) }}</td>
										<td>{{ number_format($report->da, 2) }}</td>
										<td>{{ number_format($report->hra, 2) }}</td>
										<td>{{ number_format($report->epfa, 2) }}</td>
										<td>{{ number_format($report->esic, 2) }}</td>
                                        @php
                                            $ptVal = getAmount($additions, $deductions, 'Professional Tax');
                                            if ($ptVal === 0.0) {
                                                $ptVal = getAmount($additions, $deductions, 'PT');
                                            }
                                        @endphp
                                        <td>{{ number_format($ptVal, 2) }}</td>
                                        <!--<td>{{ number_format(getAmount($additions, $deductions, 'Leaves'), 2) }}</td>-->
                                        <td>{{ number_format($report->late_deduction_amount, 2) }}</td>
                                        <td>{{ number_format($report->unapprovd_leaves, 2) }}</td>
                                        <td>{{ number_format(getAmount($additions, $deductions, 'Grain Loan'), 2) }}</td>
										<td>{{ number_format($report->net_salary, 2) }}</td>

                                        <td>{{ number_format($avgNetSalaries[$report->employee_id] ?? 0, 2) }}</td>
                                        <td>{{ $report->generated_at ? \Carbon\Carbon::parse($report->generated_at)->format('d M Y h:i A') : 'N/A' }}</td>
                                        <td>
                                            <a href="{{ route('salary.slip.print', $report->id) }}" target="_blank" class="btn btn-sm btn-info">Print Slip</a>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(method_exists($salaryReports, 'links'))
                    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
                        <div class="text-muted small">
                            Showing {{ $salaryReports->firstItem() }} to {{ $salaryReports->lastItem() }} of {{ $salaryReports->total() }} entries
                        </div>
                        <div>
                            {!! $salaryReports->appends(request()->except('page'))->links('pagination::bootstrap-4') !!}
                        </div>
                    </div>
                @endif
            @else
                <p class="text-center text-danger mt-4">No records found for selected filters.</p>
            @endif
        </div>
    </div>
</div>
@endsection
