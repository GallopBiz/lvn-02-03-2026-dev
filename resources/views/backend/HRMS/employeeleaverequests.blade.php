@extends('backend.layouts.main')
@section('main-container')

<style>
    .uperletter {
        text-transform: capitalize;
    }
</style>
<meta name="csrf-token" content="{{ csrf_token() }}">

@php $i = 0; @endphp
<div class="main-content">
    <div class="separator-breadcrumb border-top"></div>
    <div class="row">
        <div class="col-md-12 mb-4">
            <div class="breadcrumb">
                <h1 class="me-2">Employees Leave Requests :-</h1>
            </div>
            <div class="separator-breadcrumb border-top"></div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="card text-start">
                <div class="card-body">
					<form method="GET" action="{{ url()->current() }}" class="row g-2 mb-3">
						<div class="col-md-3">
							<select name="employee_id" class="form-select">
								<option value="">Employee Wise</option>
								@foreach($employees as $emp)
									<option value="{{ $emp->id }}"
										{{ request('employee_id') == $emp->id ? 'selected' : '' }}>
										{{ $emp->first_name }} {{ $emp->last_name }}
									</option>
								@endforeach
							</select>
						</div>

						<div class="col-md-2">
							<select name="status" class="form-select">
								<option value="">Leave Status</option>
								<option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
								<option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>Approved</option>
								<option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Rejected</option>
							</select>
						</div>

						<div class="col-md-2">
							<input type="date" name="from_date" class="form-control"
								   value="{{ request('from_date') }}">
						</div>

						<div class="col-md-2">
							<input type="date" name="to_date" class="form-control"
								   value="{{ request('to_date') }}">
						</div>

						<div class="col-md-2">
							<input type="text" name="search" class="form-control"
								   placeholder="Search..."
								   value="{{ request('search') }}">
						</div>

						<div class="col-md-2 d-flex gap-2 align-items-end">
							<button type="submit" class="btn btn-primary w-100">
								Filter
							</button>

							<a href="{{ url()->current() }}" class="btn btn-outline-secondary w-100">
								Reset
							</a>

                            <a href="{{ route('employeeleaves.export', request()->query()) }}" class="btn btn-success w-100">
                                Export CSV
                        </a>
						</div>
					</form>

                    <div class="table-responsive">
                        <table class="display table table-striped table-bordered" id="deafult_ordering_table_wrapper" style="width: 100%">
                            <thead>
                                <tr>
                                    <th>Sr.</th>
                                    <th>Employee Name</th>
                                    <th>Start Date</th>
                                    <th>End Date</th>
                                    <th>Total Applied Leaves</th>
                                    <th>Leave Type</th>
                                    <th>Half Day Type</th>
                                    <th>Note</th>
                                    <th>Status</th>
                                    <th>Leave Submitted Date & Time</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($stream as $streams)
                                    <tr>
                                        <td>
											{{ ($stream->currentPage() - 1) * $stream->perPage() + $loop->iteration }}
										</td>
                                        <td class="uperletter">{{ $streams->employee->first_name }} {{ $streams->employee->last_name }}</td>
                                        <td>{{ date('d-m-Y', strtotime($streams->start_date)) }}</td>
                                        <td>{{ date('d-m-Y', strtotime($streams->end_date)) }}</td>
                                        <td>
                                            @if($streams->is_half_day)
                                                0.5
                                            @else
                                                @php
                                                    $start_date = new DateTime($streams->start_date);
                                                    $end_date = new DateTime($streams->end_date);
                                                    $interval = $start_date->diff($end_date);
                                                    echo $interval->days + 1;
                                                @endphp
                                            @endif
                                        </td>
                                        <td class="uperletter">
                                            @if ($streams->leave_type_id == 6 || optional($streams->leaveType)->is_paid === 0 || stripos(optional($streams->leaveType)->name ?? '', 'Leave Application') !== false)
                                                <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.85rem; border: 1px solid #d39e00;">{{ $streams->leaveType->name ?? 'Leave Application' }}</span>
                                            @else
                                                {{ $streams->leaveType->name ?? 'N/A' }}
                                            @endif
                                        </td>
                                        <td>
                                            @if($streams->is_half_day)
                                                {{ ucfirst($streams->half_day_type) }} Half
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>{{ strlen($streams->reason) > 60 ? substr($streams->reason, 0, 60) . '...' : $streams->reason }}</td>
                                        <td class="uperletter">
                                            {{ $streams->status }}
                                            @if($streams->is_admin_modified)
                                                <div class="mt-1">
                                                    <span class="badge bg-info text-dark" title="{{ $streams->admin_modification_note }}">Modified by Admin</span>
                                                </div>
                                                @if(!empty($streams->admin_modification_note))
                                                    <small class="text-muted d-block" style="font-size: 0.75rem; text-transform: none;">{{ Str::limit($streams->admin_modification_note, 80) }}</small>
                                                @endif
                                            @endif
                                        </td>
                                        <td>{{ $streams->created_at ? $streams->created_at->format('d-m-Y h:i A') : '-' }}</td>
                                        <td class='d-flex flex-wrap'>
                                            <button class="btn btn-primary m-1" data-bs-toggle="modal" data-bs-target="#viewModal{{ $streams->id }}">View</button>
                                            <button class="btn btn-warning m-1" data-bs-toggle="modal" data-bs-target="#editModal{{ $streams->id }}">Edit</button>
                                            <!-- Edit Modal -->
                                            <div class="modal fade" id="editModal{{ $streams->id }}" tabindex="-1" aria-labelledby="editModalLabel{{ $streams->id }}" aria-hidden="true">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content">
                                                        <form method="POST" action="{{ route('employeeleaves.edit', $streams->id) }}">
                                                            @csrf
                                                            @php
                                                                $editIsHalfDay = in_array(strtolower(trim((string) $streams->is_half_day)), ['1', 'true', 'yes', 'on'], true);
                                                            @endphp
                                                            <div class="modal-header">
                                                                <h5 class="modal-title" id="editModalLabel{{ $streams->id }}">
                                                                    Edit Leave Request - {{ $streams->employee->first_name }} {{ $streams->employee->last_name }}
                                                                    <span class="badge bg-secondary ms-2">{{ ucfirst($streams->status) }}</span>
                                                                </h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body text-start">
                                                                <div class="row g-3">
                                                                    <div class="col-md-4">
                                                                        <label class="form-label">Leave Type <span class="text-danger">*</span></label>
                                                                        <select name="leave_type_id" class="form-select" required>
                                                                            @foreach ($leaveTypes as $type)
                                                                                <option value="{{ $type->id }}" {{ (int) $type->id === (int) $streams->leave_type_id ? 'selected' : '' }}>
                                                                                    {{ $type->name }}
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label">Start Date <span class="text-danger">*</span></label>
                                                                        <input type="date" name="start_date" class="form-control edit-start-date" data-request-id="{{ $streams->id }}" value="{{ $streams->start_date }}" required>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label">End Date <span class="text-danger">*</span></label>
                                                                        <input type="date" name="end_date" class="form-control edit-end-date" data-request-id="{{ $streams->id }}" value="{{ $streams->end_date }}" required>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <div class="form-check mt-2">
                                                                            <input type="checkbox" class="form-check-input edit-half-day-toggle" id="editHalfDay{{ $streams->id }}" data-request-id="{{ $streams->id }}" name="is_half_day" value="1" {{ $editIsHalfDay ? 'checked' : '' }}>
                                                                            <label class="form-check-label" for="editHalfDay{{ $streams->id }}">Half Day Leave</label>
                                                                        </div>
                                                                    </div>
                                                                    <div class="col-md-6 edit-half-day-type-wrap-{{ $streams->id }}" style="{{ $editIsHalfDay ? '' : 'display:none;' }}">
                                                                        <label class="form-label">Half Day Type</label>
                                                                        <select name="half_day_type" class="form-select">
                                                                            <option value="first" {{ strtolower((string) $streams->half_day_type) === 'first' ? 'selected' : '' }}>First Half</option>
                                                                            <option value="second" {{ strtolower((string) $streams->half_day_type) === 'second' ? 'selected' : '' }}>Second Half</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-12">
                                                                        <label class="form-label">Reason / Note <span class="text-danger">*</span></label>
                                                                        <textarea name="reason" class="form-control" rows="2" required>{{ $streams->reason }}</textarea>
                                                                    </div>
                                                                    <div class="col-md-12">
                                                                        <label class="form-label">Correction Remarks (Optional, visible to staff)</label>
                                                                        <input type="text" name="admin_remark" class="form-control" placeholder="e.g., Corrected to Half Day / Changed leave type">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Modal -->
                                            <div class="modal fade" id="viewModal{{ $streams->id }}" tabindex="-1" aria-labelledby="viewModalLabel{{ $streams->id }}" aria-hidden="true">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content">
                                                        <form method="POST" action="{{ route('employeeleaves.update', $streams->id) }}">
                                                            @csrf
                                                            @php
                                                                $isAppLwp = ($streams->leave_type_id == 6 || optional($streams->leaveType)->is_paid === 0 || stripos(optional($streams->leaveType)->name ?? '', 'Leave Application') !== false);
                                                                $period = \Carbon\CarbonPeriod::create($streams->start_date, $streams->end_date);
                                                            @endphp
                                                            <div class="modal-header {{ $isAppLwp ? 'bg-light' : '' }}">
                                                                <h5 class="modal-title" id="viewModalLabel{{ $streams->id }}">
                                                                    Leave Request - {{ $streams->employee->first_name }} {{ $streams->employee->last_name }}
                                                                    @if ($isAppLwp)
                                                                        <span class="badge bg-warning text-dark ms-2" style="font-size: 0.85rem; border: 1px solid #d39e00; vertical-align: middle;">Leave Application</span>
                                                                    @endif
                                                                </h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p><strong>Leave Period:</strong>
                                                                    {{ \Carbon\Carbon::parse($streams->start_date)->format('d-m-Y') }} to
                                                                    {{ \Carbon\Carbon::parse($streams->end_date)->format('d-m-Y') }}
                                                                </p>
                                                                <p><strong>Reason:</strong> {{ $streams->reason }}</p>

                                                                @if ($isAppLwp)
                                                                    <div class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center" style="background-color: #fff3cd; border: 1px solid #ffeeba; color: #856404; border-radius: 6px;">
                                                                        <span style="font-size: 0.95rem;">
                                                                            <strong>Requested as:</strong> 
                                                                            <span class="badge bg-warning text-dark px-2 py-1 ms-1" style="font-size: 0.9rem; font-weight: 700; border: 1px solid #d39e00;">Leave Application</span>
                                                                            <span class="text-muted ms-2">(Unpaid leave / Leave Without Pay)</span>
                                                                        </span>
                                                                    </div>
                                                                @endif

                                                                <div class="table-responsive mt-3">
                                                                    <table class="table table-bordered">
                                                                        <thead>
                                                                            <tr>
                                                                                <th>Date</th>
                                                                                <th>Leave Type</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody>
                                                                            @foreach ($period as $date)
                                                                                <tr>
                                                                                    <td>{{ $date->format('d-m-Y') }}</td>
                                                                                    <td>
                                                                                        <select name="leave_types[{{ $date->format('Y-m-d') }}]" class="form-select {{ $isAppLwp ? 'border-warning' : '' }}" required>
                                                                                            @foreach ($leaveTypesByStaffType->get($streams->employee->staff_type_id, collect()) as $type)
                                                                                                <option value="{{ $type->id }}" 
                                                                                                    {{ $type->id == $streams->leave_type_id ? 'selected' : '' }}
                                                                                                >
                                                                                                    {{ $type->name }}
                                                                                                </option>
                                                                                            @endforeach
                                                                                        </select>
                                                                                    </td>
                                                                                </tr>
                                                                            @endforeach
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <input type="hidden" name="status" value="approved">
                                                                <button type="submit" class="btn btn-success">Approve</button>
                                                                <button type="submit" name="status" value="rejected" class="btn btn-danger">Reject</button>
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>                                    
                                @endforeach
                            </tbody>
                        </table>
						<div class="d-flex justify-content-between align-items-center mt-3">
							<div class="text-muted">
								Showing {{ $stream->firstItem() }} to {{ $stream->lastItem() }} of {{ $stream->total() }} entries
							</div>

							<div>
								{{ $stream->appends(request()->except('page'))->links('pagination::bootstrap-4') }}
							</div>
						</div>


                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>
<script>
    function capitalizeSelectOptions(selectId) {
        const select = document.getElementById(selectId);
        if (select) {
            Array.from(select.options).forEach(option => {
                option.innerText = capitalizeWords(option.innerText);
            });
        }
    }
    function capitalizeWords(str) {
        return str
            .toLowerCase()
            .split(' ')
            .map(word => word.charAt(0).toUpperCase() + word.substring(1))
            .join(' ');
    }
    document.addEventListener('DOMContentLoaded', function() {
        capitalizeSelectOptions('employee_id');

        document.querySelectorAll('.edit-half-day-toggle').forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                const reqId = this.getAttribute('data-request-id');
                const wrap = document.querySelector('.edit-half-day-type-wrap-' + reqId);
                const startInput = document.querySelector('.edit-start-date[data-request-id="' + reqId + '"]');
                const endInput = document.querySelector('.edit-end-date[data-request-id="' + reqId + '"]');
                if (wrap) {
                    wrap.style.display = this.checked ? '' : 'none';
                }
                if (this.checked && startInput && endInput && startInput.value) {
                    endInput.value = startInput.value;
                }
            });
        });

        document.querySelectorAll('.edit-start-date').forEach(function (startInput) {
            startInput.addEventListener('change', function () {
                const reqId = this.getAttribute('data-request-id');
                const checkbox = document.querySelector('.edit-half-day-toggle[data-request-id="' + reqId + '"]');
                const endInput = document.querySelector('.edit-end-date[data-request-id="' + reqId + '"]');
                if (checkbox && checkbox.checked && endInput) {
                    endInput.value = this.value;
                }
            });
        });
    });
</script>
@endsection
