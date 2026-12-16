@php
    $cardWidthMm = $dimensions['width_mm'] ?? 54.0;
    $cardHeightMm = $dimensions['height_mm'] ?? 85.6;
    $cols = (int) ($dimensions['a4_columns'] ?? 3);
    $rows = (int) ($dimensions['a4_rows'] ?? 3);
    $gapX = $dimensions['a4_gap_x_mm'] ?? 6.0;
    $gapY = $dimensions['a4_gap_y_mm'] ?? 5.0;
    $perPage = max(1, $cols * $rows);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student ID Cards PDF</title>
    <style>
        * {
            box-sizing: border-box;
        }
        @if ($layoutMode === 'card')
            @page {
                margin: 0mm;
            }
            html, body {
                margin: 0;
                padding: 0;
                width: {{ $cardWidthMm }}mm;
                height: {{ $cardHeightMm }}mm;
            }
            .cr80-pdf-page {
                width: {{ $cardWidthMm }}mm;
                height: {{ $cardHeightMm }}mm;
                margin: 0;
                padding: 0;
                overflow: hidden;
                page-break-after: always;
            }
            .cr80-pdf-page:last-child {
                page-break-after: auto;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 10mm 14mm;
            }
            html, body {
                margin: 0;
                padding: 0;
                font-family: Arial, Helvetica, sans-serif;
            }
            .a4-pdf-page {
                width: 182mm;
                margin: 0 auto;
                page-break-after: always;
            }
            .a4-pdf-page:last-child {
                page-break-after: auto;
            }
            .a4-row {
                width: 172mm;
                margin: 0 auto 4mm auto;
                page-break-inside: avoid;
            }
            .a4-cell {
                float: left;
                width: {{ $cardWidthMm }}mm;
                height: {{ $cardHeightMm }}mm;
                margin-right: 5mm;
            }
            .a4-cell.last-col {
                margin-right: 0;
            }
            .clearfix {
                clear: both;
                height: 0;
                line-height: 0;
                font-size: 0;
            }
        @endif
    </style>
</head>
<body>
    @if ($layoutMode === 'card')
        @foreach ($students as $student)
            <div class="cr80-pdf-page">
                @include($format->cardView(), [
                    'student' => $student,
                    'format' => $format,
                    'dimensions' => $dimensions,
                    'cardConfig' => $cardConfig,
                    'schoolAssets' => $schoolAssets,
                    'isPdf' => true,
                ])
            </div>
        @endforeach
    @else
        @foreach ($students->chunk($perPage) as $pageChunk)
            <div class="a4-pdf-page">
                @foreach ($pageChunk->values()->chunk($cols) as $rowChunk)
                    <div class="a4-row">
                        @foreach ($rowChunk->values() as $colIndex => $studentItem)
                            <div class="a4-cell {{ $colIndex === ($cols - 1) ? 'last-col' : '' }}">
                                @include($format->cardView(), [
                                    'student' => $studentItem,
                                    'format' => $format,
                                    'dimensions' => $dimensions,
                                    'cardConfig' => $cardConfig,
                                    'schoolAssets' => $schoolAssets,
                                    'isPdf' => true,
                                ])
                            </div>
                        @endforeach
                        <div class="clearfix"></div>
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif
</body>
</html>
