@extends('backend.layouts.main')
@section('main-container')

<style>
    .uperletter {
        text-transform: capitalize;
    }
</style>

<div class="main-content pt-4">
    <div class="row">
        <!-- Form Section -->
        <div class="col-md-4 form-group mb-3">
            <div class="form_section1_div">
                <div class="breadcrumb">
                    <h1 class="me-2">{{ !empty($editingEntry) ? 'Edit Bus Maintenance' : 'Add Bus Maintenance' }}</h1>
                </div>
                <div class="separator-breadcrumb border-top"></div>
                @php($isEditing = !empty($editingEntry))
                @php($editDateValue = $isEditing ? ((!empty($editingEntry->invoice_date) && $editingEntry->invoice_date !== '0000-00-00') ? \Carbon\Carbon::parse($editingEntry->invoice_date)->format('Y-m-d') : ((!empty($editingEntry->maintenance_date) && $editingEntry->maintenance_date !== '0000-00-00') ? \Carbon\Carbon::parse($editingEntry->maintenance_date)->format('Y-m-d') : '')) : '')
                @php($returnQuery = array_filter(['search' => $search ?? null, 'date_from' => $dateFrom ?? null, 'date_to' => $dateTo ?? null, 'group_id' => $groupId ?? null, 'per_page' => $perPage ?? null, 'page' => request('page')], fn ($v) => $v !== null && $v !== ''))
                <form action="{{ $isEditing ? url('update-bus-maintenance/'.$editingEntry->id) : url('store-bus-maintenance') }}" method="post" enctype="multipart/form-data" class="p-4 uperletter">
                    @csrf
                    @if($isEditing)
                        <input type="hidden" name="id" value="{{ $editingEntry->id }}">
                        @foreach($returnQuery as $qKey => $qVal)
                            <input type="hidden" name="{{ $qKey }}" value="{{ $qVal }}">
                        @endforeach
                    @endif
                    <div class="row">
                        <div class="col-md-12 form-group mb-3">
                            <label>Vehicle Number:</label>
                            <select name="vehicle_no" class="form-control" required>
                                <option value="">Select Vehicle</option>
                                @if($isEditing && !empty($editingEntry->vehicle_no) && !$vehicles->contains('vehicelno', $editingEntry->vehicle_no))
                                    <option value="{{ $editingEntry->vehicle_no }}" selected>{{ $editingEntry->vehicle_no }}</option>
                                @endif
                                @foreach($vehicles as $v)
                                    <option value="{{ $v->vehicelno }}" {{ ($isEditing && $editingEntry->vehicle_no == $v->vehicelno) ? 'selected' : '' }}>{{ $v->vehicelno }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Maintenance Group:</label>
                            <select name="maintenance_group_id" class="form-control" required>
                                <option value="">Select Group</option>
                                @if($isEditing && !empty($editingEntry->maintenance_group_id) && !$maintenance_groups->contains('id', $editingEntry->maintenance_group_id))
                                    <option value="{{ $editingEntry->maintenance_group_id }}" selected>{{ $editingEntry->group_name ?? ('Group #' . $editingEntry->maintenance_group_id) }}</option>
                                @endif
                                @foreach($maintenance_groups as $group)
                                    <option value="{{ $group->id }}" {{ ($isEditing && (int)$editingEntry->maintenance_group_id === (int)$group->id) ? 'selected' : '' }}>{{ $group->maintenance_group_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Maintenance Head:</label>
                            <select name="maintenance_head_id" class="form-control" required>
                                <option value="">Select Head</option>
                                @if($isEditing && !empty($editingEntry->maintenance_head_id) && !$maintenance_heads->contains('id', $editingEntry->maintenance_head_id))
                                    <option value="{{ $editingEntry->maintenance_head_id }}" selected>{{ $editingEntry->head_name ?? ('Head #' . $editingEntry->maintenance_head_id) }}</option>
                                @endif
                                @foreach($maintenance_heads as $head)
                                    <option value="{{ $head->id }}" {{ ($isEditing && (int)$editingEntry->maintenance_head_id === (int)$head->id) ? 'selected' : '' }}>{{ $head->maintenance_head_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Invoice Date:</label>
                            <input required type="date" class="form-control" name="invoice_date" value="{{ $editDateValue }}">
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Amount:</label>
                            <input required type="number" step="0.01" class="form-control" name="amount" value="{{ $isEditing ? $editingEntry->amount : '' }}">
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Remarks:</label>
                            <textarea class="form-control" name="remarks" rows="2" placeholder="Remarks...">{{ $isEditing ? $editingEntry->remarks : '' }}</textarea>
                        </div>

                        <div class="col-md-12 form-group mb-3">
                            <label>Upload Invoice:</label>
                            <input type="file" class="form-control" name="invoice_file" accept="application/pdf,image/*">
                            @if($isEditing && !empty($editingEntry->invoice_file_resolved ?? $editingEntry->invoice_file))
                                <small class="form-text text-muted mt-1">
                                    Current Invoice:
                                    <a href="{{ asset('uploads/invoices/'.($editingEntry->invoice_file_resolved ?? $editingEntry->invoice_file)) }}" target="_blank">View Current</a>
                                    (leave blank to keep existing file)
                                </small>
                            @endif
                        </div>

                        <div class="col-md-12">
                            <button class="btn btn-primary">{{ $isEditing ? 'Update' : 'Submit' }}</button>
                            @if($isEditing)
                                <a href="{{ route('transport.bus.maintenance.form', $returnQuery) }}" class="btn btn-secondary">Cancel</a>
                            @else
                                <button type="reset" class="btn btn-secondary">Reset</button>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Maintenance History Table -->
        <div class="col-md-8">
            <div class="form_section1_div">
                <div class="breadcrumb d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h1 class="me-2 mb-0">Maintenance History</h1>
                    @php($printQuery = array_filter(['search' => $search ?? null, 'date_from' => $dateFrom ?? null, 'date_to' => $dateTo ?? null, 'group_id' => $groupId ?? null, 'per_page' => $perPage ?? null], fn ($v) => $v !== null && $v !== ''))
                    <div class="d-flex flex-wrap gap-2">
                        <a id="printDateWiseBtn" href="{{ route('transport.bus.maintenance.print', array_merge($printQuery, ['print_mode' => 'date_wise'])) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                            Print Date Wise
                        </a>
                        <a id="printGroupWiseBtn" href="{{ route('transport.bus.maintenance.print', array_merge($printQuery, ['print_mode' => 'group_wise'])) }}" target="_blank" class="btn btn-sm btn-outline-success">
                            Print Group Wise
                        </a>
                    </div>
                </div>
                <div class="separator-breadcrumb border-top"></div>

                <div class="table-responsive p-2">
                    <form id="maintenanceFilterForm" method="GET" action="{{ url('bus-maintenance-entry') }}" class="row g-2 align-items-end mb-3">
                        <div class="col-auto">
                            <label for="per_page" class="form-label mb-1 small">Show</label>
                            <select name="per_page" id="per_page" class="form-control form-control-sm" onchange="this.form.submit()">
                                @foreach([10, 15, 25, 50, 100] as $size)
                                    <option value="{{ $size }}" {{ (int)($perPage ?? 15) === $size ? 'selected' : '' }}>{{ $size }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-3 col-md-2">
                            <label for="filter_date_from" class="form-label mb-1 small">From Date</label>
                            <input type="date" id="filter_date_from" name="date_from" value="{{ $dateFrom ?? '' }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-3 col-md-2">
                            <label for="filter_date_to" class="form-label mb-1 small">To Date</label>
                            <input type="date" id="filter_date_to" name="date_to" value="{{ $dateTo ?? '' }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-3 col-md-2">
                            <label for="filter_group_id" class="form-label mb-1 small">Group</label>
                            <select name="group_id" id="filter_group_id" class="form-control form-control-sm">
                                <option value="">All Groups</option>
                                @foreach($maintenance_groups as $group)
                                    <option value="{{ $group->id }}" {{ (int)($groupId ?? 0) === (int)$group->id ? 'selected' : '' }}>{{ $group->maintenance_group_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col">
                            <label for="searchInput" class="form-label mb-1 small">Search</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="searchInput" name="search" value="{{ $search ?? '' }}" class="form-control" placeholder="Vehicle, group, head, date, amount...">
                                <button type="submit" class="btn btn-primary">Search</button>
                                @if(!empty($search) || !empty($dateFrom) || !empty($dateTo) || !empty($groupId))
                                    <a href="{{ url('bus-maintenance-entry') }}?per_page={{ $perPage ?? 15 }}" class="btn btn-outline-secondary">Reset</a>
                                @endif
                            </div>
                        </div>
                    </form>

                    <table id="maintenanceTable" class="table table-striped table-bordered" style="width:100%">
                        <thead>
                            <tr>
                                <th>Sr.</th>
                                <th>Vehicle No</th>
                                <th>Group</th>
                                <th>Head</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Invoice</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($maintenances as $key => $m)
                                <tr>
                                    <td>{{ ($maintenances->firstItem() ?? 0) + $key }}</td>
                                    <td>{{ $m->vehicle_no }}</td>
                                    <td>{{ $m->group_name }}</td>
                                    <td>{{ $m->head_name }}</td>
                                    @php($rawDate = (!empty($m->invoice_date) && $m->invoice_date !== '0000-00-00') ? $m->invoice_date : ((!empty($m->maintenance_date) && $m->maintenance_date !== '0000-00-00') ? $m->maintenance_date : $m->created_at))
                                    <td data-order="{{ $rawDate ? \Carbon\Carbon::parse($rawDate)->format('Y-m-d') : '' }}">
                                        {{ $rawDate ? \Carbon\Carbon::parse($rawDate)->format('d-m-Y') : 'N/A' }}
                                    </td>
                                    <td>{{ $m->amount }}</td>
                                    <td>
                                        @php($invoiceFile = $m->invoice_file_resolved ?? $m->invoice_file)
                                        @if($invoiceFile)
                                            <a href="{{ asset('uploads/invoices/'.$invoiceFile) }}" target="_blank">View</a>
                                        @else
                                            N/A
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a href="{{ route('transport.bus.maintenance.edit', array_merge(['id' => $m->id], $returnQuery)) }}" class="btn btn-sm btn-primary">Edit</a>
                                            <a href="{{ url('delete-bus-maintenance/'.$m->id) }}" class="btn btn-sm btn-danger" onclick="return confirm('Delete this entry?')">Delete</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center">No records found</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Sr.</th>
                                <th>Vehicle No</th>
                                <th>Group</th>
                                <th>Head</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Invoice</th>
                                <th>Action</th>
                            </tr>
                        </tfoot>
                    </table>

                    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-2">
                        <div class="text-muted small">
                            @if($maintenances->total() > 0)
                                Showing {{ $maintenances->firstItem() }} to {{ $maintenances->lastItem() }} of {{ $maintenances->total() }} entries
                            @else
                                Showing 0 entries
                            @endif
                        </div>
                        <div>
                            {{ $maintenances->links('pagination::bootstrap-4') }}
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const printBaseUrl = @json(route('transport.bus.maintenance.print'));
    const dateFromEl = document.getElementById('filter_date_from');
    const dateToEl = document.getElementById('filter_date_to');
    const groupEl = document.getElementById('filter_group_id');
    const searchEl = document.getElementById('searchInput');
    const perPageEl = document.getElementById('per_page');
    const dateBtn = document.getElementById('printDateWiseBtn');
    const groupBtn = document.getElementById('printGroupWiseBtn');

    function syncPrintLinks() {
        const params = new URLSearchParams();
        if (searchEl && searchEl.value.trim() !== '') params.set('search', searchEl.value.trim());
        if (dateFromEl && dateFromEl.value) params.set('date_from', dateFromEl.value);
        if (dateToEl && dateToEl.value) params.set('date_to', dateToEl.value);
        if (groupEl && groupEl.value) params.set('group_id', groupEl.value);
        if (perPageEl && perPageEl.value) params.set('per_page', perPageEl.value);

        if (dateBtn) {
            const p1 = new URLSearchParams(params);
            p1.set('print_mode', 'date_wise');
            dateBtn.href = `${printBaseUrl}?${p1.toString()}`;
        }
        if (groupBtn) {
            const p2 = new URLSearchParams(params);
            p2.set('print_mode', 'group_wise');
            groupBtn.href = `${printBaseUrl}?${p2.toString()}`;
        }
    }

    [dateFromEl, dateToEl, groupEl, searchEl, perPageEl].forEach(function (el) {
        if (el) {
            el.addEventListener('change', syncPrintLinks);
            el.addEventListener('input', syncPrintLinks);
        }
    });
});
</script>

@endsection
