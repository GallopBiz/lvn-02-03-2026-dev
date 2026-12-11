<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bus Maintenance Report ({{ $printMode === 'group_wise' ? 'Group Wise' : 'Date Wise' }})</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #1f2937;
            margin: 0;
            padding: 20px;
            background: #f8fafc;
        }
        .report-sheet {
            max-width: 1000px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #d1d5db;
            padding: 24px;
            border-radius: 6px;
        }
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 4px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary { background: #4f46e5; color: #fff; }
        .btn-secondary { background: #e5e7eb; color: #111827; border-color: #d1d5db; }
        .btn-outline { background: #fff; color: #374151; border-color: #9ca3af; }
        .header {
            text-align: center;
            border-bottom: 2px solid #111827;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .header h1 {
            margin: 0;
            font-size: 20px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .header .subtitle {
            margin-top: 4px;
            font-size: 14px;
            font-weight: 700;
            color: #374151;
        }
        .meta-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            background: #f3f4f6;
            padding: 8px 12px;
            border-radius: 4px;
            margin-bottom: 16px;
        }
        .section-title {
            background: #eef2ff;
            border-left: 4px solid #4f46e5;
            padding: 7px 10px;
            font-size: 13px;
            font-weight: 700;
            margin: 18px 0 8px;
            display: flex;
            justify-content: space-between;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            margin-bottom: 10px;
        }
        th, td {
            border: 1px solid #d1d5db;
            padding: 7px 8px;
            text-align: left;
            vertical-align: top;
        }
        thead th {
            background: #f3f4f6;
            font-weight: 700;
            color: #111827;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .subtotal-row td {
            background: #f9fafb;
            font-weight: 700;
        }
        .grand-total-box {
            margin-top: 16px;
            border-top: 2px solid #111827;
            border-bottom: 2px solid #111827;
            padding: 10px 12px;
            display: flex;
            justify-content: space-between;
            font-size: 15px;
            font-weight: 700;
            background: #ecfdf5;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .report-sheet { border: none; padding: 0; max-width: none; }
            .no-print { display: none !important; }
            .section-title, thead th, .grand-total-box {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="report-sheet">
        <div class="toolbar no-print">
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="{{ route('transport.bus.maintenance.form', array_filter(['search' => $filters['search'] ?? '', 'date_from' => $filters['date_from'] ?? '', 'date_to' => $filters['date_to'] ?? '', 'group_id' => $filters['group_id'] ?? '', 'per_page' => $filters['per_page'] ?? ''])) }}" class="btn btn-secondary">Back</a>
                <a href="{{ route('transport.bus.maintenance.print', array_merge($filters, ['print_mode' => 'date_wise'])) }}" class="btn {{ $printMode === 'date_wise' ? 'btn-primary' : 'btn-outline' }}">Date Wise View</a>
                <a href="{{ route('transport.bus.maintenance.print', array_merge($filters, ['print_mode' => 'group_wise'])) }}" class="btn {{ $printMode === 'group_wise' ? 'btn-primary' : 'btn-outline' }}">Group Wise View</a>
            </div>
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Report</button>
        </div>

        <header class="header">
            <h1>Bus Maintenance Report</h1>
            <div class="subtitle">
                {{ $printMode === 'group_wise' ? 'Group-Wise Maintenance Records & Subtotals' : 'Date-Wise Maintenance Records & Subtotals' }}
            </div>
        </header>

        <div class="meta-bar">
            <div>
                <strong>Date Range:</strong>
                @if(!empty($filters['date_from']) || !empty($filters['date_to']))
                    {{ !empty($filters['date_from']) ? \Carbon\Carbon::parse($filters['date_from'])->format('d-m-Y') : 'Start' }}
                    to
                    {{ !empty($filters['date_to']) ? \Carbon\Carbon::parse($filters['date_to'])->format('d-m-Y') : 'Till Date' }}
                @else
                    All Dates
                @endif
                &nbsp;|&nbsp;
                <strong>Group:</strong> {{ $selectedGroupName ?: 'All Groups' }}
                @if(!empty($filters['search']))
                    &nbsp;|&nbsp;
                    <strong>Search:</strong> {{ $filters['search'] }}
                @endif
            </div>
            <div>
                <strong>Total Entries:</strong> {{ $records->count() }}
                &nbsp;|&nbsp;
                <strong>Printed On:</strong> {{ now()->format('d-m-Y H:i') }}
            </div>
        </div>

        @if($records->isEmpty())
            <table>
                <tbody>
                    <tr>
                        <td class="text-center">No bus maintenance records found for the selected filters.</td>
                    </tr>
                </tbody>
            </table>
        @else
            @foreach($groupedRecords as $sectionLabel => $items)
                @php($sectionTotal = $items->sum(fn ($r) => (float) $r->amount))
                <div class="section-title">
                    <span>{{ $printMode === 'group_wise' ? 'Group: ' : 'Date: ' }}{{ $sectionLabel }}</span>
                    <span>Entries: {{ $items->count() }} | Subtotal: ₹{{ number_format($sectionTotal, 2) }}</span>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width:45px;">Sr.</th>
                            <th style="width:100px;">Date</th>
                            <th style="width:125px;">Vehicle No</th>
                            <th>Group</th>
                            <th>Head</th>
                            <th>Remarks</th>
                            <th class="text-right" style="width:110px;">Amount (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $idx => $row)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>{{ $row->effective_date_formatted }}</td>
                                <td>{{ $row->vehicle_no }}</td>
                                <td>{{ $row->group_label }}</td>
                                <td>{{ $row->head_name ?: '—' }}</td>
                                <td>{{ $row->remarks ?: '—' }}</td>
                                <td class="text-right">{{ number_format((float) $row->amount, 2) }}</td>
                            </tr>
                        @endforeach
                        <tr class="subtotal-row">
                            <td colspan="6" class="text-right">{{ $printMode === 'group_wise' ? 'Group' : 'Date' }} Subtotal ({{ $sectionLabel }})</td>
                            <td class="text-right">₹{{ number_format($sectionTotal, 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            @endforeach

            <div class="grand-total-box">
                <span>Grand Total ({{ $records->count() }} {{ $records->count() === 1 ? 'Entry' : 'Entries' }})</span>
                <span>₹{{ number_format($grandTotal, 2) }}</span>
            </div>
        @endif
    </div>
</body>
</html>
