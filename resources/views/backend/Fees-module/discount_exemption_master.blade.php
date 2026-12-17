@extends('backend.layouts.main')
@section('main-container')
<div class="main-content">
    <div class="breadcrumb">
        <h1>Discount / Exemption Management</h1>
        <ul>
            <li><a href="{{ route('admin.dashboard') }}">Dashboard</a></li>
            <li>Fees</li>
            <li>Discount / Exemption Master</li>
        </ul>
    </div>
    <div class="separator-breadcrumb border-top"></div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close close" data-bs-dismiss="alert" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close close" data-bs-dismiss="alert" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    {{-- Create / Edit Configured Discount / Exemption --}}
    <div class="card mb-4" style="border: 1px solid #dbe2ea; border-top: 3px solid #1b2b6b; border-radius: 8px; background: #ffffff;">
        <div class="card-header py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
            <h5 class="mb-0 font-weight-bold text-dark">
                {{ $editing ? 'Edit Discount / Exemption: ' . $editing->name : 'Add New Discount / Exemption Option' }}
            </h5>
            <small class="text-muted">
                All active discounts configured here automatically appear as selectable checkboxes in <strong>Student Fees Master</strong> and apply consistently across Offline Challan, Online Fee Portal, and Student Ledger.
            </small>
        </div>
        <div class="card-body p-4">
            <form method="POST" action="{{ $editing ? route('discount-exemption-master.update', $editing->id) : route('discount-exemption-master.store') }}">
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="row">
                    <div class="col-md-5 form-group mb-3">
                        <label class="font-weight-bold small">Discount / Exemption Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required
                               value="{{ old('name', $editing->name ?? '') }}"
                               placeholder="e.g. Lunch Fee 25% Concession / Merit Scholarship">
                    </div>
                    <div class="col-md-3 form-group mb-3">
                        <label class="font-weight-bold small">Code</label>
                        <input type="text" name="code" class="form-control"
                               value="{{ old('code', $editing->code ?? '') }}"
                               placeholder="Auto if blank">
                    </div>
                    <div class="col-md-4 form-group mb-3">
                        <label class="font-weight-bold small">Applicable Term <span class="text-danger">*</span></label>
                        @php $selTerm = old('term_str', $editing->term_str ?? 'ALL'); @endphp
                        <select name="term_str" class="form-control" required>
                            <option value="ALL" {{ $selTerm === 'ALL' ? 'selected' : '' }}>ALL Terms</option>
                            <option value="1st" {{ $selTerm === '1st' ? 'selected' : '' }}>1st</option>
                            <option value="2nd" {{ $selTerm === '2nd' ? 'selected' : '' }}>2nd</option>
                            <option value="3rd" {{ $selTerm === '3rd' ? 'selected' : '' }}>3rd</option>
                            <option value="4th" {{ $selTerm === '4th' ? 'selected' : '' }}>4th</option>
                        </select>
                    </div>
                </div>

                @php
                    $selectedHeads = old('head_names');
                    if ($selectedHeads === null) {
                        $rawHeads = old('head_name', $editing->head_name ?? 'TUITION FEES');
                        $selectedHeads = array_values(array_filter(array_map('trim', explode(',', (string) $rawHeads))));
                    }
                    $selectedHeadsUpper = array_map('strtoupper', (array) $selectedHeads);
                @endphp
                <div class="row mb-3">
                    <div class="col-md-12">
                        <label class="font-weight-bold small d-block mb-1">
                            Applicable Fee Components <span class="text-danger">*</span>
                            <span class="text-muted font-weight-normal">(Select one or multiple heads, or ALL Fee Components)</span>
                        </label>
                        <div class="p-2 border rounded d-flex flex-wrap gap-3" style="background: #f8fafc;">
                            @php $isAllSelected = in_array('ALL', $selectedHeadsUpper, true); @endphp
                            @foreach ($feeHeads as $h)
                                @php $isHeadChecked = $isAllSelected || in_array(strtoupper($h), $selectedHeadsUpper, true); @endphp
                                <label class="form-check form-check-inline mb-1 me-3" style="cursor: pointer;">
                                    <input type="checkbox"
                                           class="form-check-input dm-head-checkbox"
                                           name="head_names[]"
                                           value="{{ $h }}"
                                           data-is-all="{{ $h === 'ALL' ? '1' : '0' }}"
                                           {{ $isHeadChecked ? 'checked' : '' }}>
                                    <span class="form-check-label small font-weight-bold {{ $h === 'ALL' ? 'text-primary' : 'text-dark' }}">
                                        {{ $h === 'ALL' ? 'ALL Fee Components' : $h }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-3 form-group mb-3">
                        <label class="font-weight-bold small">Category <span class="text-danger">*</span></label>
                        @php $selCat = old('adjustment_category', $editing->adjustment_category ?? 'custom_discount'); @endphp
                        <select name="adjustment_category" class="form-control" required>
                            <option value="custom_discount" {{ $selCat === 'custom_discount' ? 'selected' : '' }}>Custom Component Discount</option>
                            <option value="special_concession" {{ $selCat === 'special_concession' ? 'selected' : '' }}>Special Concession / Scholarship</option>
                            <option value="component_adjustment" {{ $selCat === 'component_adjustment' ? 'selected' : '' }}>Partial Component Adjustment</option>
                        </select>
                    </div>
                    <div class="col-md-3 form-group mb-3">
                        <label class="font-weight-bold small">Discount Type <span class="text-danger">*</span></label>
                        @php $selMode = old('calculation_mode', $editing->calculation_mode ?? 'percentage'); @endphp
                        <select name="calculation_mode" class="form-control" required>
                            <option value="percentage" {{ $selMode === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                            <option value="fixed" {{ $selMode === 'fixed' ? 'selected' : '' }}>Fixed Amount (₹)</option>
                        </select>
                    </div>
                    <div class="col-md-2 form-group mb-3">
                        <label class="font-weight-bold small">Value (% or ₹) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control" required
                               value="{{ old('discount_value', $editing->discount_value ?? '') }}"
                               placeholder="e.g. 25 or 2000">
                    </div>
                    <div class="col-md-2 form-group mb-3">
                        <label class="font-weight-bold small">Display Order</label>
                        <input type="number" min="0" name="display_order" class="form-control"
                               value="{{ old('display_order', $editing->display_order ?? 0) }}">
                    </div>
                    <div class="col-md-2 form-group mb-3 d-flex align-items-end">
                        <div class="form-check mb-2">
                            @php $isAct = old('is_active', $editing->is_active ?? 1); @endphp
                            <input type="checkbox" class="form-check-input" id="dm_is_active" name="is_active" value="1" {{ $isAct ? 'checked' : '' }}>
                            <label class="form-check-label font-weight-bold small" for="dm_is_active">Active</label>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-9 form-group mb-3">
                        <label class="font-weight-bold small">Description / Notes</label>
                        <input type="text" name="description" class="form-control"
                               value="{{ old('description', $editing->description ?? '') }}"
                               placeholder="Optional description visible to accounts staff">
                    </div>
                    <div class="col-md-3 form-group mb-3 d-flex align-items-end justify-content-end">
                        @if ($editing)
                            <a href="{{ route('discount-exemption-master') }}" class="btn btn-secondary me-2">Cancel</a>
                        @endif
                        <button type="submit" class="btn btn-primary w-100">
                            {{ $editing ? 'Update Discount Rule' : 'Save Discount Rule' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Configured Custom & Component Discounts Table --}}
    <div class="card mb-4" style="border: 1px solid #dbe2ea; border-top: 3px solid #0f766e; border-radius: 8px; background: #ffffff;">
        <div class="card-header py-3 px-4 d-flex justify-content-between align-items-center" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
            <div>
                <h5 class="mb-0 font-weight-bold text-dark">Configured Discounts &amp; Exemptions ({{ $masters->count() }})</h5>
                <small class="text-muted">Active items below appear automatically as checkboxes in Student Fees Master.</small>
            </div>
        </div>
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-bordered table-striped mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Order</th>
                            <th>Name / Code</th>
                            <th>Component</th>
                            <th>Term</th>
                            <th>Category</th>
                            <th>Value</th>
                            <th>Status</th>
                            <th style="width: 190px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($masters as $m)
                            <tr>
                                <td>{{ $m->display_order }}</td>
                                <td>
                                    <strong>{{ $m->name }}</strong>
                                    <div class="small text-muted">{{ $m->code }}</div>
                                    @if (!empty($m->description))
                                        <div class="small text-muted">{{ $m->description }}</div>
                                    @endif
                                </td>
                                <td>
                                    @foreach (array_filter(array_map('trim', explode(',', (string) $m->head_name))) as $hBadge)
                                        <span class="badge bg-info text-white me-1 mb-1">{{ $hBadge }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $m->term_str }}</td>
                                <td class="small">{{ \App\Services\Fees\StudentFeeAdjustmentService::CATEGORIES[$m->adjustment_category] ?? $m->adjustment_category }}</td>
                                <td class="font-weight-bold text-success">
                                    @if ($m->calculation_mode === 'percentage')
                                        {{ rtrim(rtrim((string) $m->discount_value, '0'), '.') }}%
                                    @else
                                        ₹{{ number_format((float) $m->discount_value, 2) }}
                                    @endif
                                </td>
                                <td>
                                    @if ($m->is_active)
                                        <span class="badge bg-success text-white">Active</span>
                                    @else
                                        <span class="badge bg-secondary text-white">Inactive</span>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('discount-exemption-master', ['edit_id' => $m->id]) }}" class="btn btn-sm btn-outline-primary me-1">Edit</a>
                                    <form method="POST" action="{{ route('discount-exemption-master.toggle', $m->id) }}" style="display:inline-block;">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $m->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                            {{ $m->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">
                                    No custom discounts configured yet. Use the form above to add component-wise discounts or concessions.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Built-in Predefined System Exemptions (Read-only Reference) --}}
    <div class="card" style="border: 1px solid #dbe2ea; border-radius: 8px; background: #ffffff;">
        <div class="card-header py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
            <h6 class="mb-0 font-weight-bold text-dark">Built-in Predefined System Exemptions (Active Core Rules)</h6>
            <small class="text-muted">These core exemptions remain built-in and untouched for Tuition Fees &amp; RTE students.</small>
        </div>
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Exemption Name</th>
                            <th>Applicable Component</th>
                            <th>Rate</th>
                            <th>Source</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($builtInDiscounts as $bi)
                            <tr>
                                <td><strong>{{ $bi['name'] }}</strong></td>
                                <td>{{ $bi['component'] }}</td>
                                <td class="font-weight-bold text-primary">{{ $bi['value'] }}</td>
                                <td class="small text-muted">{{ $bi['source'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var allCheckbox = document.querySelector('.dm-head-checkbox[data-is-all="1"]');
        var headCheckboxes = Array.prototype.slice.call(document.querySelectorAll('.dm-head-checkbox[data-is-all="0"]'));

        if (allCheckbox) {
            allCheckbox.addEventListener('change', function () {
                var checked = this.checked;
                headCheckboxes.forEach(function (cb) { cb.checked = checked; });
            });
        }
        headCheckboxes.forEach(function (cb) {
            cb.addEventListener('change', function () {
                if (allCheckbox) {
                    allCheckbox.checked = headCheckboxes.length > 0 && headCheckboxes.every(function (item) {
                        return item.checked;
                    });
                }
            });
        });
    });
</script>
@endsection
