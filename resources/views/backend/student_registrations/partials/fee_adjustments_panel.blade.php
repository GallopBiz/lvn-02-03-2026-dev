@php
    $adjStudentId = isset($each_inq->id) ? (int) $each_inq->id : (isset($generateDueChartStatus[0]->student_id) ? (int) $generateDueChartStatus[0]->student_id : 0);
    $adjSummary = $feeAdjustmentSummary ?? ($adjStudentId > 0 ? app(\App\Services\Fees\StudentFeeAdjustmentService::class)->getStudentAdjustmentSummary($adjStudentId, null, 'dynamic') : null);
@endphp

@if (!empty($adjSummary) && $adjStudentId > 0)
<div class="card mt-4" id="centralizedFeeAdjustmentCard" style="border: 1px solid #cbd5e1; border-top: 3px solid #0f766e; border-radius: 8px; background: #ffffff;">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
        <div>
            <h5 class="mb-0 font-weight-bold text-dark">
                Centralized Custom Discounts, Concessions &amp; Facility Adjustments
            </h5>
            <small class="text-muted">
                Applies component-wise concessions and Bus/Facility prorations without modifying existing predefined exemptions. Syncs automatically with Offline Challan, Online Portal, and Student Ledger.
            </small>
        </div>
        <span class="badge bg-info text-white px-2 py-1">Session: {{ $adjSummary['session_name'] ?? '' }}</span>
    </div>

    <div class="card-body p-4">
        {{-- KPI Summary Strip --}}
        <div class="row mb-4" id="adjKpiStrip">
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #f8fafc;">
                    <div class="small text-muted">Base Fee Total</div>
                    <div class="font-weight-bold text-dark" id="adjKpiBase">₹{{ number_format($adjSummary['totals']['total_base'], 2) }}</div>
                </div>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #f8fafc;">
                    <div class="small text-muted">Custom / Facility Adj.</div>
                    <div class="font-weight-bold text-primary" id="adjKpiDelta">
                        {{ $adjSummary['totals']['total_adjustment_delta'] >= 0 ? '+₹' : '-₹' }}{{ number_format(abs($adjSummary['totals']['total_adjustment_delta']), 2) }}
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #f0fdf4;">
                    <div class="small text-muted">Net Payable</div>
                    <div class="font-weight-bold text-success" id="adjKpiNet">₹{{ number_format($adjSummary['totals']['total_net'], 2) }}</div>
                </div>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #f8fafc;">
                    <div class="small text-muted">Paid So Far</div>
                    <div class="font-weight-bold text-dark" id="adjKpiPaid">₹{{ number_format($adjSummary['totals']['total_paid'], 2) }}</div>
                </div>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #fffbeb;">
                    <div class="small text-muted">Remaining Due</div>
                    <div class="font-weight-bold text-danger" id="adjKpiRemaining">₹{{ number_format($adjSummary['totals']['total_remaining'], 2) }}</div>
                </div>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <div class="p-2 border rounded" style="background: #fef2f2;">
                    <div class="small text-muted">Refundable Credit</div>
                    <div class="font-weight-bold text-warning" id="adjKpiRefundable">₹{{ number_format($adjSummary['totals']['total_refundable_credit'], 2) }}</div>
                </div>
            </div>
        </div>

        {{-- Add New Custom Discount / Facility Adjustment Form --}}
        <div class="border rounded p-3 mb-4" style="background: #f8fafc;">
            <h6 class="font-weight-bold text-dark mb-3">Add Custom Discount / Concession / Facility Proration</h6>
            <div id="adjFeedbackBox" style="display: none;"></div>

            <div class="row">
                <div class="col-md-3 form-group mb-2">
                    <label class="small font-weight-bold">Adjustment Category <span class="text-danger">*</span></label>
                    <select id="adj_category" class="form-control form-control-sm">
                        @foreach (\App\Services\Fees\StudentFeeAdjustmentService::CATEGORIES as $catKey => $catLabel)
                            <option value="{{ $catKey }}">{{ $catLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3 form-group mb-2">
                    <label class="small font-weight-bold">Fee Component <span class="text-danger">*</span></label>
                    <select id="adj_head_name" class="form-control form-control-sm">
                        @foreach ($adjSummary['available_heads'] as $headOpt)
                            <option value="{{ $headOpt }}">{{ $headOpt }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Term</label>
                    <select id="adj_term_str" class="form-control form-control-sm">
                        <option value="ALL">ALL Terms</option>
                        <option value="1st">1st</option>
                        <option value="2nd">2nd</option>
                        <option value="3rd">3rd</option>
                        <option value="4th">4th</option>
                    </select>
                </div>

                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Calculation Mode <span class="text-danger">*</span></label>
                    <select id="adj_mode" class="form-control form-control-sm">
                        @foreach (\App\Services\Fees\StudentFeeAdjustmentService::MODES as $modeKey => $modeLabel)
                            <option value="{{ $modeKey }}">{{ $modeLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2 form-group mb-2" id="adj_value_wrap">
                    <label class="small font-weight-bold" id="adj_value_label">Discount Amount (₹)</label>
                    <input type="number" step="0.01" min="0" id="adj_input_value" class="form-control form-control-sm" placeholder="e.g. 2000">
                </div>
            </div>

            {{-- Facility Proration Controls (shown for prorated_period or facility_join/discontinuation) --}}
            <div class="row mt-2 p-2 rounded border" id="adj_proration_box" style="display: none; background: #ffffff;">
                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Annual Base Fee (₹)</label>
                    <input type="number" step="0.01" min="0" id="adj_base_amount" class="form-control form-control-sm" placeholder="e.g. 18000">
                </div>
                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Facility Start Date</label>
                    <input type="date" id="adj_start_date" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Facility End Date</label>
                    <input type="date" id="adj_end_date" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Total Months</label>
                    <input type="number" step="1" min="1" max="12" id="adj_total_units" class="form-control form-control-sm" value="12">
                </div>
                <div class="col-md-2 form-group mb-2">
                    <label class="small font-weight-bold">Billable Months</label>
                    <input type="number" step="0.5" min="0" max="12" id="adj_billable_units" class="form-control form-control-sm" placeholder="Auto">
                </div>
                <div class="col-md-2 form-group mb-2 d-flex align-items-end">
                    <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="previewFacilityProration()">Calculate Proration</button>
                </div>
                <div class="col-md-12">
                    <small id="adj_proration_preview_text" class="text-info font-weight-bold"></small>
                </div>
            </div>

            <div class="row mt-2">
                <div class="col-md-3 form-group mb-2">
                    <label class="small font-weight-bold">Approval / Reference Code</label>
                    <input type="text" id="adj_reference_code" class="form-control form-control-sm" placeholder="e.g. PRIN/2026/18 (Optional)">
                </div>
                <div class="col-md-7 form-group mb-2">
                    <label class="small font-weight-bold">Reason / Remarks <span class="text-danger">*</span></label>
                    <input type="text" id="adj_reason" class="form-control form-control-sm" placeholder="e.g. Discontinued bus from Dec 1 / Special scholarship on Lunch fees">
                </div>
                <div class="col-md-2 form-group mb-2 d-flex align-items-end">
                    <button type="button" class="btn btn-sm btn-success w-100" id="adjSubmitBtn" onclick="submitCentralFeeAdjustment()">
                        Apply Adjustment
                    </button>
                </div>
            </div>
        </div>

        {{-- Component-Wise Net Fee Breakdown --}}
        <h6 class="font-weight-bold text-dark mb-2">Component-Wise Net Fee Summary (After Custom &amp; Facility Adjustments)</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered table-striped mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Fee Component</th>
                        <th>Term</th>
                        <th>Due Date</th>
                        <th class="text-end">Base Fee</th>
                        <th class="text-end">Custom / Facility Adj.</th>
                        <th class="text-end">Net Payable</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Remaining Due</th>
                        <th>Applied Adjustments</th>
                    </tr>
                </thead>
                <tbody id="adjComponentRowsTbody">
                    @forelse ($adjSummary['rows'] as $row)
                        <tr>
                            <td><strong>{{ $row['head_name'] }}</strong></td>
                            <td>{{ $row['term_str'] }}</td>
                            <td>{{ $row['due_date'] }}</td>
                            <td class="text-end">₹{{ number_format($row['base_fee'], 2) }}</td>
                            <td class="text-end {{ $row['adjustment_delta'] < 0 ? 'text-success font-weight-bold' : ($row['adjustment_delta'] > 0 ? 'text-primary font-weight-bold' : '') }}">
                                @if ($row['adjustment_delta'] != 0)
                                    {{ $row['adjustment_delta'] >= 0 ? '+₹' : '-₹' }}{{ number_format(abs($row['adjustment_delta']), 2) }}
                                @else
                                    ₹0.00
                                @endif
                            </td>
                            <td class="text-end font-weight-bold">₹{{ number_format($row['net_fee'], 2) }}</td>
                            <td class="text-end">₹{{ number_format($row['paid_amount'], 2) }}</td>
                            <td class="text-end font-weight-bold {{ $row['remaining_due'] > 0 ? 'text-danger' : 'text-success' }}">
                                ₹{{ number_format($row['remaining_due'], 2) }}
                                @if ($row['refundable_credit'] > 0)
                                    <div class="small text-warning">Credit: ₹{{ number_format($row['refundable_credit'], 2) }}</div>
                                @endif
                            </td>
                            <td class="small text-muted">
                                {{ !empty($row['notes']) ? implode(' | ', $row['notes']) : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted">No fee schedule generated yet for this student.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Active & Historical Adjustments + Audit Log --}}
        <h6 class="font-weight-bold text-dark mb-2">Discount &amp; Facility Adjustment History</h6>
        <div class="table-responsive mb-3">
            <table class="table table-sm table-bordered mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Date</th>
                        <th>Component</th>
                        <th>Term</th>
                        <th>Category / Mode</th>
                        <th class="text-end">Effect (₹)</th>
                        <th>Reason &amp; Ref</th>
                        <th>Applied By</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="adjHistoryTbody">
                    @forelse ($adjSummary['adjustments'] as $adj)
                        <tr>
                            <td class="small">{{ $adj->created_at ? \Carbon\Carbon::parse($adj->created_at)->format('d-M-Y h:i A') : '-' }}</td>
                            <td><strong>{{ $adj->head_name }}</strong></td>
                            <td>{{ $adj->term_str }}</td>
                            <td class="small">
                                {{ \App\Services\Fees\StudentFeeAdjustmentService::CATEGORIES[$adj->adjustment_category] ?? $adj->adjustment_category }}
                                <div class="text-muted">
                                    {{ \App\Services\Fees\StudentFeeAdjustmentService::MODES[$adj->calculation_mode] ?? $adj->calculation_mode }}
                                    @if ($adj->calculation_mode === 'percentage')
                                        ({{ rtrim(rtrim((string) $adj->input_value, '0'), '.') }}%)
                                    @elseif ($adj->calculation_mode === 'prorated_period')
                                        ({{ rtrim(rtrim((string) $adj->billable_units, '0'), '.') }}/{{ rtrim(rtrim((string) $adj->total_units, '0'), '.') }} mo)
                                    @endif
                                </div>
                            </td>
                            <td class="text-end font-weight-bold {{ $adj->computed_adjustment_amount < 0 ? 'text-success' : 'text-primary' }}">
                                {{ $adj->computed_adjustment_amount >= 0 ? '+₹' : '-₹' }}{{ number_format(abs($adj->computed_adjustment_amount), 2) }}
                            </td>
                            <td class="small">
                                {{ $adj->reason }}
                                @if (!empty($adj->reference_code))
                                    <div class="text-muted">Ref: {{ $adj->reference_code }}</div>
                                @endif
                            </td>
                            <td class="small">{{ $adj->created_by_name ?: 'Admin' }}</td>
                            <td>
                                @if ($adj->status === 'active')
                                    <span class="badge bg-success text-white">Active</span>
                                @elseif ($adj->status === 'superseded')
                                    <span class="badge bg-secondary text-white">Superseded</span>
                                @else
                                    <span class="badge bg-danger text-white">Revoked</span>
                                    @if (!empty($adj->revoked_by_name))
                                        <div class="small text-muted">by {{ $adj->revoked_by_name }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if ($adj->status === 'active')
                                    @if (!empty($adj->is_paid_locked))
                                        <span class="badge bg-info text-white" title="Locked because fees for covered installment(s) have already been paid">Locked (Paid)</span>
                                    @elseif (!empty($adj->has_partial_paid_slots))
                                        <button type="button" class="btn btn-sm btn-outline-warning text-dark" title="Paid terms will stay locked; only unpaid terms will be revoked" onclick="revokeCentralFeeAdjustment({{ $adj->id }})">
                                            Revoke Unpaid
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="revokeCentralFeeAdjustment({{ $adj->id }})">
                                            Revoke
                                        </button>
                                    @endif
                                @else
                                    <span class="small text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted">No custom discounts or facility adjustments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <details class="mt-2">
            <summary class="small font-weight-bold text-primary" style="cursor: pointer;">View Immutable Audit Trail (<span id="adjAuditLogCount">{{ count($adjSummary['logs']) }}</span> entries)</summary>
            <div class="table-responsive mt-2">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Timestamp</th>
                            <th>Action</th>
                            <th>Adjustment ID</th>
                            <th>Performed By</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody id="adjAuditLogTbody">
                        @forelse ($adjSummary['logs'] as $log)
                            <tr>
                                <td class="small">{{ $log->created_at ? \Carbon\Carbon::parse($log->created_at)->format('d-M-Y h:i A') : '-' }}</td>
                                <td><span class="badge bg-light text-dark border">{{ strtoupper($log->action) }}</span></td>
                                <td class="small">#{{ $log->adjustment_id }}</td>
                                <td class="small">{{ $log->acted_by_name ?: 'Admin' }}</td>
                                <td class="small">{{ $log->remarks }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted small">No audit history yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>

<script>
    (function () {
        var adjStudentId = {{ $adjStudentId }};
        var adjSessionName = @json($adjSummary['session_name'] ?? '');
        var adjHeadDefaults = @json($adjSummary['class_head_defaults'] ?? []);
        var adjCategories = @json(\App\Services\Fees\StudentFeeAdjustmentService::CATEGORIES);
        var adjModes = @json(\App\Services\Fees\StudentFeeAdjustmentService::MODES);

        function adjEscape(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function adjMoney(val) {
            return '₹' + Number(val || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function adjSignedMoney(val) {
            var n = Number(val || 0);
            return (n >= 0 ? '+₹' : '-₹') + Math.abs(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function syncAdjustmentFormVisibility() {
            var cat = document.getElementById('adj_category').value;
            var modeEl = document.getElementById('adj_mode');
            var head = document.getElementById('adj_head_name').value;

            if (cat === 'facility_join' || cat === 'facility_discontinuation') {
                if (modeEl.value !== 'prorated_period' && modeEl.value !== 'fixed') {
                    modeEl.value = 'prorated_period';
                }
            }

            var mode = modeEl.value;
            var isProrated = (mode === 'prorated_period');
            document.getElementById('adj_proration_box').style.display = isProrated ? 'flex' : 'none';
            document.getElementById('adj_value_wrap').style.display = isProrated ? 'none' : 'block';

            if (mode === 'percentage') {
                document.getElementById('adj_value_label').textContent = 'Discount Rate (%)';
                document.getElementById('adj_input_value').placeholder = 'e.g. 25';
            } else {
                document.getElementById('adj_value_label').textContent = (cat === 'facility_join') ? 'Charge Amount (₹)' : 'Discount Amount (₹)';
                document.getElementById('adj_input_value').placeholder = 'e.g. 2000';
            }

            var baseInput = document.getElementById('adj_base_amount');
            if (isProrated && (!baseInput.value || Number(baseInput.value) === 0)) {
                if (adjHeadDefaults[head]) {
                    baseInput.value = adjHeadDefaults[head];
                }
            }
        }

        document.getElementById('adj_category').addEventListener('change', syncAdjustmentFormVisibility);
        document.getElementById('adj_mode').addEventListener('change', syncAdjustmentFormVisibility);
        document.getElementById('adj_head_name').addEventListener('change', function () {
            var head = this.value;
            if (adjHeadDefaults[head]) {
                document.getElementById('adj_base_amount').value = adjHeadDefaults[head];
            }
            syncAdjustmentFormVisibility();
        });
        syncAdjustmentFormVisibility();

        window.previewFacilityProration = function () {
            var baseAmt = document.getElementById('adj_base_amount').value || 0;
            var startDt = document.getElementById('adj_start_date').value;
            var endDt = document.getElementById('adj_end_date').value;
            var totalUnits = document.getElementById('adj_total_units').value || 12;
            var billableUnits = document.getElementById('adj_billable_units').value;
            var previewEl = document.getElementById('adj_proration_preview_text');

            fetch('{{ route("student-fee-adjustments.preview-proration") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    base_amount: baseAmt,
                    facility_start_date: startDt || null,
                    facility_end_date: endDt || null,
                    target_session: adjSessionName,
                    total_units: totalUnits,
                    billable_units: billableUnits !== '' ? billableUnits : null
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success || !data.preview) {
                    previewEl.textContent = 'Unable to calculate proration.';
                    return;
                }
                var p = data.preview;
                if (billableUnits === '') {
                    document.getElementById('adj_billable_units').value = p.billable_units;
                }
                previewEl.textContent = 'Active Period: ' + p.effective_start + ' to ' + p.effective_end
                    + ' | Billable: ' + p.billable_units + ' / ' + p.total_units + ' months'
                    + ' | Payable Charge: ' + adjMoney(p.prorated_payable)
                    + ' | Waived / Adjusted: ' + adjMoney(p.waived_amount);
            });
        };

        function renderAdjustmentSummary(summary) {
            if (!summary) return;
            var t = summary.totals || {};
            document.getElementById('adjKpiBase').textContent = adjMoney(t.total_base);
            document.getElementById('adjKpiDelta').textContent = adjSignedMoney(t.total_adjustment_delta);
            document.getElementById('adjKpiNet').textContent = adjMoney(t.total_net);
            document.getElementById('adjKpiPaid').textContent = adjMoney(t.total_paid);
            document.getElementById('adjKpiRemaining').textContent = adjMoney(t.total_remaining);
            document.getElementById('adjKpiRefundable').textContent = adjMoney(t.total_refundable_credit);

            var compBody = document.getElementById('adjComponentRowsTbody');
            var rowsHtml = '';
            (summary.rows || []).forEach(function (r) {
                var deltaClass = r.adjustment_delta < 0 ? 'text-success font-weight-bold' : (r.adjustment_delta > 0 ? 'text-primary font-weight-bold' : '');
                var deltaText = r.adjustment_delta !== 0 ? adjSignedMoney(r.adjustment_delta) : '₹0.00';
                var remClass = r.remaining_due > 0 ? 'text-danger' : 'text-success';
                var remExtra = r.refundable_credit > 0 ? '<div class="small text-warning">Credit: ' + adjMoney(r.refundable_credit) + '</div>' : '';
                var notesText = (r.notes && r.notes.length) ? r.notes.join(' | ') : '-';
                rowsHtml += '<tr>'
                    + '<td><strong>' + adjEscape(r.head_name) + '</strong></td>'
                    + '<td>' + adjEscape(r.term_str) + '</td>'
                    + '<td>' + adjEscape(r.due_date || '') + '</td>'
                    + '<td class="text-end">' + adjMoney(r.base_fee) + '</td>'
                    + '<td class="text-end ' + deltaClass + '">' + deltaText + '</td>'
                    + '<td class="text-end font-weight-bold">' + adjMoney(r.net_fee) + '</td>'
                    + '<td class="text-end">' + adjMoney(r.paid_amount) + '</td>'
                    + '<td class="text-end font-weight-bold ' + remClass + '">' + adjMoney(r.remaining_due) + remExtra + '</td>'
                    + '<td class="small text-muted">' + adjEscape(notesText) + '</td>'
                    + '</tr>';
            });
            compBody.innerHTML = rowsHtml || '<tr><td colspan="9" class="text-center text-muted">No fee schedule generated yet.</td></tr>';

            var histBody = document.getElementById('adjHistoryTbody');
            var histHtml = '';
            (summary.adjustments || []).forEach(function (a) {
                var badge = a.status === 'active'
                    ? '<span class="badge bg-success text-white">Active</span>'
                    : (a.status === 'superseded'
                        ? '<span class="badge bg-secondary text-white">Superseded</span>'
                        : '<span class="badge bg-danger text-white">Revoked</span>');
                var actionBtn = '<span class="small text-muted">-</span>';
                if (a.status === 'active') {
                    if (a.is_paid_locked) {
                        actionBtn = '<span class="badge bg-info text-white" title="Locked because fees for covered installment(s) have already been paid">Locked (Paid)</span>';
                    } else if (a.has_partial_paid_slots) {
                        actionBtn = '<button type="button" class="btn btn-sm btn-outline-warning text-dark" title="Paid terms will stay locked; only unpaid terms will be revoked" onclick="revokeCentralFeeAdjustment(' + a.id + ')">Revoke Unpaid</button>';
                    } else {
                        actionBtn = '<button type="button" class="btn btn-sm btn-outline-danger" onclick="revokeCentralFeeAdjustment(' + a.id + ')">Revoke</button>';
                    }
                }
                var deltaClass = Number(a.computed_adjustment_amount) < 0 ? 'text-success' : 'text-primary';
                histHtml += '<tr>'
                    + '<td class="small">' + adjEscape(a.created_at || '-') + '</td>'
                    + '<td><strong>' + adjEscape(a.head_name) + '</strong></td>'
                    + '<td>' + adjEscape(a.term_str) + '</td>'
                    + '<td class="small">' + adjEscape(adjCategories[a.adjustment_category] || a.adjustment_category) + '<div class="text-muted">' + adjEscape(adjModes[a.calculation_mode] || a.calculation_mode) + '</div></td>'
                    + '<td class="text-end font-weight-bold ' + deltaClass + '">' + adjSignedMoney(a.computed_adjustment_amount) + '</td>'
                    + '<td class="small">' + adjEscape(a.reason) + (a.reference_code ? '<div class="text-muted">Ref: ' + adjEscape(a.reference_code) + '</div>' : '') + '</td>'
                    + '<td class="small">' + adjEscape(a.created_by_name || 'Admin') + '</td>'
                    + '<td>' + badge + '</td>'
                    + '<td>' + actionBtn + '</td>'
                    + '</tr>';
            });
            histBody.innerHTML = histHtml || '<tr><td colspan="9" class="text-center text-muted">No custom discounts or facility adjustments recorded yet.</td></tr>';

            var logBody = document.getElementById('adjAuditLogTbody');
            var logHtml = '';
            (summary.logs || []).forEach(function (l) {
                logHtml += '<tr>'
                    + '<td class="small">' + adjEscape(l.created_at || '-') + '</td>'
                    + '<td><span class="badge bg-light text-dark border">' + adjEscape(String(l.action || '').toUpperCase()) + '</span></td>'
                    + '<td class="small">#' + adjEscape(l.adjustment_id) + '</td>'
                    + '<td class="small">' + adjEscape(l.acted_by_name || 'Admin') + '</td>'
                    + '<td class="small">' + adjEscape(l.remarks || '') + '</td>'
                    + '</tr>';
            });
            logBody.innerHTML = logHtml || '<tr><td colspan="5" class="text-center text-muted small">No audit history yet.</td></tr>';
            var logCountEl = document.getElementById('adjAuditLogCount');
            if (logCountEl) {
                logCountEl.textContent = (summary.logs || []).length;
            }
        }

        window.submitCentralFeeAdjustment = function () {
            var fb = document.getElementById('adjFeedbackBox');
            var btn = document.getElementById('adjSubmitBtn');
            var mode = document.getElementById('adj_mode').value;
            var payload = {
                adjustment_category: document.getElementById('adj_category').value,
                head_name: document.getElementById('adj_head_name').value,
                term_str: document.getElementById('adj_term_str').value,
                calculation_mode: mode,
                input_value: mode === 'prorated_period' ? null : (document.getElementById('adj_input_value').value || 0),
                base_amount: document.getElementById('adj_base_amount').value || null,
                facility_start_date: document.getElementById('adj_start_date').value || null,
                facility_end_date: document.getElementById('adj_end_date').value || null,
                total_units: document.getElementById('adj_total_units').value || 12,
                billable_units: document.getElementById('adj_billable_units').value !== '' ? document.getElementById('adj_billable_units').value : null,
                target_session: adjSessionName,
                reference_code: document.getElementById('adj_reference_code').value,
                reason: document.getElementById('adj_reason').value
            };

            btn.disabled = true;
            btn.textContent = 'Saving...';
            fb.style.display = 'none';

            fetch('{{ url("student-fee-adjustments") }}/' + adjStudentId, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(function (resp) {
                return resp.json().then(function (d) { return { ok: resp.ok, data: d }; });
            })
            .then(function (res) {
                if (!res.ok || !res.data.success) {
                    var msg = (res.data && res.data.message) ? res.data.message : 'Unable to save fee adjustment.';
                    fb.style.display = 'block';
                    fb.innerHTML = '<div class="alert alert-danger py-2 px-3 small mb-2">' + adjEscape(msg) + '</div>';
                    return;
                }
                fb.style.display = 'block';
                fb.innerHTML = '<div class="alert alert-success py-2 px-3 small mb-2">' + adjEscape(res.data.message) + '</div>';
                document.getElementById('adj_reason').value = '';
                document.getElementById('adj_reference_code').value = '';
                renderAdjustmentSummary(res.data.summary);
            })
            .catch(function () {
                fb.style.display = 'block';
                fb.innerHTML = '<div class="alert alert-danger py-2 px-3 small mb-2">Network error while saving adjustment.</div>';
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = 'Apply Adjustment';
            });
        };

        window.revokeCentralFeeAdjustment = function (adjustmentId) {
            var reason = window.prompt('Enter reason for revoking this adjustment:', 'Revoked by administrator');
            if (reason === null) return;

            var fb = document.getElementById('adjFeedbackBox');
            fetch('{{ url("student-fee-adjustments") }}/' + adjustmentId + '/revoke', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ reason: reason })
            })
            .then(function (resp) {
                return resp.json().then(function (d) { return { ok: resp.ok, data: d }; });
            })
            .then(function (res) {
                if (!res.ok || !res.data.success) {
                    fb.style.display = 'block';
                    fb.innerHTML = '<div class="alert alert-danger py-2 px-3 small mb-2">' + adjEscape((res.data && res.data.message) || 'Failed to revoke adjustment.') + '</div>';
                    return;
                }
                fb.style.display = 'block';
                fb.innerHTML = '<div class="alert alert-info py-2 px-3 small mb-2">' + adjEscape(res.data.message) + '</div>';
                renderAdjustmentSummary(res.data.summary);
            });
        };
    })();
</script>
@endif
