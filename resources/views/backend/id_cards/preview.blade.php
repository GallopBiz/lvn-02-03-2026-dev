@php
    $cardWidthMm = $dimensions['width_mm'] ?? 54.0;
    $cardHeightMm = $dimensions['height_mm'] ?? 85.6;
    $cols = (int) ($dimensions['a4_columns'] ?? 3);
    $rows = (int) ($dimensions['a4_rows'] ?? 3);
    $gapX = $dimensions['a4_gap_x_mm'] ?? 6.0;
    $gapY = $dimensions['a4_gap_y_mm'] ?? 5.0;
    $perPage = max(1, $cols * $rows);

    $commonHiddenInputs = [
        'format' => $format->key(),
        'academic_session' => $academicSession,
        'school_name' => $cardConfig['school_name'] ?? '',
        'school_address' => $cardConfig['school_address'] ?? '',
        'affiliation_no' => $cardConfig['affiliation_no'] ?? '',
        'logo_path' => $cardConfig['logo_path'] ?? '',
        'signature_path' => $cardConfig['signature_path'] ?? '',
        'accent_primary' => $cardConfig['accent_primary'] ?? '#0b5d69',
        'accent_secondary' => $cardConfig['accent_secondary'] ?? '#1b2b6b',
        'show_session' => !empty($cardConfig['show_session']) ? '1' : '0',
        'show_father_name' => !empty($cardConfig['show_father_name']) ? '1' : '0',
        'show_mother_name' => !empty($cardConfig['show_mother_name']) ? '1' : '0',
        'show_dob' => !empty($cardConfig['show_dob']) ? '1' : '0',
        'show_blood_group' => !empty($cardConfig['show_blood_group']) ? '1' : '0',
        'show_contact' => !empty($cardConfig['show_contact']) ? '1' : '0',
        'show_address' => !empty($cardConfig['show_address']) ? '1' : '0',
        'show_signature' => !empty($cardConfig['show_signature']) ? '1' : '0',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student ID Card Preview & Print - {{ $format->name() }}</title>
    <style id="id-card-preview-styles">
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            font-family: Arial, Helvetica, sans-serif;
            color: #0f172a;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #0f172a;
            color: #ffffff;
            padding: 12px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.25);
        }
        .toolbar-info h4 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
        }
        .toolbar-info small {
            color: #cbd5e1;
            font-size: 12px;
        }
        .toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 5px;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            line-height: 1.3;
        }
        .btn-back { background: #334155; color: #fff; }
        .btn-mode { background: #1e293b; color: #e2e8f0; border-color: #475569; }
        .btn-mode.active { background: #0284c7; color: #fff; border-color: #0284c7; }
        .btn-print { background: #16a34a; color: #fff; }
        .btn-pdf { background: #dc2626; color: #fff; }
        .btn-pdf-cr80 { background: #d97706; color: #fff; }

        .preview-stage {
            padding: 20px 12px 40px 12px;
        }
        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto 20px auto;
            padding: 12mm 15mm;
            background: #ffffff;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.14);
            page-break-after: always;
            break-after: page;
        }
        .a4-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .a4-grid-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: {{ $gapX }}mm {{ $gapY }}mm;
            margin: 0 auto;
        }
        .a4-grid-table td {
            width: {{ $cardWidthMm }}mm;
            height: {{ $cardHeightMm }}mm;
            padding: 0;
            vertical-align: top;
        }
        .cut-guide-wrapper {
            width: {{ $cardWidthMm }}mm;
            height: {{ $cardHeightMm }}mm;
            position: relative;
        }
        .cr80-sheet {
            width: {{ $cardWidthMm }}mm;
            height: {{ $cardHeightMm }}mm;
            margin: 0 auto 18px auto;
            background: transparent;
            page-break-after: always;
            break-after: page;
        }
        .cr80-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        @if ($layoutMode === 'card')
            @page {
                size: {{ $cardWidthMm }}mm {{ $cardHeightMm }}mm;
                margin: 0mm;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 12mm 15mm;
            }
        @endif

        @media print {
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .toolbar {
                display: none !important;
            }
            .preview-stage {
                padding: 0 !important;
                margin: 0 !important;
            }
            .a4-sheet {
                width: auto !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
            .cr80-sheet {
                width: {{ $cardWidthMm }}mm !important;
                height: {{ $cardHeightMm }}mm !important;
                margin: 0 !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div class="toolbar-info">
            <h4>{{ $format->name() }} — Preview & Print</h4>
            <small>
                Exact Card Size: <strong>{{ $cardWidthMm }} x {{ $cardHeightMm }} mm</strong> (CR80 100% Scale)
                &bull; Selected Students: <strong>{{ $students->count() }}</strong>
                &bull; Session: <strong>{{ str_replace('_', '-', $academicSession) }}</strong>
            </small>
        </div>

        <div class="toolbar-actions">
            <a href="{{ route('student-id-cards.index', ['academic_session' => $academicSession, 'format' => $format->key()]) }}" class="btn btn-back">
                &larr; Back
            </a>

            {{-- Mode Switchers --}}
            <form method="POST" action="{{ route('student-id-cards.preview') }}" style="display:inline;">
                @csrf
                @foreach ($commonHiddenInputs as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="student_ids" value="{{ implode(',', $studentIds) }}">
                <input type="hidden" name="layout_mode" value="a4">
                <button type="submit" class="btn btn-mode {{ $layoutMode === 'a4' ? 'active' : '' }}">A4 Bulk Sheet (3x3)</button>
            </form>

            <form method="POST" action="{{ route('student-id-cards.preview') }}" style="display:inline;">
                @csrf
                @foreach ($commonHiddenInputs as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="student_ids" value="{{ implode(',', $studentIds) }}">
                <input type="hidden" name="layout_mode" value="card">
                <button type="submit" class="btn btn-mode {{ $layoutMode === 'card' ? 'active' : '' }}">CR80 Card Mode</button>
            </form>

            {{-- Print Button --}}
            <button type="button" class="btn btn-print" onclick="printIdCardsAtActualSize()">
                Print (100% Actual Size)
            </button>

            {{-- Download PDF (A4 Sheet) --}}
            <form method="POST" action="{{ route('student-id-cards.pdf') }}" style="display:inline;">
                @csrf
                @foreach ($commonHiddenInputs as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="student_ids" value="{{ implode(',', $studentIds) }}">
                <input type="hidden" name="layout_mode" value="a4">
                <button type="submit" class="btn btn-pdf">Download PDF (A4 Sheet)</button>
            </form>

            {{-- Download PDF (Exact CR80 Card) --}}
            <form method="POST" action="{{ route('student-id-cards.pdf') }}" style="display:inline;">
                @csrf
                @foreach ($commonHiddenInputs as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="student_ids" value="{{ implode(',', $studentIds) }}">
                <input type="hidden" name="layout_mode" value="card">
                <button type="submit" class="btn btn-pdf-cr80">Download PDF (CR80 {{ $cardWidthMm }}x{{ $cardHeightMm }}mm)</button>
            </form>
        </div>
    </div>

    <div class="preview-stage" id="idCardPrintStage">
        @if ($layoutMode === 'card')
            @foreach ($students as $student)
                <div class="cr80-sheet">
                    @include($format->cardView(), [
                        'student' => $student,
                        'format' => $format,
                        'dimensions' => $dimensions,
                        'cardConfig' => $cardConfig,
                        'schoolAssets' => $schoolAssets,
                        'isPdf' => false,
                    ])
                </div>
            @endforeach
        @else
            @foreach ($students->chunk($perPage) as $pageChunk)
                <div class="a4-sheet">
                    <table class="a4-grid-table">
                        @foreach ($pageChunk->values()->chunk($cols) as $rowChunk)
                            <tr>
                                @for ($c = 0; $c < $cols; $c++)
                                    @php $studentItem = $rowChunk->values()->get($c); @endphp
                                    <td>
                                        @if ($studentItem)
                                            <div class="cut-guide-wrapper">
                                                @include($format->cardView(), [
                                                    'student' => $studentItem,
                                                    'format' => $format,
                                                    'dimensions' => $dimensions,
                                                    'cardConfig' => $cardConfig,
                                                    'schoolAssets' => $schoolAssets,
                                                    'isPdf' => false,
                                                ])
                                            </div>
                                        @endif
                                    </td>
                                @endfor
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        @endif
    </div>

    <script>
        function printIdCardsAtActualSize() {
            var stage = document.getElementById('idCardPrintStage');
            var styleEl = document.getElementById('id-card-preview-styles');
            if (!stage || !styleEl) {
                window.print();
                return;
            }

            var existingFrame = document.getElementById('id-card-print-iframe');
            if (existingFrame) {
                existingFrame.remove();
            }

            var iframe = document.createElement('iframe');
            iframe.id = 'id-card-print-iframe';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            document.body.appendChild(iframe);

            var doc = iframe.contentWindow.document;
            doc.open();
            doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Student ID Cards Print</title><style>' +
                styleEl.innerHTML +
                'body { background: #fff !important; margin: 0 !important; padding: 0 !important; }' +
                '.a4-sheet { margin: 0 !important; padding: 0 !important; width: auto !important; min-height: 0 !important; box-shadow: none !important; }' +
                '.cr80-sheet { margin: 0 !important; box-shadow: none !important; }' +
                '</style></head><body>' + stage.innerHTML + '</body></html>');
            doc.close();

            setTimeout(function () {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }, 350);
        }
    </script>
</body>
</html>
