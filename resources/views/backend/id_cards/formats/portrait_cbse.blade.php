@php
    $dims = $dimensions ?? $format->dimensions();
    $cfg = $cardConfig ?? $format->defaultConfig();
    $assets = $schoolAssets ?? [];

    $cardWidthMm = $dims['width_mm'] ?? 54.0;
    $cardHeightMm = $dims['height_mm'] ?? 85.6;
    $cornerRadiusMm = $dims['corner_radius_mm'] ?? 3.2;
    $photoWidthMm = $dims['photo_width_mm'] ?? 25.0;
    $photoHeightMm = $dims['photo_height_mm'] ?? 30.0;

    $accentPrimary = $cfg['accent_primary'] ?? '#0b5d69';
    $accentSecondary = $cfg['accent_secondary'] ?? '#1b2b6b';
    $schoolAddress = $cfg['school_address'] ?? 'Lokmanya Nagar, Kesar Bagh Road, Indore - 452009';
    $logoPath = $cfg['logo_path'] ?? ($assets['logo_path'] ?? 'assets/backend/images/LVN-logo.png');
    $logoEmbedsAddress = str_ends_with($logoPath, 'school-logo.png');

    $showSession = !empty($cfg['show_session']);
    $showFather = !empty($cfg['show_father_name']) && !empty($student['father_name']);
    $showMother = !empty($cfg['show_mother_name']) && !empty($student['mother_name']);
    $showDob = !empty($cfg['show_dob']) && !empty($student['dob']);
    $showBlood = !empty($cfg['show_blood_group']) && !empty($student['blood_group']);
    $showContact = !empty($cfg['show_contact']) && !empty($student['contact_number']);
    $showAddress = !empty($cfg['show_address']) && !empty($student['address']);
    $showSignature = !empty($cfg['show_signature']);

    $extraRowCount = ($showMother ? 1 : 0) + ($showDob ? 1 : 0) + ($showBlood ? 1 : 0);
    $detailFontSize = $extraRowCount >= 2 ? '5.1pt' : '5.65pt';
    $detailLineHeight = $extraRowCount >= 2 ? '1.15' : '1.22';

    $isPdfMode = !empty($isPdf);
    $boxW = $isPdfMode ? ($cardWidthMm - 0.8) : $cardWidthMm;
    $boxH = $isPdfMode ? ($cardHeightMm - 0.8) : $cardHeightMm;
    $bodyH = $isPdfMode ? round($boxH - 6.0, 1) : round($boxH - 3.4, 1);

    $detailRows = [
        ['label' => 'Scholar No.', 'value' => $student['scholar_no']],
        ['label' => 'Class', 'value' => $student['class_section'] ?: $student['class_name']],
    ];
    if ($showFather) {
        $detailRows[] = ['label' => "Father's Name", 'value' => $student['father_name']];
    }
    if ($showMother) {
        $detailRows[] = ['label' => "Mother's Name", 'value' => $student['mother_name']];
    }
    if ($showDob) {
        $detailRows[] = ['label' => 'D.O.B.', 'value' => $student['dob']];
    }
    if ($showBlood) {
        $detailRows[] = ['label' => 'Blood Group', 'value' => $student['blood_group']];
    }
    if ($showContact) {
        $detailRows[] = ['label' => 'Mobile No.', 'value' => $student['contact_number']];
    }
    if ($showAddress) {
        $detailRows[] = ['label' => 'Address', 'value' => \Illuminate\Support\Str::limit($student['address'], 72)];
    }
@endphp

<div class="id-card-cr80-portrait"
     style="width: {{ $boxW }}mm; height: {{ $boxH }}mm; border-radius: {{ $cornerRadiusMm }}mm; border: 0.35mm solid #cbd5e1; background: #ffffff; {{ $isPdfMode ? '' : 'overflow: hidden;' }} box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; color: #111827; text-align: left; page-break-inside: avoid;">

    <table style="width: 100%; border-collapse: collapse; margin: 0; padding: 0;">
        {{-- Top Accent Strip (1.5mm) --}}
        <tr>
            <td style="padding: 0; margin: 0; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse; margin: 0; padding: 0;">
                    <tr>
                        <td style="width: 54%; height: 1.5mm; padding: 0; border-bottom: 0.25mm solid #cbd5e1;"></td>
                        <td style="width: 46%; height: 1.5mm; padding: 0; background: {{ $accentPrimary }};"></td>
                    </tr>
                </table>
            </td>
        </tr>

        {{-- Main Card Body --}}
        <tr>
            <td style="height: {{ $bodyH }}mm; padding: 1.5mm 2.6mm 0.8mm 2.6mm; vertical-align: top; text-align: left; box-sizing: border-box;">
                <table style="width: 100%; height: {{ $isPdfMode ? round($bodyH - 2.4, 1) : round($bodyH - 2.3, 1) }}mm; border-collapse: collapse; margin: 0; padding: 0;">
                    <tr>
                        <td style="vertical-align: top; padding: 0;">
                            {{-- Logo-Only Header + Optional Address --}}
                            <div style="text-align: center; margin-bottom: 1.2mm;">
                                @if (!empty($assets['logo_src']))
                                    <img src="{{ $assets['logo_src'] }}" alt="School Logo"
                                         style="width: auto; max-width: 47.0mm; height: auto; max-height: 8.6mm; display: block; margin: 0 auto;">
                                @endif
                                @if (!$logoEmbedsAddress && trim((string) $schoolAddress) !== '')
                                    <div style="font-size: 3.9pt; font-weight: 600; color: #374151; line-height: 1.15; margin-top: 0.45mm; text-align: center;">
                                        {{ $schoolAddress }}
                                    </div>
                                @endif
                            </div>

                            {{-- Student Photograph Frame (25mm x 30mm) --}}
                            <div style="width: {{ $photoWidthMm }}mm; height: {{ $photoHeightMm }}mm; margin: 0 auto 1.1mm auto; border: 0.4mm solid {{ $accentSecondary }}; background: #ffffff; box-sizing: border-box; text-align: center;">
                                @if (!empty($student['photo_src']))
                                    <img src="{{ $student['photo_src'] }}"
                                         alt="{{ $student['student_name'] }}"
                                         style="width: {{ $photoWidthMm - 0.8 }}mm; height: {{ $photoHeightMm - 0.8 }}mm; object-fit: cover; object-position: top center; display: block; margin: 0 auto;">
                                @else
                                    <div style="padding-top: 12mm; font-size: 5.5pt; color: #64748b; text-align: center;">PHOTO</div>
                                @endif
                            </div>

                            {{-- Academic Session --}}
                            @if ($showSession && !empty($student['academic_session']))
                                <div style="text-align: center; font-size: 5.9pt; font-weight: 700; color: {{ $accentSecondary }}; line-height: 1.15; margin-bottom: 0.35mm;">
                                    Session - {{ $student['academic_session'] }}
                                </div>
                            @endif

                            {{-- Student Name --}}
                            <div style="text-align: center; font-size: 7.5pt; font-weight: 900; color: #0f172a; line-height: 1.15; margin-bottom: 1.3mm; text-transform: uppercase; letter-spacing: 0.15px;">
                                {{ $student['student_name'] }}
                            </div>

                            {{-- Shrink-wrapped Centered Container for Aligned Label : Value Details --}}
                            <div style="text-align: center;">
                                <table align="center" style="width: auto; max-width: 46.5mm; display: inline-table; border-collapse: collapse; margin: 0 auto; font-size: {{ $detailFontSize }}; line-height: {{ $detailLineHeight }}; color: #111827; text-align: left;">
                                    @foreach ($detailRows as $dRow)
                                        <tr>
                                            <td style="padding: 0.32mm 1.0mm 0.32mm 0; font-weight: 700; vertical-align: top; text-align: left; white-space: nowrap; color: #1e293b;">
                                                {{ $dRow['label'] }}
                                            </td>
                                            <td style="width: 1.6mm; padding: 0.32mm 0; font-weight: 700; vertical-align: top; text-align: center; color: #1e293b;">
                                                :
                                            </td>
                                            <td style="padding: 0.32mm 0 0.32mm 1.0mm; vertical-align: top; text-align: left; word-wrap: break-word; color: #0f172a;">
                                                {{ $dRow['value'] }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            </div>
                        </td>
                    </tr>

                    {{-- Principal Signature anchored cleanly at bottom right of body --}}
                    @if ($showSignature)
                        <tr>
                            <td style="vertical-align: bottom; padding: 0.5mm 0 0.2mm 0;">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <tr>
                                        <td style="padding: 0;"></td>
                                        <td style="width: 16mm; text-align: center; padding: 0 0.4mm 0 0; vertical-align: bottom;">
                                            @if (!empty($assets['signature_src']))
                                                <img src="{{ $assets['signature_src'] }}" alt="Principal Signature" style="height: 4.2mm; width: auto; max-width: 14.5mm; display: block; margin: 0 auto 0.2mm auto;">
                                            @endif
                                            <div style="font-size: 5.2pt; font-weight: 700; color: {{ $accentSecondary }}; line-height: 1.0;">
                                                Principal
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>

        {{-- Bottom Accent Strip anchored cleanly at bottom edge (1.5mm) --}}
        <tr>
            <td style="padding: 0; margin: 0; vertical-align: bottom;">
                <table style="width: 100%; border-collapse: collapse; margin: 0; padding: 0;">
                    <tr>
                        <td style="width: 36%; height: 1.5mm; padding: 0; background: {{ $accentSecondary }};"></td>
                        <td style="width: 64%; height: 1.5mm; padding: 0; border-top: 0.25mm solid #cbd5e1;"></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</div>
