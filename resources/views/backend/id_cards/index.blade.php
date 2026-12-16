@extends('backend.layouts.main')
@section('main-container')
@php
    $dims = $format->dimensions();
@endphp
<div class="main-content">
    <div class="breadcrumb d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h1 class="me-2 mb-0">Student ID Card Generation</h1>
            <small class="text-muted">Student Management &rarr; ID Card Generation (CR80 Standard: {{ $dims['width_mm'] }} &times; {{ $dims['height_mm'] }} mm)</small>
        </div>
        <span class="badge bg-info text-dark px-3 py-2">
            Active Format: {{ $format->name() }} ({{ $dims['width_mm'] }} &times; {{ $dims['height_mm'] }} mm)
        </span>
    </div>
    <div class="separator-breadcrumb border-top"></div>

    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- Step 1: Student Filters & Selection --}}
    <div class="card mb-4" style="border: 1px solid #dbe2ea; border-top: 3px solid #0b5d69; border-radius: 8px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04); background: #ffffff;">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0; border-radius: 8px 8px 0 0;">
            <div class="d-flex align-items-center">
                <span class="badge me-2" style="background-color: #0b5d69; color: #ffffff; font-size: 11px; padding: 5px 9px;">Step 1</span>
                <h5 class="mb-0 font-weight-bold" style="color: #0f172a; font-size: 15px;">Format &amp; Student Selection Filters</h5>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-1 mt-md-0">
                <span class="badge border px-2 py-1 me-1" style="background: #ffffff; color: #334155; font-weight: 600;">300 DPI: {{ $dims['width_px_300dpi'] }} &times; {{ $dims['height_px_300dpi'] }} px</span>
                <span class="badge border px-2 py-1 me-1" style="background: #ffffff; color: #334155; font-weight: 600;">Photo: {{ $dims['photo_width_mm'] }} &times; {{ $dims['photo_height_mm'] }} mm</span>
                <span class="badge border px-2 py-1" style="background: #ffffff; color: #334155; font-weight: 600;">Corner Radius: {{ $dims['corner_radius_mm'] }} mm</span>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('student-id-cards.index') }}" id="idCardFilterForm">
                <div class="row">
                    <div class="col-md-3 form-group mb-3">
                        <label for="formatSelect" class="font-weight-bold">ID Card Format</label>
                        <select name="format" id="formatSelect" class="form-control">
                            @foreach ($formats as $fmt)
                                <option value="{{ $fmt->key() }}" {{ $format->key() === $fmt->key() ? 'selected' : '' }}>
                                    {{ $fmt->name() }} ({{ $fmt->dimensions()['width_mm'] }} &times; {{ $fmt->dimensions()['height_mm'] }} mm)
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 form-group mb-3">
                        <label for="sessionSelect" class="font-weight-bold">Academic Session</label>
                        <select name="academic_session" id="sessionSelect" class="form-control">
                            @foreach ($sessions as $sess)
                                <option value="{{ $sess['value'] }}" {{ $academicSession === $sess['value'] ? 'selected' : '' }}>
                                    {{ $sess['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 form-group mb-3">
                        <label for="classSelect" class="font-weight-bold">Class</label>
                        <select name="class_name" id="classSelect" class="form-control">
                            <option value="">All Classes</option>
                            @foreach ($classes as $cls)
                                <option value="{{ $cls }}" {{ $className === $cls ? 'selected' : '' }}>{{ $cls }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 form-group mb-3">
                        <label for="sectionSelect" class="font-weight-bold">Section</label>
                        <select name="section_name" id="sectionSelect" class="form-control">
                            <option value="">All Sections</option>
                            @foreach ($sections as $sec)
                                <option value="{{ $sec }}" {{ strcasecmp($sectionName, $sec) === 0 ? 'selected' : '' }}>{{ $sec }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3 form-group mb-3">
                        <label for="scholarInput" class="font-weight-bold">Scholar Number</label>
                        <input type="text" name="scholar_no" id="scholarInput" class="form-control"
                               value="{{ $scholarNo }}" placeholder="Enter Scholar No...">
                    </div>

                    <div class="col-md-4 form-group mb-3">
                        <label for="individualStudentSelect" class="font-weight-bold">Individual Student</label>
                        <select name="student_id" id="individualStudentSelect" class="form-control">
                            <option value="">-- Optional: Select Individual Student --</option>
                            @foreach ($studentDropdownOptions as $opt)
                                <option value="{{ $opt['id'] }}" {{ (int) $studentId === (int) $opt['id'] ? 'selected' : '' }}>
                                    {{ $opt['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-8 form-group mb-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary me-2">Search Students</button>
                        <button type="submit" name="show_all" value="1" class="btn btn-outline-primary me-2">Load All Session Students</button>
                        <a href="{{ route('student-id-cards.index') }}" class="btn btn-outline-secondary">Reset Filters</a>
                    </div>
                </div>

                {{-- Step 2: Card Layout, Logo & Field Configuration --}}
                <div class="mt-3 rounded" style="background: #ffffff; border: 1px solid #dbe2ea; border-top: 3px solid #1b2b6b; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);">
                    <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
                        <div class="d-flex align-items-center">
                            <span class="badge bg-primary me-2" style="background-color: #1b2b6b !important; color: #ffffff;">Design</span>
                            <strong style="color: #0f172a; font-size: 14px;">2. Card Design, School Logo &amp; Field Options</strong>
                            <small class="text-muted ms-2">({{ $format->name() }})</small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#idCardConfigCollapse" onclick="toggleConfigPanel()">
                            Customize Branding &amp; Fields
                        </button>
                    </div>

                    <div id="idCardConfigCollapse" class="collapse show p-3">
                        <div class="row align-items-stretch">
                            {{-- Logo Preview & Upload Card --}}
                            <div class="col-md-4 form-group mb-3">
                                <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">ID Card Logo</label>
                                <div class="d-flex align-items-center p-2 rounded" style="background: #ffffff; border: 1px solid #cbd5e1; gap: 12px;">
                                    <div class="d-flex align-items-center justify-content-center rounded" style="width: 68px; height: 56px; min-width: 68px; background: #ffffff; border: 1px solid #cbd5e1; padding: 4px;">
                                        <img id="cfg_logo_preview"
                                             src="{{ $schoolAssets['logo_src'] ?? '' }}"
                                             alt="ID Card Logo"
                                             style="max-width: 100%; max-height: 46px; object-fit: contain; display: block;">
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <select id="cfg_logo_path" class="form-control form-control-sm mb-1" onchange="onLogoPresetChange()">
                                            @foreach ($availableLogos ?? [] as $logoOpt)
                                                <option value="{{ $logoOpt['path'] }}"
                                                        data-url="{{ $logoOpt['url'] }}"
                                                        {{ ($cardConfig['logo_path'] ?? '') === $logoOpt['path'] ? 'selected' : '' }}>
                                                    {{ $logoOpt['label'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <div class="d-flex align-items-center gap-2">
                                            <label for="cfg_logo_upload" class="btn btn-sm btn-outline-secondary mb-0 py-0 px-2" style="font-size: 11px; cursor: pointer;">
                                                Upload Custom Logo
                                            </label>
                                            <input type="file" id="cfg_logo_upload" accept="image/png,image/jpeg,image/webp" class="d-none" onchange="uploadCustomIdCardLogo(this)">
                                            <small id="cfg_logo_status" class="text-muted" style="font-size: 11px;"></small>
                                        </div>
                                    </div>
                                </div>

                                {{-- Principal Signature Preview & Upload --}}
                                <label class="small font-weight-bold text-uppercase mt-2" style="color: #475569; letter-spacing: 0.4px;">Principal Signature</label>
                                <div class="d-flex align-items-center p-2 rounded" style="background: #ffffff; border: 1px solid #cbd5e1; gap: 12px;">
                                    <div class="d-flex align-items-center justify-content-center rounded" style="width: 68px; height: 46px; min-width: 68px; background: #ffffff; border: 1px solid #cbd5e1; padding: 4px;">
                                        <img id="cfg_signature_preview"
                                             src="{{ $schoolAssets['signature_src'] ?? '' }}"
                                             alt="Principal Signature"
                                             style="max-width: 100%; max-height: 36px; object-fit: contain; display: block;">
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <select id="cfg_signature_path" class="form-control form-control-sm mb-1" onchange="onSignaturePresetChange()">
                                            @foreach ($availableSignatures ?? [] as $sigOpt)
                                                <option value="{{ $sigOpt['path'] }}"
                                                        data-url="{{ $sigOpt['url'] }}"
                                                        {{ ($cardConfig['signature_path'] ?? '') === $sigOpt['path'] ? 'selected' : '' }}>
                                                    {{ $sigOpt['label'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <div class="d-flex align-items-center gap-2">
                                            <label for="cfg_signature_upload" class="btn btn-sm btn-outline-secondary mb-0 py-0 px-2" style="font-size: 11px; cursor: pointer;">
                                                Upload Signature
                                            </label>
                                            <input type="file" id="cfg_signature_upload" accept="image/png,image/jpeg,image/webp" class="d-none" onchange="uploadCustomIdCardSignature(this)">
                                            <small id="cfg_signature_status" class="text-muted" style="font-size: 11px;"></small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Branding & Colors --}}
                            <div class="col-md-8">
                                <div class="row">
                                    <div class="col-md-5 form-group mb-2">
                                        <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">School Name</label>
                                        <input type="text" id="cfg_school_name" class="form-control form-control-sm card-cfg-input"
                                               value="{{ $cardConfig['school_name'] }}">
                                    </div>
                                    <div class="col-md-7 form-group mb-2">
                                        <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">School Address</label>
                                        <input type="text" id="cfg_school_address" class="form-control form-control-sm card-cfg-input"
                                               value="{{ $cardConfig['school_address'] }}">
                                    </div>
                                    <div class="col-md-6 form-group mb-2">
                                        <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">Affiliation No.</label>
                                        <input type="text" id="cfg_affiliation_no" class="form-control form-control-sm card-cfg-input"
                                               value="{{ $cardConfig['affiliation_no'] }}">
                                    </div>
                                    <div class="col-md-3 col-6 form-group mb-2">
                                        <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">Accent Teal</label>
                                        <input type="color" id="cfg_accent_primary" class="form-control form-control-sm p-1 card-cfg-input"
                                               style="height: 31px;" value="{{ $cardConfig['accent_primary'] }}">
                                    </div>
                                    <div class="col-md-3 col-6 form-group mb-2">
                                        <label class="small font-weight-bold text-uppercase" style="color: #475569; letter-spacing: 0.4px;">Accent Navy</label>
                                        <input type="color" id="cfg_accent_secondary" class="form-control form-control-sm p-1 card-cfg-input"
                                               style="height: 31px;" value="{{ $cardConfig['accent_secondary'] }}">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 mt-1" style="border-top: 1px dashed #e2e8f0;">
                            <div class="small font-weight-bold text-uppercase mb-2" style="color: #475569; letter-spacing: 0.4px;">Visible Fields on ID Card</div>
                            <div class="d-flex flex-wrap gap-2">
                                @php
                                    $fieldToggles = [
                                        'show_session' => 'Academic Session',
                                        'show_father_name' => "Father's Name",
                                        'show_mother_name' => "Mother's Name",
                                        'show_dob' => 'Date of Birth',
                                        'show_blood_group' => 'Blood Group',
                                        'show_contact' => 'Contact Number',
                                        'show_address' => 'Address',
                                        'show_signature' => 'Principal Signature',
                                    ];
                                @endphp
                                @foreach ($fieldToggles as $toggleKey => $toggleLabel)
                                    <label class="d-inline-flex align-items-center px-2 py-1 rounded mb-1 me-2"
                                           style="background: #f8fafc; border: 1px solid #cbd5e1; cursor: pointer;">
                                        <input type="checkbox" class="form-check-input card-cfg-toggle m-0 me-2" id="cfg_{{ $toggleKey }}"
                                               value="1" {{ !empty($cardConfig[$toggleKey]) ? 'checked' : '' }}>
                                        <span class="small font-weight-bold" style="color: #1e293b;">{{ $toggleLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center pt-3 mt-2" style="border-top: 1px solid #e2e8f0; gap: 10px;">
                            <div>
                                <span id="cfg_save_status" class="small font-weight-bold text-success"></span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary me-2" onclick="resetIdCardSettings()">
                                    Reset to Defaults
                                </button>
                                <button type="button" class="btn btn-sm btn-success" id="saveSettingsBtn" onclick="saveIdCardSettings()">
                                    Save Logo &amp; Settings
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Step 3: Student Selection Table & Bulk Actions --}}
    <div class="card" style="border: 1px solid #dbe2ea; border-top: 3px solid #1b2b6b; border-radius: 8px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04); background: #ffffff;">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0; border-radius: 8px 8px 0 0;">
            <div>
                <div class="d-flex align-items-center">
                    <span class="badge me-2" style="background-color: #1b2b6b; color: #ffffff; font-size: 11px; padding: 5px 9px;">Step 3</span>
                    <h5 class="mb-0 font-weight-bold" id="studentsListHeading" style="color: #0f172a; font-size: 15px;">Students List ({{ $students->count() }})</h5>
                </div>
                <small class="text-muted d-inline-block mt-1" id="selectedCountBadge" style="font-weight: 600;">0 student(s) selected</small>
                @if (!empty($excludedCount) && $excludedCount > 0)
                    <button type="button" id="restoreExcludedBtn" class="btn btn-link btn-sm p-0 ms-2 text-primary" style="font-size: 12px; font-weight: 600;" onclick="restoreExcludedStudents()">
                        Restore Removed ({{ $excludedCount }})
                    </button>
                @else
                    <button type="button" id="restoreExcludedBtn" class="btn btn-link btn-sm p-0 ms-2 text-primary d-none" style="font-size: 12px; font-weight: 600;" onclick="restoreExcludedStudents()">
                        Restore Removed (0)
                    </button>
                @endif
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn btn-sm text-white me-1 shadow-xs" style="background-color: #0284c7; border-color: #0284c7; font-weight: 600;" onclick="submitBulkAction('preview', 'a4')">
                    Preview &amp; Print Selected (A4 Sheet)
                </button>
                <button type="button" class="btn btn-sm text-white me-1 shadow-xs" style="background-color: #1e293b; border-color: #1e293b; font-weight: 600;" onclick="submitBulkAction('preview', 'card')">
                    Preview CR80 Individual Cards
                </button>
                <button type="button" class="btn btn-sm text-white me-1 shadow-xs" style="background-color: #dc2626; border-color: #dc2626; font-weight: 600;" onclick="submitBulkAction('pdf', 'a4')">
                    Download PDF (A4 Bulk)
                </button>
                <button type="button" class="btn btn-sm text-white me-1 shadow-xs" style="background-color: #d97706; border-color: #d97706; font-weight: 600;" onclick="submitBulkAction('pdf', 'card')">
                    Download PDF (CR80 Cards)
                </button>
                <button type="button" class="btn btn-sm text-white me-1 shadow-xs" style="background-color: #0d9488; border-color: #0d9488; font-weight: 600;" onclick="openBulkPhotoUploadModal()">
                    Bulk Upload Photos (ZIP)
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger shadow-xs" style="font-weight: 600;" onclick="deleteBulkStudentsFromList()">
                    Delete Selected
                </button>
            </div>
        </div>

        <div class="card-body">
            @if (!$hasFilter)
                <div class="alert alert-info mb-0">
                    Select an <strong>Academic Session</strong>, <strong>Class</strong>, <strong>Section</strong>, <strong>Scholar Number</strong>, or <strong>Individual Student</strong> above and click <strong>Search Students</strong> (or click <strong>Load All Session Students</strong>).
                </div>
            @elseif ($students->isEmpty())
                <div class="alert alert-warning mb-0">
                    No active students matched your selected filters in session <strong>{{ str_replace('_', '-', $academicSession) }}</strong>.
                </div>
            @else
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <div class="input-group input-group-sm" style="max-width: 360px;">
                        <input type="text" id="step3SearchInput" class="form-control"
                               placeholder="Search by Scholar No, Name, Class, Father Name, Contact...">
                        <button type="button" class="btn btn-outline-secondary" id="step3SearchClearBtn" onclick="clearStep3Search()" style="display:none;">
                            Clear
                        </button>
                    </div>
                    <small class="text-muted font-weight-bold" id="step3FilterCount">
                        Showing {{ $students->count() }} of {{ $students->count() }} student(s)
                    </small>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 42px;" class="text-center">
                                    <input type="checkbox" id="selectAllStudents" title="Select All">
                                </th>
                                <th style="width: 55px;">Photo</th>
                                <th>Scholar No.</th>
                                <th>Student Name</th>
                                <th>Class &amp; Section</th>
                                <th>Father's Name</th>
                                <th>Contact</th>
                                <th>DOB</th>
                                <th style="width: 300px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="studentsTableBody">
                            @foreach ($students as $stu)
                                <tr id="student-row-{{ $stu['id'] }}"
                                    class="student-list-row"
                                    data-student-id="{{ $stu['id'] }}"
                                    data-search="{{ strtolower(trim(($stu['scholar_no'] ?? '') . ' ' . ($stu['student_name'] ?? '') . ' ' . ($stu['class_section'] ?: $stu['class_name']) . ' ' . ($stu['father_name'] ?? '') . ' ' . ($stu['contact_number'] ?? '') . ' ' . ($stu['dob'] ?? ''))) }}">
                                    <td class="text-center">
                                        <input type="checkbox" class="student-checkbox" value="{{ $stu['id'] }}">
                                    </td>
                                    <td class="text-center" id="student-photo-cell-{{ $stu['id'] }}">
                                        @if (!empty($stu['photo_src']))
                                            <img id="student-photo-img-{{ $stu['id'] }}" src="{{ $stu['photo_src'] }}" alt="{{ $stu['student_name'] }}"
                                                 style="width: 34px; height: 40px; object-fit: cover; border-radius: 3px; border: 1px solid #cbd5e1;">
                                        @else
                                            <span class="badge bg-secondary">No Photo</span>
                                        @endif
                                    </td>
                                    <td><strong>{{ $stu['scholar_no'] }}</strong></td>
                                    <td>{{ $stu['student_name'] }}</td>
                                    <td>{{ $stu['class_section'] ?: $stu['class_name'] }}</td>
                                    <td>{{ $stu['father_name'] ?: '-' }}</td>
                                    <td>{{ $stu['contact_number'] ?: '-' }}</td>
                                    <td>{{ $stu['dob'] ?: '-' }}</td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-primary me-1 mb-1"
                                                onclick="openSingleCardPreviewModal({{ $stu['id'] }})">
                                            Quick Preview
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-info me-1 mb-1"
                                                onclick="openSinglePhotoUploadModal({{ $stu['id'] }}, @js($stu['student_name']), @js($stu['scholar_no']), @js($stu['photo_src'] ?? ''))">
                                            Upload Photo
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-success me-1 mb-1"
                                                onclick="submitSingleAction({{ $stu['id'] }}, 'preview', 'card')">
                                            Print
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger me-1 mb-1"
                                                onclick="submitSingleAction({{ $stu['id'] }}, 'pdf', 'card')">
                                            PDF
                                        </button>
                                        <button type="button" class="btn btn-sm btn-danger mb-1"
                                                onclick="deleteSingleStudentFromList({{ $stu['id'] }}, @js($stu['student_name']))">
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                            <tr id="step3NoMatchesRow" style="display: none;">
                                <td colspan="9" class="text-center text-muted py-3">
                                    No students match your search filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Hidden Form for Preview & PDF Actions --}}
    <form id="idCardActionForm" method="POST" action="{{ route('student-id-cards.preview') }}" target="_blank" style="display:none;">
        @csrf
        <input type="hidden" name="format" id="act_format" value="{{ $format->key() }}">
        <input type="hidden" name="academic_session" id="act_academic_session" value="{{ $academicSession }}">
        <input type="hidden" name="student_ids" id="act_student_ids" value="">
        <input type="hidden" name="layout_mode" id="act_layout_mode" value="a4">

        <input type="hidden" name="school_name" id="act_school_name">
        <input type="hidden" name="school_address" id="act_school_address">
        <input type="hidden" name="affiliation_no" id="act_affiliation_no">
        <input type="hidden" name="logo_path" id="act_logo_path">
        <input type="hidden" name="signature_path" id="act_signature_path">
        <input type="hidden" name="accent_primary" id="act_accent_primary">
        <input type="hidden" name="accent_secondary" id="act_accent_secondary">
        <input type="hidden" name="show_session" id="act_show_session">
        <input type="hidden" name="show_father_name" id="act_show_father_name">
        <input type="hidden" name="show_mother_name" id="act_show_mother_name">
        <input type="hidden" name="show_dob" id="act_show_dob">
        <input type="hidden" name="show_blood_group" id="act_show_blood_group">
        <input type="hidden" name="show_contact" id="act_show_contact">
        <input type="hidden" name="show_address" id="act_show_address">
        <input type="hidden" name="show_signature" id="act_show_signature">
    </form>

    {{-- Individual Student Live Card Preview Modal --}}
    <div class="modal fade" id="singleIdCardModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Student ID Card Preview ({{ $dims['width_mm'] }} &times; {{ $dims['height_mm'] }} mm)</h5>
                    <button type="button" class="btn-close close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close" onclick="closeSingleModal()">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="singleCardModalBody" style="padding: 24px; background: #ffffff; text-align: center;">
                    Loading preview...
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeSingleModal()">Close</button>
                    <button type="button" class="btn btn-success" id="modalPrintBtn">Print Card (100%)</button>
                    <button type="button" class="btn btn-danger" id="modalPdfBtn">Download CR80 PDF</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Individual Student Photo Upload Modal --}}
    <div class="modal fade" id="singlePhotoUploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title font-weight-bold">Upload Student Photograph</h5>
                    <button type="button" class="btn-close close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close" onclick="toggleModalById('singlePhotoUploadModal', false)">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 p-2 rounded border" style="background: #f8fafc;">
                        <div class="small text-muted">Student Name &amp; Scholar No.</div>
                        <div class="font-weight-bold text-dark" id="spu_student_label">-</div>
                    </div>

                    <div class="row align-items-center mb-3">
                        <div class="col-5 text-center">
                            <div class="small text-muted mb-1">Photo Preview</div>
                            <img id="spu_preview_img" src="{{ asset('assets/backend/images/student.png') }}" alt="Preview"
                                 style="width: 100px; height: 120px; object-fit: cover; border: 2px solid #cbd5e1; border-radius: 6px; background: #ffffff;">
                        </div>
                        <div class="col-7">
                            <label for="spu_file_input" class="small font-weight-bold text-dark">Select Photograph (JPG, JPEG, PNG)</label>
                            <input type="file" id="spu_file_input" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                            <small class="text-muted d-block mt-1">
                                Stored centrally under the student record and automatically reflected across ID Cards, Registration, and Fees views. Max size: 5 MB.
                            </small>
                        </div>
                    </div>

                    <div id="spu_feedback_box" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggleModalById('singlePhotoUploadModal', false)">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" id="spu_submit_btn" onclick="submitSinglePhotoUpload()">Upload &amp; Save Photo</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Bulk Student Photo Upload (ZIP) Modal --}}
    <div class="modal fade" id="bulkPhotoUploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title font-weight-bold">Bulk Student Photo Upload (ZIP)</h5>
                    <button type="button" class="btn-close close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close" onclick="toggleModalById('bulkPhotoUploadModal', false)">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <strong>Filename Rule:</strong> Each image inside the ZIP must be named with the student's <strong>Scholar Number</strong>
                        (e.g., <code>7879.jpg</code>, <code>7879.jpeg</code>, <code>7879.png</code>). Only existing student records are updated; no duplicate students are created.
                    </div>

                    <div class="form-group mb-3">
                        <label for="bpu_zip_input" class="small font-weight-bold text-dark">Select ZIP File (Max 50 MB)</label>
                        <input type="file" id="bpu_zip_input" class="form-control form-control-sm" accept=".zip,application/zip,application/x-zip-compressed">
                    </div>

                    <div id="bpu_progress_wrap" class="mb-3" style="display: none;">
                        <div class="d-flex justify-content-between small mb-1">
                            <span id="bpu_progress_label" class="font-weight-bold text-dark">Uploading &amp; processing ZIP...</span>
                            <span id="bpu_progress_pct" class="font-weight-bold text-primary">0%</span>
                        </div>
                        <div class="progress" style="height: 18px;">
                            <div id="bpu_progress_bar" class="progress-bar progress-bar-striped progress-bar-animated bg-teal"
                                 role="progressbar" style="width: 0%; background-color: #0d9488;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>

                    <div id="bpu_feedback_box" style="display: none;"></div>

                    <div id="bpu_summary_wrap" style="display: none;">
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-success me-1 p-2" id="bpu_cnt_uploaded">Uploaded: 0</span>
                            <span class="badge bg-warning text-dark me-1 p-2" id="bpu_cnt_unmatched">Unmatched Scholar No.: 0</span>
                            <span class="badge bg-secondary me-1 p-2" id="bpu_cnt_duplicate">Duplicates: 0</span>
                            <span class="badge bg-danger p-2" id="bpu_cnt_failed">Failed: 0</span>
                        </div>
                        <div class="table-responsive" style="max-height: 280px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px;">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>File Name</th>
                                        <th>Scholar No.</th>
                                        <th>Student</th>
                                        <th>Status</th>
                                        <th>Details</th>
                                    </tr>
                                </thead>
                                <tbody id="bpu_results_tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggleModalById('bulkPhotoUploadModal', false)">Close</button>
                    <button type="button" class="btn btn-sm text-white" id="bpu_submit_btn" style="background-color: #0d9488; border-color: #0d9488;" onclick="submitBulkPhotoUpload()">Start Bulk Upload</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleConfigPanel() {
        var panel = document.getElementById('idCardConfigCollapse');
        if (panel) {
            panel.classList.toggle('show');
        }
    }

    function onLogoPresetChange() {
        var select = document.getElementById('cfg_logo_path');
        var preview = document.getElementById('cfg_logo_preview');
        if (!select || !preview) return;
        var opt = select.options[select.selectedIndex];
        var url = opt ? opt.getAttribute('data-url') : '';
        if (url) {
            preview.src = url;
        }
    }

    function onSignaturePresetChange() {
        var select = document.getElementById('cfg_signature_path');
        var preview = document.getElementById('cfg_signature_preview');
        if (!select || !preview) return;
        var opt = select.options[select.selectedIndex];
        var url = opt ? opt.getAttribute('data-url') : '';
        if (url) {
            preview.src = url;
        }
    }

    function uploadCustomIdCardSignature(input) {
        if (!input || !input.files || !input.files[0]) return;
        var statusEl = document.getElementById('cfg_signature_status');
        if (statusEl) statusEl.textContent = 'Uploading...';

        var formData = new FormData();
        formData.append('signature_file', input.files[0]);
        formData.append('format', document.getElementById('formatSelect')?.value || '{{ $format->key() }}');
        formData.append('_token', '{{ csrf_token() }}');

        fetch('{{ route("student-id-cards.upload-signature") }}', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('Upload failed');
            return resp.json();
        })
        .then(function (data) {
            var select = document.getElementById('cfg_signature_path');
            var preview = document.getElementById('cfg_signature_preview');
            if (select && data.signature_path) {
                var opt = document.createElement('option');
                opt.value = data.signature_path;
                opt.textContent = data.label || 'Uploaded Signature';
                opt.setAttribute('data-url', data.signature_url || '');
                opt.selected = true;
                select.appendChild(opt);
            }
            if (preview && data.signature_url) {
                preview.src = data.signature_url;
            }
            if (statusEl) statusEl.textContent = 'Signature saved';
        })
        .catch(function () {
            if (statusEl) statusEl.textContent = 'Upload failed (PNG/JPG max 2MB)';
        });
    }

    function uploadCustomIdCardLogo(input) {
        if (!input || !input.files || !input.files[0]) return;
        var statusEl = document.getElementById('cfg_logo_status');
        if (statusEl) statusEl.textContent = 'Uploading...';

        var formData = new FormData();
        formData.append('logo_file', input.files[0]);
        formData.append('format', document.getElementById('formatSelect')?.value || '{{ $format->key() }}');
        formData.append('_token', '{{ csrf_token() }}');

        fetch('{{ route("student-id-cards.upload-logo") }}', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('Upload failed');
            return resp.json();
        })
        .then(function (data) {
            var select = document.getElementById('cfg_logo_path');
            var preview = document.getElementById('cfg_logo_preview');
            if (select && data.logo_path) {
                var opt = document.createElement('option');
                opt.value = data.logo_path;
                opt.textContent = data.label || 'Uploaded Logo';
                opt.setAttribute('data-url', data.logo_url || '');
                opt.selected = true;
                select.appendChild(opt);
            }
            if (preview && data.logo_url) {
                preview.src = data.logo_url;
            }
            if (statusEl) statusEl.textContent = 'Logo saved';
        })
        .catch(function () {
            if (statusEl) statusEl.textContent = 'Upload failed (PNG/JPG max 2MB)';
        });
    }

    function saveIdCardSettings() {
        var btn = document.getElementById('saveSettingsBtn');
        var statusEl = document.getElementById('cfg_save_status');
        var cfg = collectCardConfig();
        cfg._token = '{{ csrf_token() }}';

        if (btn) btn.disabled = true;
        if (statusEl) {
            statusEl.className = 'small font-weight-bold text-muted';
            statusEl.textContent = 'Saving settings...';
        }

        fetch('{{ route("student-id-cards.save-settings") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(cfg)
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('Save failed');
            return resp.json();
        })
        .then(function (data) {
            if (statusEl) {
                statusEl.className = 'small font-weight-bold text-success';
                statusEl.textContent = data.message || 'Settings saved successfully.';
            }
        })
        .catch(function () {
            if (statusEl) {
                statusEl.className = 'small font-weight-bold text-danger';
                statusEl.textContent = 'Failed to save settings.';
            }
        })
        .finally(function () {
            if (btn) btn.disabled = false;
        });
    }

    function resetIdCardSettings() {
        if (!confirm('Reset ID Card logo, colors, branding, and visible fields to defaults?')) return;
        var formData = new FormData();
        formData.append('format', document.getElementById('formatSelect')?.value || '{{ $format->key() }}');
        formData.append('_token', '{{ csrf_token() }}');

        fetch('{{ route("student-id-cards.reset-settings") }}', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        })
        .then(function () {
            window.location.reload();
        });
    }

    function collectCardConfig() {
        return {
            format: document.getElementById('formatSelect')?.value || '{{ $format->key() }}',
            academic_session: document.getElementById('sessionSelect')?.value || '{{ $academicSession }}',
            school_name: document.getElementById('cfg_school_name')?.value || '',
            school_address: document.getElementById('cfg_school_address')?.value || '',
            affiliation_no: document.getElementById('cfg_affiliation_no')?.value || '',
            logo_path: document.getElementById('cfg_logo_path')?.value || '{{ $cardConfig["logo_path"] ?? "assets/backend/images/LVN-logo.png" }}',
            signature_path: document.getElementById('cfg_signature_path')?.value || '{{ $cardConfig["signature_path"] ?? "assets/backend/images/signature-removebg-preview.png" }}',
            accent_primary: document.getElementById('cfg_accent_primary')?.value || '#0b5d69',
            accent_secondary: document.getElementById('cfg_accent_secondary')?.value || '#1b2b6b',
            show_session: document.getElementById('cfg_show_session')?.checked ? '1' : '0',
            show_father_name: document.getElementById('cfg_show_father_name')?.checked ? '1' : '0',
            show_mother_name: document.getElementById('cfg_show_mother_name')?.checked ? '1' : '0',
            show_dob: document.getElementById('cfg_show_dob')?.checked ? '1' : '0',
            show_blood_group: document.getElementById('cfg_show_blood_group')?.checked ? '1' : '0',
            show_contact: document.getElementById('cfg_show_contact')?.checked ? '1' : '0',
            show_address: document.getElementById('cfg_show_address')?.checked ? '1' : '0',
            show_signature: document.getElementById('cfg_show_signature')?.checked ? '1' : '0',
        };
    }

    function populateActionForm(studentIds, actionType, layoutMode) {
        var form = document.getElementById('idCardActionForm');
        var cfg = collectCardConfig();
        form.action = actionType === 'pdf'
            ? '{{ route("student-id-cards.pdf") }}'
            : '{{ route("student-id-cards.preview") }}';

        document.getElementById('act_student_ids').value = studentIds.join(',');
        document.getElementById('act_layout_mode').value = layoutMode;

        Object.keys(cfg).forEach(function (key) {
            var input = document.getElementById('act_' + key);
            if (input) {
                input.value = cfg[key];
            }
        });

        form.submit();
    }

    function getSelectedStudentIds() {
        return Array.from(document.querySelectorAll('.student-checkbox:checked')).map(function (cb) {
            return cb.value;
        });
    }

    function submitBulkAction(actionType, layoutMode) {
        var ids = getSelectedStudentIds();
        if (ids.length === 0) {
            alert('Please select at least one student first.');
            return;
        }
        populateActionForm(ids, actionType, layoutMode);
    }

    function submitSingleAction(studentId, actionType, layoutMode) {
        populateActionForm([studentId], actionType, layoutMode);
    }

    function refreshStudentSelectionCounters() {
        var selectAll = document.getElementById('selectAllStudents');
        var rows = Array.from(document.querySelectorAll('.student-list-row'));
        var visibleRows = rows.filter(function (row) { return row.style.display !== 'none'; });
        var allCheckboxes = document.querySelectorAll('.student-checkbox');
        var visibleCheckboxes = visibleRows.map(function (row) { return row.querySelector('.student-checkbox'); }).filter(Boolean);
        var checkedCount = document.querySelectorAll('.student-checkbox:checked').length;
        var visibleCheckedCount = visibleCheckboxes.filter(function (cb) { return cb.checked; }).length;
        var badge = document.getElementById('selectedCountBadge');
        var heading = document.getElementById('studentsListHeading');
        var filterCountEl = document.getElementById('step3FilterCount');

        if (badge) {
            badge.textContent = checkedCount + ' student(s) selected';
        }
        if (heading) {
            heading.textContent = 'Students List (' + allCheckboxes.length + ')';
        }
        if (filterCountEl) {
            filterCountEl.textContent = 'Showing ' + visibleRows.length + ' of ' + rows.length + ' student(s)';
        }
        if (selectAll) {
            selectAll.checked = visibleCheckboxes.length > 0 && visibleCheckedCount === visibleCheckboxes.length;
        }
    }

    function applyStep3SearchFilter() {
        var input = document.getElementById('step3SearchInput');
        var clearBtn = document.getElementById('step3SearchClearBtn');
        var noMatchRow = document.getElementById('step3NoMatchesRow');
        if (!input) return;

        var query = (input.value || '').trim().toLowerCase();
        if (clearBtn) {
            clearBtn.style.display = query !== '' ? 'inline-block' : 'none';
        }

        var rows = document.querySelectorAll('.student-list-row');
        var visibleCount = 0;
        rows.forEach(function (row) {
            var haystack = row.getAttribute('data-search') || '';
            var matches = query === '' || haystack.indexOf(query) !== -1;
            row.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
        });

        if (noMatchRow) {
            noMatchRow.style.display = (rows.length > 0 && visibleCount === 0) ? '' : 'none';
        }

        refreshStudentSelectionCounters();
    }

    function clearStep3Search() {
        var input = document.getElementById('step3SearchInput');
        if (input) {
            input.value = '';
            applyStep3SearchFilter();
            input.focus();
        }
    }

    function removeStudentsFromIdCardList(ids, confirmText) {
        if (!ids || ids.length === 0) {
            alert('Please select at least one student first.');
            return;
        }
        if (!confirm(confirmText)) {
            return;
        }

        var sessionVal = document.getElementById('sessionSelect')?.value || '{{ $academicSession }}';
        fetch('{{ route("student-id-cards.delete") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                academic_session: sessionVal,
                student_ids: ids
            })
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('Delete failed');
            return resp.json();
        })
        .then(function (data) {
            (data.removed_ids || ids).forEach(function (id) {
                var row = document.getElementById('student-row-' + id);
                if (row) row.remove();
            });
            refreshStudentSelectionCounters();

            var restoreBtn = document.getElementById('restoreExcludedBtn');
            if (restoreBtn && typeof data.excluded_count === 'number' && data.excluded_count > 0) {
                restoreBtn.textContent = 'Restore Removed (' + data.excluded_count + ')';
                restoreBtn.classList.remove('d-none');
            }
        })
        .catch(function () {
            alert('Failed to delete selected student(s) from the ID Card list.');
        });
    }

    function deleteSingleStudentFromList(studentId, studentName) {
        var label = studentName ? ('"' + studentName + '"') : 'this student';
        removeStudentsFromIdCardList(
            [studentId],
            'Remove ' + label + ' from the ID Card list? (Student registration record will remain intact.)'
        );
    }

    function deleteBulkStudentsFromList() {
        var ids = getSelectedStudentIds();
        if (ids.length === 0) {
            alert('Please select at least one student to delete.');
            return;
        }
        removeStudentsFromIdCardList(
            ids,
            'Remove ' + ids.length + ' selected student(s) from the ID Card list? (Student registration records will remain intact.)'
        );
    }

    function restoreExcludedStudents() {
        var sessionVal = document.getElementById('sessionSelect')?.value || '{{ $academicSession }}';
        fetch('{{ route("student-id-cards.restore") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ academic_session: sessionVal })
        })
        .then(function () {
            window.location.reload();
        });
    }

    var currentModalStudentId = null;

    function openSingleCardPreviewModal(studentId) {
        currentModalStudentId = studentId;
        var modalBody = document.getElementById('singleCardModalBody');
        modalBody.innerHTML = 'Loading preview...';

        if (window.jQuery && $('#singleIdCardModal').modal) {
            $('#singleIdCardModal').modal('show');
        } else {
            var m = document.getElementById('singleIdCardModal');
            m.classList.add('show');
            m.style.display = 'block';
        }

        var cfg = collectCardConfig();
        cfg.student_id = studentId;
        var params = new URLSearchParams(cfg);

        fetch('{{ route("student-id-cards.preview-single") }}?' + params.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (resp) { return resp.text(); })
        .then(function (html) {
            modalBody.innerHTML = '<div style="display:inline-block; text-align:left; box-shadow:0 4px 16px rgba(15,23,42,.14); border-radius:3.2mm;">' + html + '</div>';
        })
        .catch(function () {
            modalBody.innerHTML = '<div class="alert alert-danger mb-0">Failed to load preview.</div>';
        });
    }

    function closeSingleModal() {
        if (window.jQuery && $('#singleIdCardModal').modal) {
            $('#singleIdCardModal').modal('hide');
        } else {
            var m = document.getElementById('singleIdCardModal');
            m.classList.remove('show');
            m.style.display = 'none';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var selectAll = document.getElementById('selectAllStudents');
        var step3SearchInput = document.getElementById('step3SearchInput');

        if (step3SearchInput) {
            step3SearchInput.addEventListener('input', applyStep3SearchFilter);
        }

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                document.querySelectorAll('.student-list-row').forEach(function (row) {
                    if (row.style.display !== 'none') {
                        var cb = row.querySelector('.student-checkbox');
                        if (cb) cb.checked = selectAll.checked;
                    }
                });
                refreshStudentSelectionCounters();
            });
        }

        document.querySelectorAll('.student-checkbox').forEach(function (cb) {
            cb.addEventListener('change', refreshStudentSelectionCounters);
        });

        var modalPrintBtn = document.getElementById('modalPrintBtn');
        var modalPdfBtn = document.getElementById('modalPdfBtn');
        if (modalPrintBtn) {
            modalPrintBtn.addEventListener('click', function () {
                if (currentModalStudentId) {
                    submitSingleAction(currentModalStudentId, 'preview', 'card');
                }
            });
        }
        if (modalPdfBtn) {
            modalPdfBtn.addEventListener('click', function () {
                if (currentModalStudentId) {
                    submitSingleAction(currentModalStudentId, 'pdf', 'card');
                }
            });
        }

        var classSelect = document.getElementById('classSelect');
        var sectionSelect = document.getElementById('sectionSelect');
        var sessionSelect = document.getElementById('sessionSelect');
        var studentSelect = document.getElementById('individualStudentSelect');

        function refreshSectionsAndStudents() {
            if (!classSelect || !sectionSelect) return;
            var params = new URLSearchParams({
                academic_session: sessionSelect ? sessionSelect.value : '',
                class_name: classSelect.value || ''
            });
            fetch('{{ route("student-id-cards.sections") }}?' + params.toString())
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var prevSec = sectionSelect.value;
                    sectionSelect.innerHTML = '<option value="">All Sections</option>';
                    (data.sections || []).forEach(function (sec) {
                        var opt = document.createElement('option');
                        opt.value = sec;
                        opt.textContent = sec;
                        if (prevSec && prevSec.toLowerCase() === sec.toLowerCase()) {
                            opt.selected = true;
                        }
                        sectionSelect.appendChild(opt);
                    });

                    if (studentSelect && Array.isArray(data.students)) {
                        studentSelect.innerHTML = '<option value="">-- Optional: Select Individual Student --</option>';
                        data.students.forEach(function (st) {
                            var opt = document.createElement('option');
                            opt.value = st.id;
                            opt.textContent = st.label;
                            studentSelect.appendChild(opt);
                        });
                    }
                });
        }

        if (classSelect) {
            classSelect.addEventListener('change', refreshSectionsAndStudents);
        }
        if (sessionSelect) {
            sessionSelect.addEventListener('change', refreshSectionsAndStudents);
        }

        var spuFileInput = document.getElementById('spu_file_input');
        if (spuFileInput) {
            spuFileInput.addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    var reader = new FileReader();
                    reader.onload = function (ev) {
                        var previewImg = document.getElementById('spu_preview_img');
                        if (previewImg && ev.target && ev.target.result) {
                            previewImg.src = ev.target.result;
                        }
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }
    });

    function toggleModalById(modalId, show) {
        if (window.jQuery && $('#' + modalId).modal) {
            $('#' + modalId).modal(show ? 'show' : 'hide');
        } else {
            var el = document.getElementById(modalId);
            if (!el) return;
            if (show) {
                el.classList.add('show');
                el.style.display = 'block';
            } else {
                el.classList.remove('show');
                el.style.display = 'none';
            }
        }
    }

    function updateStudentPhotoCellInList(studentId, studentName, photoUrl) {
        var cell = document.getElementById('student-photo-cell-' + studentId);
        if (!cell || !photoUrl) return;
        var img = document.createElement('img');
        img.id = 'student-photo-img-' + studentId;
        img.src = photoUrl;
        img.alt = studentName || 'Student';
        img.style.width = '34px';
        img.style.height = '40px';
        img.style.objectFit = 'cover';
        img.style.borderRadius = '3px';
        img.style.border = '1px solid #cbd5e1';
        cell.innerHTML = '';
        cell.appendChild(img);
    }

    var activePhotoUploadStudentId = null;

    function openSinglePhotoUploadModal(studentId, studentName, scholarNo, currentPhotoSrc) {
        activePhotoUploadStudentId = studentId;
        document.getElementById('spu_student_label').textContent = (studentName || '') + (scholarNo ? ' (Scholar No. ' + scholarNo + ')' : '');
        document.getElementById('spu_preview_img').src = currentPhotoSrc || '{{ asset("assets/backend/images/student.png") }}';
        document.getElementById('spu_file_input').value = '';
        var fb = document.getElementById('spu_feedback_box');
        fb.style.display = 'none';
        fb.innerHTML = '';
        toggleModalById('singlePhotoUploadModal', true);
    }

    function submitSinglePhotoUpload() {
        var fileInput = document.getElementById('spu_file_input');
        var fb = document.getElementById('spu_feedback_box');
        var btn = document.getElementById('spu_submit_btn');

        if (!activePhotoUploadStudentId) return;
        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-warning py-2 px-3 mb-0 small">Please select a JPG, JPEG, or PNG image first.</div>';
            return;
        }

        var formData = new FormData();
        formData.append('student_id', activePhotoUploadStudentId);
        formData.append('photo', fileInput.files[0]);
        formData.append('academic_session', document.getElementById('sessionSelect') ? document.getElementById('sessionSelect').value : '{{ $academicSession }}');

        btn.disabled = true;
        btn.textContent = 'Uploading...';
        fb.style.display = 'none';

        fetch('{{ route("student-id-cards.upload-photo") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: formData
        })
        .then(function (resp) {
            return resp.json().then(function (data) {
                return { ok: resp.ok, data: data };
            });
        })
        .then(function (res) {
            if (!res.ok || !res.data.success) {
                var errMsg = (res.data && res.data.message) ? res.data.message : 'Photo upload failed.';
                if (res.data && res.data.errors && res.data.errors.photo && res.data.errors.photo.length) {
                    errMsg = res.data.errors.photo[0];
                }
                fb.style.display = 'block';
                fb.innerHTML = '<div class="alert alert-danger py-2 px-3 mb-0 small">' + escapeHtml(errMsg) + '</div>';
                return;
            }

            var payload = res.data.data || {};
            if (payload.photo_url) {
                document.getElementById('spu_preview_img').src = payload.photo_url;
                updateStudentPhotoCellInList(payload.student_id, payload.student_name, payload.photo_url);
            }
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-success py-2 px-3 mb-0 small">' + escapeHtml(res.data.message || 'Photo updated.') + '</div>';
        })
        .catch(function () {
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-danger py-2 px-3 mb-0 small">Network error while uploading photograph.</div>';
        })
        .finally(function () {
            btn.disabled = false;
            btn.textContent = 'Upload & Save Photo';
        });
    }

    function openBulkPhotoUploadModal() {
        document.getElementById('bpu_zip_input').value = '';
        document.getElementById('bpu_progress_wrap').style.display = 'none';
        document.getElementById('bpu_progress_bar').style.width = '0%';
        document.getElementById('bpu_progress_pct').textContent = '0%';
        document.getElementById('bpu_feedback_box').style.display = 'none';
        document.getElementById('bpu_feedback_box').innerHTML = '';
        document.getElementById('bpu_summary_wrap').style.display = 'none';
        document.getElementById('bpu_results_tbody').innerHTML = '';
        toggleModalById('bulkPhotoUploadModal', true);
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function submitBulkPhotoUpload() {
        var zipInput = document.getElementById('bpu_zip_input');
        var fb = document.getElementById('bpu_feedback_box');
        var progWrap = document.getElementById('bpu_progress_wrap');
        var progBar = document.getElementById('bpu_progress_bar');
        var progPct = document.getElementById('bpu_progress_pct');
        var progLbl = document.getElementById('bpu_progress_label');
        var sumWrap = document.getElementById('bpu_summary_wrap');
        var tbody = document.getElementById('bpu_results_tbody');
        var btn = document.getElementById('bpu_submit_btn');

        if (!zipInput || !zipInput.files || !zipInput.files.length) {
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-warning py-2 px-3 mb-0 small">Please choose a ZIP file containing student photographs.</div>';
            return;
        }

        fb.style.display = 'none';
        sumWrap.style.display = 'none';
        tbody.innerHTML = '';
        progWrap.style.display = 'block';
        progBar.style.width = '0%';
        progPct.textContent = '0%';
        progLbl.textContent = 'Uploading & processing ZIP...';
        btn.disabled = true;

        var formData = new FormData();
        formData.append('photos_zip', zipInput.files[0]);
        formData.append('academic_session', document.getElementById('sessionSelect') ? document.getElementById('sessionSelect').value : '{{ $academicSession }}');

        var xhr = new XMLHttpRequest();
        xhr.open('POST', '{{ route("student-id-cards.bulk-upload-photos") }}', true);
        xhr.setRequestHeader('X-CSRF-TOKEN', '{{ csrf_token() }}');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('Accept', 'application/json');

        xhr.upload.onprogress = function (ev) {
            if (ev.lengthComputable) {
                var pct = Math.round((ev.loaded / ev.total) * 100);
                progBar.style.width = pct + '%';
                progBar.setAttribute('aria-valuenow', pct);
                progPct.textContent = pct + '%';
                if (pct >= 100) {
                    progLbl.textContent = 'Extracting and matching Scholar Numbers...';
                }
            }
        };

        xhr.onload = function () {
            btn.disabled = false;
            var res = {};
            try { res = JSON.parse(xhr.responseText || '{}'); } catch (e) {}

            if (xhr.status < 200 || xhr.status >= 300 || !res.success) {
                progLbl.textContent = 'Upload failed';
                var errMsg = (res && res.message) ? res.message : 'Bulk photo upload failed.';
                if (res && res.errors && res.errors.photos_zip && res.errors.photos_zip.length) {
                    errMsg = res.errors.photos_zip[0];
                }
                fb.style.display = 'block';
                fb.innerHTML = '<div class="alert alert-danger py-2 px-3 mb-0 small">' + escapeHtml(errMsg) + '</div>';
                return;
            }

            progBar.style.width = '100%';
            progPct.textContent = '100%';
            progLbl.textContent = 'Completed';

            var s = res.summary || {};
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-success py-2 px-3 mb-0 small">' + escapeHtml(res.message || 'Bulk upload completed.') + '</div>';

            document.getElementById('bpu_cnt_uploaded').textContent = 'Uploaded: ' + (s.uploaded_count || 0);
            document.getElementById('bpu_cnt_unmatched').textContent = 'Unmatched Scholar No.: ' + (s.unmatched_count || 0);
            document.getElementById('bpu_cnt_duplicate').textContent = 'Duplicates: ' + (s.duplicate_count || 0);
            document.getElementById('bpu_cnt_failed').textContent = 'Failed: ' + (s.failed_count || 0);

            var rowsHtml = '';
            (s.uploaded || []).forEach(function (item) {
                if (item.student_id && item.photo_url) {
                    updateStudentPhotoCellInList(item.student_id, item.student_name, item.photo_url);
                }
                rowsHtml += '<tr>'
                    + '<td>' + escapeHtml(item.file) + '</td>'
                    + '<td><strong>' + escapeHtml(item.scholar_no) + '</strong></td>'
                    + '<td>' + escapeHtml(item.student_name) + '</td>'
                    + '<td><span class="badge bg-success">Uploaded</span></td>'
                    + '<td class="small text-muted">' + escapeHtml(item.student_image_url || 'Saved') + '</td>'
                    + '</tr>';
            });
            (s.unmatched || []).forEach(function (item) {
                rowsHtml += '<tr>'
                    + '<td>' + escapeHtml(item.file) + '</td>'
                    + '<td>' + escapeHtml(item.scholar_no || '-') + '</td>'
                    + '<td>-</td>'
                    + '<td><span class="badge bg-warning text-dark">Unmatched</span></td>'
                    + '<td class="small text-muted">' + escapeHtml(item.reason) + '</td>'
                    + '</tr>';
            });
            (s.duplicates || []).forEach(function (item) {
                rowsHtml += '<tr>'
                    + '<td>' + escapeHtml(item.file) + '</td>'
                    + '<td>' + escapeHtml(item.scholar_no || '-') + '</td>'
                    + '<td>-</td>'
                    + '<td><span class="badge bg-secondary">Duplicate</span></td>'
                    + '<td class="small text-muted">' + escapeHtml(item.reason) + '</td>'
                    + '</tr>';
            });
            (s.failed || []).forEach(function (item) {
                rowsHtml += '<tr>'
                    + '<td>' + escapeHtml(item.file) + '</td>'
                    + '<td>' + escapeHtml(item.scholar_no || '-') + '</td>'
                    + '<td>-</td>'
                    + '<td><span class="badge bg-danger">Failed</span></td>'
                    + '<td class="small text-muted">' + escapeHtml(item.reason) + '</td>'
                    + '</tr>';
            });

            if (!rowsHtml) {
                rowsHtml = '<tr><td colspan="5" class="text-center text-muted small">No image files found in ZIP.</td></tr>';
            }
            tbody.innerHTML = rowsHtml;
            sumWrap.style.display = 'block';
        };

        xhr.onerror = function () {
            btn.disabled = false;
            progLbl.textContent = 'Upload failed';
            fb.style.display = 'block';
            fb.innerHTML = '<div class="alert alert-danger py-2 px-3 mb-0 small">Network error while uploading ZIP file.</div>';
        };

        xhr.send(formData);
    }
</script>
@endsection
