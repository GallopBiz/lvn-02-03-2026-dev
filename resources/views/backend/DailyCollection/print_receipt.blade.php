<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"/>
    <title>Fee Receipt #{{ $receipt->id }} - LVN School</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 20px 14px 40px;
            background-color: #f1f5f9;
            color: #0f172a;
            font-size: 13.5px;
            line-height: 1.45;
            -webkit-font-smoothing: antialiased;
        }

        .page-shell {
            max-width: 800px;
            margin: 0 auto;
        }

        /* Top Action Toolbar (screen only) */
        .toolbar-card {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 16px;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        }

        .toolbar-title {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-action {
            height: 36px;
            padding: 0 14px;
            font-size: 13px;
            font-weight: 600;
            font-family: inherit;
            border-radius: 7px;
            border: 1px solid transparent;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
            white-space: nowrap;
        }

        .btn-print { background-color: #0f172a; color: #ffffff; }
        .btn-print:hover { background-color: #1e293b; }
        .btn-pdf { background-color: #059669; color: #ffffff; }
        .btn-pdf:hover { background-color: #047857; }
        .btn-back { background-color: #ffffff; color: #334155; border-color: #cbd5e1; }
        .btn-back:hover { background-color: #f8fafc; color: #0f172a; }

        /* Receipt Paper */
        .receipt-card {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
        }

        .receipt-accent-bar {
            height: 4px;
            background: linear-gradient(90deg, #0f172a 0%, #1e40af 55%, #059669 100%);
        }

        .receipt-body {
            padding: 24px 28px;
        }

        .receipt-header {
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 16px;
        }

        .receipt-logo-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            padding-bottom: 10px;
        }

        .school-logo {
            max-height: 76px;
            max-width: 100%;
            height: auto;
            width: auto;
            object-fit: contain;
        }

        .school-contact-line {
            text-align: center;
            font-size: 11px;
            color: #475569;
            margin-bottom: 10px;
        }

        .receipt-meta-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
            flex-wrap: wrap;
        }

        .receipt-meta-small {
            font-size: 12.5px;
            color: #475569;
            line-height: 1.55;
        }

        .receipt-meta-small strong {
            color: #0f172a;
        }

        .paid-stamp {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background-color: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 5px 12px;
            border-radius: 6px;
            margin-left: auto;
            white-space: nowrap;
        }

        /* Info Panels */
        .info-panels {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 16px;
        }

        .info-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 14px;
        }

        .info-box-title {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            padding-bottom: 6px;
            margin-bottom: 8px;
            border-bottom: 1px solid #e2e8f0;
        }

        .kv-list {
            display: grid;
            gap: 5px;
        }

        .kv-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 10px;
            font-size: 12.5px;
        }

        .kv-key {
            color: #64748b;
            font-weight: 500;
            flex-shrink: 0;
        }

        .kv-val {
            color: #0f172a;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11.5px;
        }

        /* Items Table */
        .table-wrapper {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            overflow-x: auto;
            margin-bottom: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }

        thead th {
            background-color: #f8fafc;
            padding: 9px 12px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            white-space: nowrap;
        }

        tbody td {
            padding: 9px 12px;
            font-size: 13px;
            color: #1e293b;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tfoot td {
            background-color: #f8fafc;
            padding: 10px 12px;
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            border-top: 1px solid #cbd5e1;
        }

        .num-col {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .center-col {
            text-align: center !important;
        }

        .term-chip {
            display: inline-block;
            background-color: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #334155;
            padding: 1px 7px;
            border-radius: 5px;
            font-size: 11.5px;
            font-weight: 600;
        }

        .words-box {
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 10px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .words-text {
            font-size: 12.5px;
            color: #065f46;
        }

        .total-pill {
            font-size: 16px;
            font-weight: 700;
            color: #047857;
            font-variant-numeric: tabular-nums;
        }

        .signature-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            margin-top: 28px;
            padding-top: 12px;
            border-top: 1px dashed #cbd5e1;
        }

        .receipt-note {
            font-size: 11.5px;
            color: #64748b;
        }

        .sign-box {
            text-align: center;
            min-width: 170px;
            font-size: 12px;
            color: #334155;
        }

        .sign-line {
            border-top: 1px solid #94a3b8;
            margin-bottom: 4px;
        }

        @media (max-width: 640px) {
            .receipt-body { padding: 16px 14px; }
            .info-panels { grid-template-columns: 1fr; }
            .toolbar-actions { width: 100%; }
            .btn-action { flex: 1 1 auto; }
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm;
            }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .page-shell {
                max-width: 100% !important;
            }
            .receipt-card {
                border: 1px solid #cbd5e1 !important;
                box-shadow: none !important;
                border-radius: 6px !important;
                break-inside: avoid;
            }
            .receipt-body {
                padding: 18px 20px !important;
            }
            .info-panels {
                grid-template-columns: 1fr 1fr !important;
                gap: 12px !important;
            }
            .receipt-meta-bar {
                flex-wrap: nowrap !important;
            }
            .table-wrapper {
                overflow: visible !important;
            }
        }
    </style>
</head>
<body>
    <div class="page-shell">
        <div class="toolbar-card no-print">
            <div class="toolbar-title">
                <i class="fa fa-receipt text-primary"></i>
                Fee Receipt Voucher #{{ $receipt->id }} ({{ $receipt->session_label }})
            </div>
            <div class="toolbar-actions">
                <button type="button" class="btn-action btn-print" onclick="window.print()">
                    <i class="fa fa-print"></i> Print Receipt
                </button>
                <button type="button" class="btn-action btn-pdf" id="btnDownloadPdf" onclick="downloadReceiptPdf()">
                    <i class="fa fa-download"></i> Download PDF
                </button>
                <a href="{{ route('backend.dailycollection.index', ['session' => $receipt->session_db]) }}" class="btn-action btn-back">
                    <i class="fa fa-arrow-left"></i> Back to Collection Report
                </a>
            </div>
        </div>

        <div id="pdfContent" class="receipt-card">
            <div class="receipt-accent-bar"></div>
            <div class="receipt-body">
                <div class="receipt-header">
                    <div class="receipt-logo-wrap">
                        <img src="{{ asset('assets/backend/images/LVN-logo.png') }}" alt="LVN Logo" class="school-logo" />
                    </div>
                    <div class="school-contact-line">
                        Kesar Bagh Road, Lokmanya Nagar, Indore (M.P.) &bull; Ph: 0731-2360169 &bull; C.B.S.E. Affiliation No. 1030429
                    </div>
                    <div class="receipt-meta-bar">
                        <div class="receipt-meta-small">
                            <div>Voucher / Receipt No.: <strong>#{{ $receipt->id }}</strong> &nbsp;|&nbsp; Session: <strong>{{ $receipt->session_label }}</strong></div>
                            <div>Payment Date: <strong>{{ $receipt->payment_date_display }}</strong></div>
                        </div>
                        <span class="paid-stamp"><i class="fa fa-check-circle"></i> Paid &amp; Verified</span>
                    </div>
                </div>

                <div class="info-panels">
                    <div class="info-box">
                        <div class="info-box-title">Student Information</div>
                        <div class="kv-list">
                            <div class="kv-row">
                                <span class="kv-key">Student Name</span>
                                <span class="kv-val">{{ $receipt->student_name }}</span>
                            </div>
                            <div class="kv-row">
                                <span class="kv-key">Scholar No.</span>
                                <span class="kv-val">{{ $receipt->scholar_no }}</span>
                            </div>
                            <div class="kv-row">
                                <span class="kv-key">Class &amp; Section</span>
                                <span class="kv-val">{{ $receipt->class_section_display }}</span>
                            </div>
                            <div class="kv-row">
                                <span class="kv-key">Father's Name</span>
                                <span class="kv-val">{{ $receipt->father_name }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="info-box">
                        <div class="info-box-title">Payment &amp; Reference Details</div>
                        <div class="kv-list">
                            <div class="kv-row">
                                <span class="kv-key">Payment Mode</span>
                                <span class="kv-val">{{ $receipt->payment_mode_display }}</span>
                            </div>
                            @if(!empty($receipt->transaction_id))
                            <div class="kv-row">
                                <span class="kv-key">Transaction ID</span>
                                <span class="kv-val mono">{{ $receipt->transaction_id }}</span>
                            </div>
                            @endif
                            @if(!empty($receipt->gateway_payment_id))
                            <div class="kv-row">
                                <span class="kv-key">Razorpay Pay ID</span>
                                <span class="kv-val mono">{{ $receipt->gateway_payment_id }}</span>
                            </div>
                            @endif
                            @if($receipt->old_advance_received > 0)
                            <div class="kv-row">
                                <span class="kv-key">Prev. Advance Adjusted</span>
                                <span class="kv-val">&#8377;{{ number_format($receipt->old_advance_received, 2) }}</span>
                            </div>
                            @endif
                            @if(!empty($receipt->remarks))
                            <div class="kv-row">
                                <span class="kv-key">Remarks</span>
                                <span class="kv-val">{{ $receipt->remarks }}</span>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th class="center-col" style="width: 44px;">#</th>
                                <th>Fee Head</th>
                                <th class="center-col">Term</th>
                                <th class="num-col">Due Amount</th>
                                <th class="num-col">Amount Received</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($receipt->items as $idx => $item)
                            <tr>
                                <td class="center-col">{{ $idx + 1 }}</td>
                                <td><strong>{{ $item['head_name'] }}</strong></td>
                                <td class="center-col"><span class="term-chip">{{ $item['term'] }}</span></td>
                                <td class="num-col">&#8377;{{ number_format((float) $item['due_amount'], 2) }}</td>
                                <td class="num-col" style="font-weight: 600; color: #047857;">&#8377;{{ number_format((float) $item['paid_amount'], 2) }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="center-col">No fee head breakdown recorded.</td>
                            </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">Total Amount Received</td>
                                <td class="num-col">&#8377;{{ number_format($receipt->due_total, 2) }}</td>
                                <td class="num-col" style="color: #047857;">&#8377;{{ number_format($receipt->amount_received, 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="words-box">
                    <div class="words-text">
                        <strong>Amount in Words:</strong> {{ $amountInWords }}
                    </div>
                    <div class="total-pill">
                        &#8377;{{ number_format($receipt->amount_received, 2) }}
                    </div>
                </div>

                <div class="signature-row">
                    <div class="receipt-note">
                        <em>* Computer-generated fee receipt &bull; Printed {{ now()->format('d M Y, h:i A') }}</em>
                    </div>
                    <div class="sign-box">
                        <div class="sign-line"></div>
                        <strong>Authorized Signatory</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.9.2/html2pdf.bundle.min.js"></script>
    <script>
        function downloadReceiptPdf() {
            const element = document.getElementById('pdfContent');
            const btn = document.getElementById('btnDownloadPdf');
            const originalHtml = btn ? btn.innerHTML : '';

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Generating...';
            }

            const opt = {
                margin: 0.35,
                filename: 'LVN_Voucher_{{ $receipt->id }}_{{ preg_replace("/[^A-Za-z0-9_-]/", "", $receipt->scholar_no) }}.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', windowWidth: 820 },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' }
            };

            html2pdf().set(opt).from(element).save().then(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }).catch(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            });
        }
    </script>
</body>
</html>
