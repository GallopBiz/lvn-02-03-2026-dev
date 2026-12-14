@extends('backend.layouts.main')
@section('main-container')
@php
    $iaEnabled = !empty($stream_master) && !empty($marksData) && $marksData->contains(function ($marks) {
        $raw = $marks->internal_assessment_marks ?? null;
        if (empty($raw)) {
            return false;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded)) {
            return trim((string) $raw) !== '';
        }
        foreach ($decoded as $val) {
            if ($val !== null && $val !== '') {
                return true;
            }
        }
        return false;
    });
    $practicalEnabled = !empty($stream_master) && !empty($marksData) && $marksData->contains(function ($marks) {
        return (float) ($marks->mark_practical ?? 0) > 0 || !empty($marks->is_absent_pr);
    });
    $marksUrlPrefix = !empty($isStaffMarksUser) ? 'staff/' : '';
@endphp
<style>
    .uperletter {
        text-transform: capitalize;
    }

    .marks-saving-text {
        font-size: 13px;
        color: #555;
        margin-left: 10px;
    }

    .saved-marks-scroll {
        max-height: 520px;
        overflow-y: auto;
    }

</style>

<div class="main-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <div class="breadcrumb d-flex justify-content-between align-items-center">
        <h1 class="me-2">Marks Entry :-</h1>
        @if(!empty($stream_master))
            <div>
                @if(!empty($isStaffMarksUser))
                    @if(empty($stream_master->is_locked))
                        <form action="{{ route('staff.lock-marks-entry', $stream_master->id) }}" method="POST" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn btn-dark" onclick="return confirm('Lock this marks entry? Once locked, it is final for marksheet printing and only Admin can unlock it.');"><i class="fa fa-lock"></i> Lock Entry</button>
                        </form>
                    @else
                        <button type="button" class="btn btn-danger" disabled><i class="fa fa-lock"></i> Entry Locked (Final)</button>
                    @endif
                @else
                    @if(!empty($stream_master->is_locked))
                        <form action="{{ url('unlock-marks-entry/' . $stream_master->id) }}" method="POST" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn btn-warning" onclick="return confirm('Unlock this marks entry for staff editing?');"><i class="fa fa-unlock"></i> Unlock Entry</button>
                        </form>
                    @else
                        <form action="{{ url('lock-marks-entry/' . $stream_master->id) }}" method="POST" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn btn-dark" onclick="return confirm('Lock this marks entry? Once locked, it is final for marksheet printing.');"><i class="fa fa-lock"></i> Lock Entry</button>
                        </form>
                    @endif
                @endif
                <a href="{{ !empty($isStaffMarksUser) ? route('staff.marks') : route('marks') }}" class="btn btn-secondary">Back</a>
            </div>
        @endif
    </div>


    <div class="separator-breadcrumb border-top"></div>
    @if(!empty($stream_master))
    <form id="progress-form" class="p-4 progress-form" onsubmit="handleUpdateData(event)">
        <input type="hidden" @if(!empty($stream_master))  value=" {{ $stream_master->id }}"  @else value="" @endif name="id">
        {{-- <div class="separator-breadcrumb border-top"></div> --}}


        @else
        <form onsubmit="handleSubmitData(event)" id="progress-form" class="p-4 progress-form">
            @endif

            @csrf
            <input type="hidden" id="marks_id" name="marks_id" value="{{ !empty($stream_master) ? $stream_master->id : '' }}">

            <div class="row mb-4">
                <div class="col-lg-6 mb-3">
                    <div class="card h-100">
                        <div class="card-body">
                            <h4 class="mb-3">Select Criteria</h4>

                            <div class="form-group mb-3">
                                <label for="teacher_name">Teacher:</label>
                                <select required name="teacher_name" class="form-control" id="teacher_name" @if (!empty($stream_master) || !empty($isStaffMarksUser)) disabled @endif>
                                    @if(empty($stream_master) && empty($isStaffMarksUser) && count($teacherlist) != 1)
                                        <option value="">-- Please select --</option>
                                    @endif
                                    @if (!empty($stream_master))
                                        {{ $c_stream = $stream_master->teacher_id }}
                                    @endif
                                    @foreach ($teacherlist as $tItem)
                                        <option {{( (!empty($c_stream)) && ($c_stream==$tItem->Teacher->id)) || (!empty($staffEmployeeId) && $staffEmployeeId==$tItem->Teacher->id) || (count($teacherlist) == 1) ? 'selected' : '' }} value="{{ $tItem->Teacher->id }}">{{ $tItem->Teacher->first_name }} {{ $tItem->Teacher->last_name }} - {{ $tItem->Teacher->biometricDetails->ess_emp_code?? '' }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label for="class_name">Class:</label>
                                <select required id="class_name" class="form-control" name="class_name" autocomplete="" @if (!empty($stream_master)) disabled @endif>
                                    @if (!empty($stream_master))
                                        <option value="{{ $classlist->id }}" selected>{{ $classlist->class_name }}</option>
                                    @elseif(!empty($isStaffMarksUser))
                                        @if(count($classlist) != 1)
                                            <option value="">-- Please select --</option>
                                        @endif
                                        @foreach ($classlist as $class)
                                            <option value="{{ $class->id }}" {{ count($classlist) == 1 ? 'selected' : '' }}>{{ $class->class_name }}</option>
                                        @endforeach
                                    @else
                                        <option value="">-- Please select teacher first --</option>
                                    @endif
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label for="section_name">Section:</label>
                                <select required name="section_name" class="form-control" id="section_name" @if (!empty($stream_master)) disabled @endif>
                                    @if (!empty($stream_master))
                                        <option selected value="{{$stream_master->section_name}}">{{$stream_master->section_name}}</option>
                                    @else
                                        <option value="">-- Please select class first --</option>
                                    @endif
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label for="subject_type">Subject Type:</label>
                                <select name="subject_type" class="form-control" id="subject_type" @if (!empty($stream_master)) disabled @endif>
                                    <option value="">-- All Types --</option>
                                    @foreach(['Academic', 'Non Academic', 'Skilled', 'Optional'] as $subjectType)
                                        <option value="{{ $subjectType }}" {{ (!empty($stream_master) && ($stream_master->Subject->subject_type ?? '') === $subjectType) ? 'selected' : '' }}>{{ $subjectType }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label for="subject_name">Subject:</label>
                                <select required name="subject_name" class="form-control" id="subject_name" data-selected-subject="{{ !empty($stream_master) ? $stream_master->subject_id : '' }}" @if (!empty($stream_master)) disabled @endif>
                                    @if (!empty($stream_master))
                                        <option selected value="{{ $stream_master->subject_id }}" data-subject-type="{{ $stream_master->Subject->subject_type ?? '' }}">{{ $stream_master->Subject->subject_name }}</option>
                                    @else
                                        <option value="">-- Please select class first --</option>
                                    @endif
                                </select>
                            </div>

                            @php
                                $isOrphanedEditExam = !empty($stream_master) && empty($stream_master->Exammaster);
                            @endphp
                            <div class="form-group mb-3">
                                <label for="exam_name">Term/Exam:</label>
                                <select required name="exam_name" class="form-control" id="exam_name" @if (!empty($stream_master) && !$isOrphanedEditExam) disabled @endif>
                                    @if (!empty($stream_master) && !$isOrphanedEditExam)
                                        @foreach ($examslist as $exam)
                                            @if ($exam->id == $stream_master->exam_id)
                                                <option selected value="{{ $exam->id }}">{{ $exam->exam_name }}</option>
                                            @endif
                                        @endforeach
                                    @elseif ($isOrphanedEditExam)
                                        @php
                                            $editClassExams = collect($examslist)->filter(function ($exam) use ($stream_master) {
                                                return (string) ($exam->marks_class_id ?? '') === (string) $stream_master->class_id
                                                    || (string) ($exam->class_id ?? '') === (string) $stream_master->class_id;
                                            })->unique('id')->values();
                                            if ($editClassExams->isEmpty()) {
                                                $editClassExams = collect($examslist)->unique('id')->values();
                                            }
                                        @endphp
                                        <option value="">-- Missing Exam (#{{ $stream_master->exam_id }}): Please select valid exam --</option>
                                        @foreach ($editClassExams as $exam)
                                            <option value="{{ $exam->id }}">{{ $exam->exam_name }}</option>
                                        @endforeach
                                    @else
                                        <option value="">-- Please select class first --</option>
                                    @endif
                                </select>
                                @if ($isOrphanedEditExam)
                                    <small class="text-danger font-weight-bold d-block mt-1">
                                        Original exam record (#{{ $stream_master->exam_id }}) was deleted or replaced. Select the matching exam above and click Update to re-link.
                                    </small>
                                @endif
                            </div>

                            <div id="non_academic_notice" class="alert alert-success py-2 px-3 mb-3 d-none">
                                <i class="fa fa-info-circle mr-1"></i>
                                <strong>Non-Academic Subject:</strong> Grade-based entry (options: A, B, C, D). Numerical marks ranges are not required.
                            </div>

                            <div id="academic_marks_config">
                                <div class="row">
                                    <div class="col-md-4 form-group mb-3">
                                        <label for="max_marks_theory">Max Marks (Theory)</label>
                                        <input type="number" class="form-control" id="max_marks_theory" name="max_marks_theory" min="0">
                                    </div>
                                    <div class="col-md-4 form-group mb-3">
                                        <label for="max_marks_practical">Max Marks (Practical)</label>
                                        <input type="number" class="form-control" id="max_marks_practical" name="max_marks_practical" min="0">
                                    </div>
                                    <div class="col-md-4 form-group mb-3">
                                        <label for="max_marks">Max Marks</label>
                                        <input type="number" class="form-control" id="max_marks" name="max_marks" min="0">
                                    </div>
                                </div>
                                <div class="form-group mb-3">
                                    <label>
                                        <input type="checkbox" id="internal_assessment_toggle" {{ $iaEnabled ? 'checked' : '' }}>
                                        Internal Assessment
                                    </label>
                                </div>
                                <div class="form-group mb-3">
                                    <label>
                                        <input type="checkbox" id="practical_marks_toggle" {{ $practicalEnabled ? 'checked' : '' }}>
                                        Practical Marks
                                    </label>
                                </div>
                            </div>
                            <button type="button" class="btn btn-info" id="show_students_btn">Show Students</button>
                            <div id="marks_entry_status" class="alert alert-info mt-3 d-none"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 mb-3">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
                                <h4 class="mb-0">Previously Saved Marks Entry :-</h4>
                                <span id="saved_marks_count_badge" class="badge badge-info p-2 font-weight-bold">Showing {{ count($stream ?? []) }} entries</span>
                            </div>

                            <div class="saved-marks-toolbar mb-3">
                                <div class="input-group">
                                    <input type="text" id="saved_marks_search" class="form-control" placeholder="Search by teacher name or exam name..." autocomplete="off">
                                    <div class="input-group-append">
                                        <button class="btn btn-outline-secondary" type="button" id="clear_saved_marks_search" title="Clear search">
                                            Clear
                                        </button>
                                    </div>
                                </div>
                                @if(!empty($stream) && count($stream))
                                    <div class="d-flex align-items-center flex-wrap mt-2" id="bulk_marks_toolbar">
                                        <label class="mb-0 mr-3">
                                            <input type="checkbox" id="select_all_saved_marks"> Select visible
                                        </label>
                                        <span class="text-muted mr-3" id="bulk_selected_marks_count">0 selected</span>
                                        @canEdit('marks')
                                            <button type="button" class="btn btn-dark btn-sm mr-2" id="bulk_lock_marks_btn" disabled>
                                                <i class="fa fa-lock"></i> Lock Selected
                                            </button>
                                        @endcanEdit
                                        @if(empty($isStaffMarksUser))
                                            @canEdit('marks')
                                            <button type="button" class="btn btn-warning btn-sm" id="bulk_unlock_marks_btn" disabled>
                                                <i class="fa fa-unlock"></i> Unlock Selected
                                            </button>
                                            @endcanEdit
                                        @endif
                                    </div>
                                @endif
                                <div id="active_teacher_filter_banner" class="alert alert-info py-1 px-2 mt-2 mb-0 d-none justify-content-between align-items-center" style="font-size: 0.85rem;">
                                    <div>
                                        <strong>Filtered by Teacher:</strong> <span id="filter_teacher_name_text"></span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" id="toggle_teacher_filter_btn">Show All Entries</button>
                                </div>
                            </div>

                            <div class="table-responsive saved-marks-scroll">
                                <table class="display table table-striped table-bordered" id="another_div">
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                <span class="sr-only">Select</span>
                                            </th>
                                            <th scope="col">S.no.</th>
                                            <th scope="col">Teacher</th>
                                            <th scope="col">Exam Name</th>
                                            <th scope="col">Class</th>
                                            <th scope="col">Section</th>
                                            <th scope="col">Subject</th>
                                            <th scope="col">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @if(!empty($stream) && count($stream))
                                            @php $i = 0; @endphp
                                            @foreach($stream as $streams)
                                                @php
                                                    $tFirstName = $streams->Teacher->first_name ?? '';
                                                    $tLastName = $streams->Teacher->last_name ?? '';
                                                    $tFullName = trim($tFirstName . ' ' . $tLastName);
                                                    $tEmpCode = $streams->Teacher->biometricDetails->ess_emp_code ?? '';
                                                    $isMissingExam = empty($streams->Exammaster) && !empty($streams->exam_id);
                                                    $examName = $streams->Exammaster->exam_name ?? ($isMissingExam ? 'Missing Exam (#' . $streams->exam_id . ')' : '-');
                                                    $className = $streams->Class->class_name ?? '-';
                                                    $sectionName = $streams->section_name ?? '-';
                                                    $subjectName = $streams->Subject->subject_name ?? '-';
                                                @endphp
                                                <tr class="saved-marks-row"
                                                    data-teacher-id="{{ $streams->teacher_id }}"
                                                    data-teacher-name="{{ strtolower($tFullName) }}"
                                                    data-teacher-code="{{ strtolower($tEmpCode) }}"
                                                    data-exam-name="{{ strtolower($examName) }}"
                                                    data-class-id="{{ $streams->class_id }}"
                                                    data-class-name="{{ strtolower($className) }}"
                                                    data-section-name="{{ strtolower($sectionName) }}"
                                                    data-subject-id="{{ $streams->subject_id }}"
                                                    data-subject-name="{{ strtolower($subjectName) }}"
                                                    data-entry-locked="{{ !empty($streams->is_locked) ? 1 : 0 }}"
                                                    data-exam-locked="{{ !empty($streams->Exammaster->is_locked) ? 1 : 0 }}">
                                                    <td>
                                                        <input type="checkbox" class="bulk-mark-entry-checkbox" value="{{ $streams->id }}"
                                                            data-entry-locked="{{ !empty($streams->is_locked) ? 1 : 0 }}"
                                                            data-exam-locked="{{ !empty($streams->Exammaster->is_locked) ? 1 : 0 }}"
                                                            @if(!empty($isStaffMarksUser) && (!empty($streams->is_locked) || !empty($streams->Exammaster->is_locked))) disabled @endif
                                                            aria-label="Select marks entry {{ $streams->id }}">
                                                    </td>
                                                    <td class="saved-marks-sno">{{++$i}}</td>
                                                    <td>
                                                        @if(!empty($tFullName))
                                                            <strong>{{ $tFullName }}</strong>
                                                            @if(!empty($tEmpCode))
                                                                <br><small class="text-muted">Code: {{ $tEmpCode }}</small>
                                                            @endif
                                                        @else
                                                            <span class="text-muted">-</span>
                                                        @endif
                                                    </td>
                                                    <td class="uperletter">
                                                        @if($isMissingExam)
                                                            <span class="badge badge-warning text-dark" title="The linked exam record was deleted or replaced; click Edit to re-link.">
                                                                {{ $examName }}
                                                            </span>
                                                        @else
                                                            {{ $examName }}
                                                        @endif
                                                    </td>
                                                    <td>{{ $className }}</td>
                                                    <td>{{ $sectionName }}</td>
                                                    <td class="uperletter">{{ $subjectName }}</td>
                                                    <td class="d-flex align-items-center saved-row-actions" data-id="{{ $streams->id }}" data-delete-url="{{ url($marksUrlPrefix . 'delete-marks/previosly_saved_marks_entry-' . $streams->id) }}">
                                                        <a class="btn btn-primary m-1" href="{{ url($marksUrlPrefix . 'view-marks') .'/'.$streams->id}}">Edit</a>
                                                        <?php $a = "previosly_saved_marks_entry"."-".$streams->id ; ?>
                                                        @if(!empty($isStaffMarksUser))
                                                            @if(empty($streams->is_locked) && empty($streams->Exammaster->is_locked))
                                                                <button type="button" class="btn btn-dark m-1 lock-row-entry-btn" data-id="{{ $streams->id }}">
                                                                    <i class="fa fa-lock"></i> Lock
                                                                </button>
                                                            @else
                                                                <button type="button" class="btn btn-secondary m-1" disabled>
                                                                    <i class="fa fa-lock"></i> Locked
                                                                </button>
                                                            @endif
                                                        @else
                                                            @if(!empty($streams->is_locked))
                                                                <button type="button" class="btn btn-warning m-1 unlock-row-entry-btn" data-id="{{ $streams->id }}">
                                                                    <i class="fa fa-unlock"></i> Unlock
                                                                </button>
                                                            @else
                                                                <button type="button" class="btn btn-dark m-1 lock-row-entry-btn" data-id="{{ $streams->id }}">
                                                                    <i class="fa fa-lock"></i> Lock
                                                                </button>
                                                                <a class="btn btn-raised ripple btn-danger m-1" href="{{url($marksUrlPrefix . 'delete-marks').'/'.$a}}" onclick="confirmDelete(event)">Delete</a>
                                                            @endif
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr id="no_saved_marks_found_row" style="display: none;">
                                                <td colspan="8" class="text-center text-muted py-3">No matching marks entries found.</td>
                                            </tr>
                                        @else
                                            <tr>
                                                <td colspan="8" class="text-center">No Data Found</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="mb-0">Student Marks</h4>
                        <div class="d-flex align-items-center gap-2">
                            <span id="marks_save_status" class="marks-saving-text d-none">Saving marks...</span>
                            @if(!empty($isStaffMarksUser))
                                <button type="button" id="lock_marks_btn" class="btn btn-dark ms-2 {{ (!empty($stream_master) && empty($stream_master->is_locked)) ? '' : 'd-none' }}">
                                    <i class="fa fa-lock"></i> Lock Marks Entry
                                </button>
                                <span id="locked_badge_indicator" class="badge badge-danger p-2 ms-2 {{ (!empty($stream_master) && !empty($stream_master->is_locked)) ? '' : 'd-none' }}">
                                    <i class="fa fa-lock"></i> Locked (Final)
                                </span>
                            @else
                                @if(!empty($stream_master) && !empty($stream_master->is_locked))
                                    <button type="button" id="admin_unlock_marks_btn" class="btn btn-warning ms-2" data-id="{{ $stream_master->id }}">
                                        <i class="fa fa-unlock"></i> Unlock Entry
                                    </button>
                                @endif
                            @endif
                            <button type="submit" id="marks_submit_btn" class="btn btn-primary ms-2">{{ !empty($stream_master) ? 'Update' : 'Submit' }}</button>
                        </div>
                    </div>
                    <div class="table-responsive" style="width: 100%;">
                        <table class="display table table-striped table-bordered table-full-width" style="width: 100%;">
                            <thead>
                                <tr>
                                    <th scope="col">S.no.</th>
                                    <th scope="col">
                                        <label>
                                            <input type="checkbox" id="isAbsentToggle" class="toggle-checkbox" data-column-index="1"> Is Absent Th
                                        </label>
                                    </th>
                                    <th scope="col" class="practical-column academic-column">
                                        <label>
                                            <input type="checkbox" id="isAbsentPrToggle" class="toggle-checkbox" data-column-index="2"> Is Absent Pr
                                        </label>
                                    </th>
                                    <th scope="col">Scholar no.</th>
                                    <th scope="col">Student Name</th>
                                    <th scope="col">Roll No.</th>
                                    <th scope="col" class="academic-column">Marks (Theory)</th>
                                    <th scope="col" class="practical-column academic-column">Marks (Practical)</th>
                                    @foreach($internalAssessments ?? [] as $assessment)
                                        <th scope="col" class="ia-column academic-column d-none" data-ia-code="{{ $assessment->assessment_code }}">{{ $assessment->assessment_code }}</th>
                                    @endforeach
                                    <th scope="col" class="academic-column">Total Marks</th>
                                    <th scope="col" id="grade_column_header">Over All Grade</th>
                                    {{-- <th scope="col">Result</th> --}}
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody id="studentdatatable">
                                @php $i = 0; @endphp
                                @if(!empty($dailyreport))
                                    @foreach($dailyreport as $listR)
                                        <tr>
                                            <th scope="row">{{++$i}}</th>
                                            <td>{{$listR->Teacher_Name}}</td>
                                            <td>{{$listR->class_name}}</td>
                                            <td>{{$listR->section_name}}</td>
                                            <td>{{$listR->period_meeting}}</td>
                                            <td>{{date('d-m-Y', strtotime($listR->create_date))}}</td>
                                        </tr>
                                    @endforeach
                                @elseif(!empty($stream_master))
                                    @php
                                        $isNonAcademicEntry = !empty($isNonAcademic) || (!empty($stream_master) && preg_match('/non[\s-]*academic/i', $stream_master->Subject->subject_type ?? ''));
                                    @endphp
                                    @foreach ($marksData as $marks )
                                        <tr class="student-row">
                                            <th scope="row">{{++$i}}</th>
                                            <td><input type="checkbox" class="is_absent" @if($marks->is_absent == '1') @checked(true) @endif></td>
                                            <td class="practical-column academic-column {{ $isNonAcademicEntry ? 'd-none' : '' }}"><input type="checkbox" class="is_absent_pr" @if($marks->is_absent_pr == '1') @checked(true) @endif /></td>
                                            <td>
                                                {{ $marks->scholar_no }}
                                                <input type="hidden" class="scholar_no" value="{{ $marks->scholar_no ?? '' }}" />
                                            </td>
                                            <td>{{ $marks->student_name }}</td>
                                            <td>
                                                {{ $marks->roll_no ?? '' }}
                                                <input type="hidden" class="student_id" value="{{ $marks->student_id }}" />
                                                <input type="hidden" class="roll_no" value="{{ $marks->roll_no ?? '' }}" />
                                            </td>
                                            <td class="academic-column {{ $isNonAcademicEntry ? 'd-none' : '' }}"><input type="text" class="form-control mark_theory" value="{{ ($marks->mark_theory !== null && $marks->mark_theory !== '') ? $marks->mark_theory : ($marks->subject_marks ?? '') }}" /></td>
                                            <td class="practical-column academic-column {{ $isNonAcademicEntry ? 'd-none' : '' }}"><input type="text" class="form-control mark_practical" value="{{ ($marks->mark_practical !== null && $marks->mark_practical !== '') ? $marks->mark_practical : '' }}" /></td>
                                            @php
                                                $rawIaMarks = $marks->internal_assessment_marks ?? null;
                                                $decodedIaMarks = is_string($rawIaMarks) ? json_decode($rawIaMarks, true) : $rawIaMarks;
                                                $iaMarks = is_array($decodedIaMarks) ? $decodedIaMarks : [];
                                                $singleIaMark = '';

                                                if (!is_array($decodedIaMarks) && $rawIaMarks !== null && $rawIaMarks !== '') {
                                                    $singleIaMark = $decodedIaMarks ?? $rawIaMarks;
                                                } elseif (count($iaMarks) === 1 && array_keys($iaMarks) === [0]) {
                                                    $singleIaMark = $iaMarks[0];
                                                }
                                            @endphp
                                            @foreach($internalAssessments ?? [] as $assessment)
                                                <td class="ia-column academic-column d-none">
                                                    <input type="number" step="any" min="0" max="5" class="form-control internal_assessment_mark" data-ia-code="{{ $assessment->assessment_code }}" value="{{ $iaMarks[$assessment->assessment_code] ?? ($loop->first ? $singleIaMark : '') }}" />
                                                </td>
                                            @endforeach
                                            <td class="academic-column {{ $isNonAcademicEntry ? 'd-none' : '' }}"><input type="text" class="form-control total_marks" value="{{ ($marks->total_marks !== null && $marks->total_marks !== '') ? $marks->total_marks : ($marks->subject_marks ?? '') }}" readonly /></td>
                                            <td class="grade-cell">
                                                @if($isNonAcademicEntry)
                                                    @php
                                                        $currentGrade = strtoupper(trim((string) ($marks->grade ?? $marks->overall_grade ?? '')));
                                                    @endphp
                                                    <select class="form-control grade grade-dropdown">
                                                        <option value="">-- Select Grade --</option>
                                                        <option value="A" {{ $currentGrade === 'A' ? 'selected' : '' }}>A</option>
                                                        <option value="B" {{ $currentGrade === 'B' ? 'selected' : '' }}>B</option>
                                                        <option value="C" {{ $currentGrade === 'C' ? 'selected' : '' }}>C</option>
                                                        <option value="D" {{ $currentGrade === 'D' ? 'selected' : '' }}>D</option>
                                                    </select>
                                                @else
                                                    <input type="text" class="form-control grade" value="{{ $marks->grade ?? $marks->overall_grade ?? '' }}" readonly />
                                                @endif
                                            </td>
                                            {{-- <td>
                                                <select class="form-control result">
                                                    <option value="">--</option>
                                                    <option value="D" {{ (($marks->result ?? '') == 'D') ? 'selected' : '' }}>D</option>
                                                    <option value="S" {{ (($marks->result ?? '') == 'S') ? 'selected' : '' }}>S</option>
                                                </select>
                                            </td> --}}
                                            <td><button type="button" class="btn btn-danger btn-sm" onclick="deleteRowData(event)">Delete</button></td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr>
                                        <td colspan="12" class="text-center">No Data Found</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>
</div>


<!-- end of main-content -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var select = document.getElementById('teacher_name');
        for (var i = 0; i < select.options.length; i++) {
            select.options[i].innerText = capitalizeFirstLetter(select.options[i].innerText);
        }
    });

    function capitalizeFirstLetter(str) {
        var words = str.toLowerCase().split(' ');
        for (var i = 0; i < words.length; i++) {
            words[i] = words[i].charAt(0).toUpperCase() + words[i].substring(1);
        }
        return words.join(' ');
    }

    $("#reset").on("click", function() {
        $('#progress-form select').each(function(idx, sel) {
            for (let i = 0; i < sel.children.length; i++) {
                sel.children[i].removeAttribute("selected");
            }
        });
        $('#progress-form input').each(function(idx, sel) {
            for (let i = 0; i < sel.children.length; i++) {
                sel.children[i].value = "";
            }
        });
    });

</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var select = document.getElementById('exam_name');
        for (var i = 0; i < select.options.length; i++) {
            select.options[i].innerText = capitalizeFirstLetter(select.options[i].innerText);
        }
    });

    function capitalizeFirstLetter(str) {
        var words = str.toLowerCase().split(' ');
        for (var i = 0; i < words.length; i++) {
            words[i] = words[i].charAt(0).toUpperCase() + words[i].substring(1);
        }
        return words.join(' ');
    }

</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var select = document.getElementById('subject_name');
        if (!select) return;
        var selectedVal = select.value;
        for (var i = 0; i < select.options.length; i++) {
            select.options[i].text = capitalizeFirstLetter(select.options[i].text);
        }
        if (selectedVal) {
            select.value = selectedVal;
        }
    });

    function capitalizeFirstLetter(str) {
        var words = str.toLowerCase().split(' ');
        for (var i = 0; i < words.length; i++) {
            words[i] = words[i].charAt(0).toUpperCase() + words[i].substring(1);
        }
        return words.join(' ');
    }

</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>
<script>
    function confirmDelete(event) {
        event.preventDefault(); // Prevents the default link navigation

        Swal.fire({
            title: 'Are you sure?'
            , text: "You won't be able to revert this!"
            , icon: 'warning'
            , showCancelButton: true
            , confirmButtonColor: '#d33'
            , cancelButtonColor: '#3085d6'
            , confirmButtonText: 'Yes, delete it!'
            , cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                // If the user clicks on "Yes, delete it!", navigate to the delete URL
                window.location.href = event.target.href;
            }
        });
    }

</script>
<script>
    const allExams = @json($examslist);
    const activeInternalAssessments = @json($internalAssessments ?? []);
    const isStaffMarksUser = @json(!empty($isStaffMarksUser));
    const isCurrentMarksEntryLocked = @json(!empty($stream_master->is_locked));
    const hasSavedPracticalMarks = @json($practicalEnabled);
    const gradeRanges = @json($gradeRanges ?? []);
    const subjectMaxMarksMap = @json($subjectMaxMarksMap ?? []);
    const entrySubjectMaxConfig = @json($resolvedSubjectConfig ?? null);
    const isEditMarksMode = @json(!empty($stream_master));
    let hasDirtySubjectMaxMarks = false;

    function resolveSubjectMaxConfig(examId, classId, subjectId) {
        if (isEditMarksMode && entrySubjectMaxConfig && entrySubjectMaxConfig.has_subject_override
            && String(examId || '') === @json((string) ($stream_master->exam_id ?? ''))
            && (!classId || String(classId) === @json((string) ($stream_master->class_id ?? '')))
            && (!subjectId || String(subjectId) === @json((string) ($stream_master->subject_id ?? '')))) {
            return entrySubjectMaxConfig;
        }

        const eId = String(examId || '');
        const cId = String(classId || '');
        const sId = String(subjectId || '');

        if (eId && cId && sId && subjectMaxMarksMap[`${eId}_${cId}_${sId}`]) {
            const sub = subjectMaxMarksMap[`${eId}_${cId}_${sId}`];
            return {
                theory: Number(sub.max_marks_theory || 0),
                practical: Number(sub.max_marks_practical || 0),
                max_marks: Number(sub.max_marks || 0),
                has_subject_override: true
            };
        }

        if (eId && sId && subjectMaxMarksMap[`${eId}_${sId}`]) {
            const sub = subjectMaxMarksMap[`${eId}_${sId}`];
            return {
                theory: Number(sub.max_marks_theory || 0),
                practical: Number(sub.max_marks_practical || 0),
                max_marks: Number(sub.max_marks || 0),
                has_subject_override: true
            };
        }

        const exam = allExams.find(item => String(item.id) === eId);
        if (!exam) {
            return null;
        }

        return {
            theory: Number(exam.max_marks_theory || 0),
            practical: Number(exam.max_marks_practical || 0),
            max_marks: Number(exam.max_marks_theory || 0) + Number(exam.max_marks_practical || 0),
            has_subject_override: false
        };
    }

    function updateSubjectMaxMarksCache(examId, classId, subjectId, maxMarksObj) {
        if (!examId || !subjectId || !maxMarksObj) return;
        const payload = {
            max_marks_theory: Number(maxMarksObj.max_marks_theory || 0),
            max_marks_practical: Number(maxMarksObj.max_marks_practical || 0),
            max_marks: Number(maxMarksObj.max_marks || 0)
        };
        if (classId) {
            subjectMaxMarksMap[`${examId}_${classId}_${subjectId}`] = payload;
        }
        if (entrySubjectMaxConfig
            && String(examId) === @json((string) ($stream_master->exam_id ?? ''))
            && String(subjectId) === @json((string) ($stream_master->subject_id ?? ''))) {
            entrySubjectMaxConfig.theory = payload.max_marks_theory;
            entrySubjectMaxConfig.practical = payload.max_marks_practical;
            entrySubjectMaxConfig.max_marks = payload.max_marks;
            entrySubjectMaxConfig.has_subject_override = true;
        }
    }

    function resetExamMaxMarks() {
        hasDirtySubjectMaxMarks = false;
        $('#max_marks_theory').val('');
        $('#max_marks_practical').val('');
        $('#max_marks').val('');
        $('.total_marks').removeAttr('data-max');
    }

    function setExamMaxMarks(examId) {
        const exam = allExams.find(item => String(item.id) === String(examId));
        const classId = $('#class_name').val();
        const subjectId = $('#subject_name').val();
        const resolved = resolveSubjectMaxConfig(examId, classId, subjectId);

        if (!resolved && !exam) {
            resetExamMaxMarks();
            return;
        }

        hasDirtySubjectMaxMarks = false;
        const theory = Number(resolved?.theory ?? exam?.max_marks_theory ?? 0);
        const practical = Number(resolved?.practical ?? exam?.max_marks_practical ?? 0);
        let total = theory + practical;
        if (isInternalAssessmentEnabled()) {
            total = 100;
        } else if (total <= 0 && resolved?.has_subject_override && Number(resolved.max_marks || 0) > 0) {
            total = Number(resolved.max_marks);
        }

        $('#max_marks_theory').val((theory > 0 || resolved?.has_subject_override) ? theory : '');
        $('#max_marks_practical').val((practical > 0 || resolved?.has_subject_override) ? practical : '');
        $('#max_marks').val(total || '');
        $('#practical_marks_toggle').prop('checked', practical > 0 || hasSavedPracticalMarks);
        togglePracticalColumns();

        if (total > 0) {
            $('.total_marks').attr('data-max', total);
        } else {
            $('.total_marks').removeAttr('data-max');
        }

        if (exam) {
            applyExamLockState(exam);
        }

        $('.student-row').each(function () {
            recalculateStudentTotal($(this));
        });
    }

    function refreshTotalMaxMarks() {
        const theory = Number($('#max_marks_theory').val() || 0);
        const practical = isPracticalEnabled() ? Number($('#max_marks_practical').val() || 0) : 0;
        let total = theory + practical;
        if (isInternalAssessmentEnabled()) {
            total = 100;
        }

        $('#max_marks').val(total || '');
        if (total > 0) {
            $('.total_marks').attr('data-max', total);
        } else {
            $('.total_marks').removeAttr('data-max');
        }
    }

    function numericValue(value) {
        const parsed = parseFloat(value);
        return isNaN(parsed) ? 0 : parsed;
    }

    function isPracticalEnabled() {
        return $('#practical_marks_toggle').is(':checked');
    }

    function selectedExam() {
        const examId = $('#exam_name').val();
        return allExams.find(item => String(item.id) === String(examId)) || null;
    }

    function isPtExam() {
        const exam = selectedExam();
        return exam && /\bPT\s*[-]?\s*[12]\b/i.test(String(exam.exam_name || ''));
    }

    function roundHalfUp(value) {
        const val = Number(value);
        if (isNaN(val)) return 0;
        const absVal = Math.abs(val);
        const roundedVal = Math.round(absVal * 10000) / 10000;
        const decimal = roundedVal - Math.floor(roundedVal);
        const roundedDecimal = Math.round(decimal * 10000) / 10000;
        const result = (roundedDecimal < 0.5) ? Math.floor(roundedVal) : Math.ceil(roundedVal);
        return (val < 0) ? -result : result;
    }

    function roundMark(value) {
        return roundHalfUp(value);
    }

    function convertPtMarksToFivePoint(obtainedMarks) {
        return obtainedMarks;
    }

    function selectedClassName() {
        return $('#class_name option:selected').text().trim();
    }

    function selectedSubjectType() {
        const opt = $('#subject_name option:selected');
        return opt.attr('data-subject-type') || opt.data('subject-type') || '';
    }

    function isNonAcademicSelected() {
        @if(!empty($stream_master))
            return @json(!empty($isNonAcademic));
        @endif
        const type = selectedSubjectType();
        return /non[\s-]*academic/i.test(type);
    }

    function renderGradeSelectHtml(selectedGrade = '') {
        const s = String(selectedGrade || '').toUpperCase().trim();
        return `
            <select class="form-control grade grade-dropdown">
                <option value="">-- Select Grade --</option>
                <option value="A" ${s === 'A' ? 'selected' : ''}>A</option>
                <option value="B" ${s === 'B' ? 'selected' : ''}>B</option>
                <option value="C" ${s === 'C' ? 'selected' : ''}>C</option>
                <option value="D" ${s === 'D' ? 'selected' : ''}>D</option>
            </select>
        `;
    }

    function renderGradeInputHtml(gradeVal = '') {
        return `<input type="text" class="form-control grade" value="${escapeHtml(gradeVal)}" readonly />`;
    }

    function updateNonAcademicUiState() {
        const isNonAcad = isNonAcademicSelected();

        $('#non_academic_notice').toggleClass('d-none', !isNonAcad);
        $('#academic_marks_config').toggleClass('d-none', isNonAcad);

        $('.academic-column').toggleClass('d-none', isNonAcad);
        if (!isNonAcad) {
            toggleInternalAssessmentColumns();
            togglePracticalColumns();
            $('#grade_column_header').text('Over All Grade');
        } else {
            $('#grade_column_header').text('Grade (A, B, C, D)');
        }

        $('#studentdatatable .student-row').each(function () {
            const row = $(this);
            let gradeCell = row.find('.grade-cell');
            if (!gradeCell.length) {
                gradeCell = row.find('.grade').parent();
                gradeCell.addClass('grade-cell');
            }

            const currentGradeVal = row.find('.grade').val() || '';

            if (isNonAcad) {
                if (!row.find('.grade').is('select')) {
                    gradeCell.html(renderGradeSelectHtml(currentGradeVal));
                }
            } else {
                if (row.find('.grade').is('select')) {
                    gradeCell.html(renderGradeInputHtml(''));
                    recalculateStudentTotal(row);
                }
            }
        });
    }

    function normalizeSubjectType(subjectType) {
        return String(subjectType || '').trim().toLowerCase();
    }

    function selectedSubjectTypeFilter() {
        return $('#subject_type').val() || '';
    }

    function filterSubjectDropdownByType() {
        @if(!empty($stream_master))
            return;
        @endif
        const selectedType = normalizeSubjectType(selectedSubjectTypeFilter());
        $('#subject_name option').each(function () {
            const optionType = normalizeSubjectType($(this).data('subject-type') || '');
            const isPlaceholder = $(this).val() === '';
            const shouldShow = isPlaceholder || !selectedType || optionType === selectedType;
            $(this).toggle(shouldShow);
        });

        const selectedOption = $('#subject_name option:selected');
        if (selectedOption.length && selectedType && normalizeSubjectType(selectedOption.data('subject-type')) !== selectedType && selectedOption.val() !== '') {
            $('#subject_name').val('');
        }

        const visibleNonEmpty = $('#subject_name option').filter(function () {
            return $(this).val() !== '' && $(this).css('display') !== 'none';
        });
        if (visibleNonEmpty.length === 1 && !$('#subject_name').val()) {
            $('#subject_name').val(visibleNonEmpty.first().val());
        }
    }

    function gradeFromMaster(totalMarks) {
        let maxMarks = numericValue($('#max_marks').val());
        if (isInternalAssessmentEnabled() || maxMarks <= 0) {
            if (isInternalAssessmentEnabled()) {
                maxMarks = 100;
            } else {
                const theory = numericValue($('#max_marks_theory').val());
                const practical = isPracticalEnabled() ? numericValue($('#max_marks_practical').val()) : 0;
                maxMarks = theory + practical;
                if (maxMarks <= 0) {
                    const exam = selectedExam();
                    if (exam) {
                        maxMarks = Number(exam.max_marks_theory || 0) + Number(exam.max_marks_practical || 0);
                    }
                }
            }
        }
        if (maxMarks <= 0) {
            maxMarks = 100;
        }
        const rawPercentage = (maxMarks > 0) ? (totalMarks / maxMarks) * 100 : totalMarks;
        const percentage = roundHalfUp(rawPercentage);

        if (!gradeRanges || gradeRanges.length === 0) {
            return '';
        }

        const sortedRanges = [...gradeRanges].sort((a, b) => Number(b.min_per || 0) - Number(a.min_per || 0));

        for (let i = 0; i < sortedRanges.length; i++) {
            const range = sortedRanges[i];
            const min = Number(range.min_per || 0);
            const max = Number(range.max_per || 100);
            if (percentage >= min && percentage <= max) {
                return range.grade || '';
            }
        }

        for (let i = 0; i < sortedRanges.length; i++) {
            const range = sortedRanges[i];
            const min = Number(range.min_per || 0);
            if (percentage >= min) {
                return range.grade || '';
            }
        }

        const lowestRange = sortedRanges[sortedRanges.length - 1];
        if (lowestRange && Number(lowestRange.min_per || 0) <= 0) {
            return lowestRange.grade || 'E';
        }

        return 'E';
    }

    function recalculateStudentTotal(row) {
        if (isNonAcademicSelected()) {
            return;
        }
        const theoryVal = row.find('.mark_theory').val()?.trim();
        const practicalVal = isPracticalEnabled() ? row.find('.mark_practical').val()?.trim() : '';
        const isTheoryEntered = theoryVal !== undefined && theoryVal !== '';
        const isPracticalEntered = isPracticalEnabled() && practicalVal !== undefined && practicalVal !== '';
        let anyIaEntered = false;
        let internalAssessmentTotal = 0;
        if (isInternalAssessmentEnabled()) {
            row.find('.internal_assessment_mark').each(function () {
                const val = $(this).val()?.trim();
                if (val !== undefined && val !== '') {
                    anyIaEntered = true;
                    internalAssessmentTotal += numericValue(val);
                }
            });
        }

        const hasAnyMark = isTheoryEntered || isPracticalEntered || anyIaEntered;
        if (!hasAnyMark) {
            row.find('.total_marks').val('');
            row.find('.grade').val('');
            return;
        }

        const theory = isTheoryEntered ? numericValue(theoryVal) : 0;
        const practical = isPracticalEntered ? numericValue(practicalVal) : 0;
        const rawTotal = theory + practical + internalAssessmentTotal;
        const total = roundHalfUp(rawTotal);
        row.find('.total_marks').val(total);
        row.find('.grade').val(gradeFromMaster(total));
    }

    function resetMarksEntryStatus() {
        $('#marks_entry_status').addClass('d-none').removeClass('alert-warning alert-info').addClass('alert-info').html('');
        $('#show_students_btn').prop('disabled', false);
        $('#marks_submit_btn').prop('disabled', false);
        applyMarksEntryLockState();
    }

    function applyMarksEntryLockState() {
        if (!isCurrentMarksEntryLocked) {
            return;
        }

        $('#marks_entry_status')
            .removeClass('d-none alert-info alert-warning')
            .addClass('alert-danger')
            .html('<div class="d-flex align-items-center"><i class="fa fa-lock fa-2x me-3 text-danger"></i><div><strong>Marks Entry Locked:</strong> This marks entry is finalized and ready for marksheet printing. Editing is disabled. Only Admin can unlock this entry.</div></div>');
        $('#show_students_btn').prop('disabled', false);
        $('#marks_submit_btn').prop('disabled', true).addClass('d-none');
        $('#lock_marks_btn').addClass('d-none');
        $('#locked_badge_indicator').removeClass('d-none');
        $('#studentdatatable').find('input, select, button').prop('disabled', true);
    }

    function applyStudentAbsentState(row) {
        const isAbsent = row.find('.is_absent').is(':checked');
        const isAbsentPr = row.find('.is_absent_pr').is(':checked');

        row.find('.mark_theory').prop('disabled', isAbsent || isCurrentMarksEntryLocked);
        if (isAbsent) {
            row.find('.mark_theory').val('');
        }

        row.find('.mark_practical').prop('disabled', isAbsentPr || isCurrentMarksEntryLocked);
        if (isAbsentPr) {
            row.find('.mark_practical').val('');
        }

        row.find('.internal_assessment_mark, .grade-dropdown').prop('disabled', isCurrentMarksEntryLocked);

        recalculateStudentTotal(row);
    }

    function applyExamLockState(exam) {
        if (!isStaffMarksUser || !exam || Number(exam.is_locked || 0) !== 1) {
            return;
        }

        $('#marks_entry_status')
            .removeClass('d-none alert-info')
            .addClass('alert-warning')
            .html('This exam is locked. Please contact admin to unlock it before editing or deleting marks.');
        $('#show_students_btn').prop('disabled', true);
        $('#marks_submit_btn').prop('disabled', true);
    }

    function isInternalAssessmentEnabled() {
        return $('#internal_assessment_toggle').is(':checked');
    }

    function toggleInternalAssessmentColumns() {
        $('.ia-column').toggleClass('d-none', !isInternalAssessmentEnabled());
        refreshTotalMaxMarks();
        $('.student-row').each(function () {
            recalculateStudentTotal($(this));
        });
    }

    function togglePracticalColumns() {
        $('.practical-column').toggleClass('d-none', !isPracticalEnabled());
        if (!isPracticalEnabled()) {
            $('.mark_practical').val('');
            $('.is_absent_pr').prop('checked', false);
            $('#isAbsentPrToggle').prop('checked', false);
        }
        $('.student-row').each(function () {
            recalculateStudentTotal($(this));
        });
    }

    function internalAssessmentCells() {
        return activeInternalAssessments.map((assessment) => `
            <td class="ia-column ${isInternalAssessmentEnabled() ? '' : 'd-none'}">
                <input type="number" step="any" min="0" max="5" class="form-control internal_assessment_mark" data-ia-code="${assessment.assessment_code}" value="" />
            </td>
        `).join('');
    }

    function collectInternalAssessmentMarks(row) {
        const marks = {};
        if (!isInternalAssessmentEnabled()) {
            return marks;
        }

        row.find('.internal_assessment_mark').each(function () {
            const input = $(this);
            marks[input.attr('data-ia-code')] = input.val();
        });

        return marks;
    }

    function ajaxErrorMessage(xhr) {
        return xhr.responseJSON?.message
            || xhr.responseJSON?.errors?.[Object.keys(xhr.responseJSON?.errors || {})[0]]?.[0]
            || xhr.responseText
            || "Marks could not be saved. Please try again.";
    }

    function maxMarksAlert() {
        alert('Entered marks should not be greater than maximum marks.');
    }

    function iaMaxMarksAlert() {
        alert('Internal Assessment (IA) marks cannot be greater than 5.');
    }

    function validateObtainedMarks() {
        if (isNonAcademicSelected()) {
            return true;
        }
        const maxTheory = numericValue($('#max_marks_theory').val());
        const maxPractical = numericValue($('#max_marks_practical').val());
        const maxTotal = numericValue($('#max_marks').val());
        let isValid = true;
        let iaExceeded = false;

        $('#studentdatatable').find('.student-row').each(function () {
            const row = $(this);
            const theory = numericValue(row.find('.mark_theory').val());
            const practical = isPracticalEnabled() ? numericValue(row.find('.mark_practical').val()) : 0;

            if ((maxTheory > 0 && theory > maxTheory)
                || (isPracticalEnabled() && maxPractical > 0 && practical > maxPractical)
                || (maxTotal > 0 && theory + practical > maxTotal)) {
                isValid = false;
                return false;
            }

            if (isInternalAssessmentEnabled()) {
                row.find('.internal_assessment_mark').each(function () {
                    const val = numericValue($(this).val());
                    if (val > 5) {
                        isValid = false;
                        iaExceeded = true;
                        return false;
                    }
                });
                if (!isValid) return false;
            }
        });

        if (!isValid) {
            if (iaExceeded) {
                iaMaxMarksAlert();
            } else {
                maxMarksAlert();
            }
        }

        return isValid;
    }
</script>
<script>
    let currentTeacherFilter = {
        active: false,
        teacherId: '',
        teacherName: '',
        assignedClassIds: [],
        assignedSubjectIds: [],
        assignments: []
    };
    let isTeacherFilterBypassed = false;

    function escapeHtml(text) {
        if (!text) return '';
        return $('<div>').text(text).html();
    }

    function filterSavedMarksEntries() {
        const rawSearchQuery = ($('#saved_marks_search').val() || '').trim().toLowerCase();
        const rows = $('#another_div tbody tr.saved-marks-row');
        const totalRowsCount = rows.length;

        if (totalRowsCount === 0) {
            return;
        }

        const hasTeacherFilter = currentTeacherFilter.active && !isTeacherFilterBypassed && !!currentTeacherFilter.teacherId;

        if (hasTeacherFilter) {
            $('#active_teacher_filter_banner').removeClass('d-none').addClass('d-flex');
            $('#filter_teacher_name_text').text(currentTeacherFilter.teacherName);
            $('#toggle_teacher_filter_btn').text('Show All Entries');
        } else if (currentTeacherFilter.active && isTeacherFilterBypassed) {
            $('#active_teacher_filter_banner').removeClass('d-none').addClass('d-flex');
            $('#filter_teacher_name_text').html(`<span class="text-muted">${escapeHtml(currentTeacherFilter.teacherName)} (Filter paused)</span>`);
            $('#toggle_teacher_filter_btn').text('Apply Teacher Filter');
        } else {
            $('#active_teacher_filter_banner').addClass('d-none').removeClass('d-flex');
        }

        let visibleCount = 0;

        rows.each(function () {
            const row = $(this);
            const rowTeacherId = String(row.data('teacher-id') || '');
            const rowTeacherName = String(row.data('teacher-name') || '');
            const rowTeacherCode = String(row.data('teacher-code') || '');
            const rowExamName = String(row.data('exam-name') || '');
            const rowClassId = String(row.data('class-id') || '');
            const rowClassName = String(row.data('class-name') || '');
            const rowSectionName = String(row.data('section-name') || '');
            const rowSubjectId = String(row.data('subject-id') || '');
            const rowSubjectName = String(row.data('subject-name') || '');

            let matchesTeacher = true;
            if (hasTeacherFilter) {
                const matchesId = (rowTeacherId !== '' && rowTeacherId === String(currentTeacherFilter.teacherId));
                let matchesAssignment = false;
                if (currentTeacherFilter.assignments && currentTeacherFilter.assignments.length > 0) {
                    matchesAssignment = currentTeacherFilter.assignments.some(function (asgn) {
                        return String(asgn.class_id) === rowClassId && String(asgn.subject_id) === rowSubjectId;
                    });
                } else if (currentTeacherFilter.assignedClassIds.length > 0 && currentTeacherFilter.assignedSubjectIds.length > 0) {
                    matchesAssignment = currentTeacherFilter.assignedClassIds.includes(rowClassId) &&
                                        currentTeacherFilter.assignedSubjectIds.includes(rowSubjectId);
                }
                matchesTeacher = matchesId || matchesAssignment;
            }

            let matchesSearch = true;
            if (rawSearchQuery !== '') {
                const searchHaystack = `${rowTeacherName} ${rowTeacherCode} ${rowExamName} ${rowClassName} ${rowSectionName} ${rowSubjectName}`.toLowerCase();
                matchesSearch = searchHaystack.includes(rawSearchQuery);
            }

            if (matchesTeacher && matchesSearch) {
                visibleCount++;
                row.show();
                row.find('.saved-marks-sno').text(visibleCount);
            } else {
                row.hide();
            }
        });

        if (visibleCount === 0) {
            $('#no_saved_marks_found_row').show();
        } else {
            $('#no_saved_marks_found_row').hide();
        }

        if (hasTeacherFilter || rawSearchQuery !== '') {
            $('#saved_marks_count_badge').text(`Showing ${visibleCount} of ${totalRowsCount} entries`);
        } else {
            $('#saved_marks_count_badge').text(`Showing ${totalRowsCount} entries`);
        }

        refreshBulkMarksSelection();
    }

    function refreshBulkMarksSelection() {
        const selected = $('.bulk-mark-entry-checkbox:checked');
        const selectedLockable = selected.filter(function () {
            return $(this).attr('data-entry-locked') !== '1' &&
                (!isStaffMarksUser || $(this).attr('data-exam-locked') !== '1');
        });
        const selectedUnlockable = selected.filter(function () {
            return $(this).attr('data-entry-locked') === '1';
        });
        const visibleSelectable = $('.bulk-mark-entry-checkbox:visible:not(:disabled)');
        const visibleSelected = visibleSelectable.filter(':checked');

        $('#bulk_selected_marks_count').text(`${selected.length} selected`);
        $('#bulk_lock_marks_btn').prop('disabled', selectedLockable.length === 0);
        $('#bulk_unlock_marks_btn').prop('disabled', selectedUnlockable.length === 0);
        $('#select_all_saved_marks')
            .prop('checked', visibleSelectable.length > 0 && visibleSelected.length === visibleSelectable.length)
            .prop('indeterminate', visibleSelected.length > 0 && visibleSelected.length < visibleSelectable.length);
    }

    function updateBulkMarksEntryRow(marksIds, isLocked) {
        marksIds.forEach(function (marksId) {
            const checkbox = $('.bulk-mark-entry-checkbox').filter(function () {
                return String(this.value) === String(marksId);
            });
            const row = checkbox.closest('tr');
            if (!row.length) return;

            const examLocked = checkbox.attr('data-exam-locked') === '1';
            const cell = row.find('.saved-row-actions');
            row.attr('data-entry-locked', isLocked ? '1' : '0');
            checkbox.attr('data-entry-locked', isLocked ? '1' : '0').prop('checked', false);
            if (isStaffMarksUser) {
                checkbox.prop('disabled', isLocked || examLocked);
            }

            cell.find('.lock-row-entry-btn, .unlock-row-entry-btn, .bulk-lock-state-btn').remove();
            if (isLocked) {
                cell.find('a[href*="delete-marks/"]').remove();
                if (isStaffMarksUser) {
                    cell.append('<button type="button" class="btn btn-secondary m-1 bulk-lock-state-btn" disabled><i class="fa fa-lock"></i> Locked</button>');
                } else {
                    cell.append(`<button type="button" class="btn btn-warning m-1 unlock-row-entry-btn" data-id="${marksId}"><i class="fa fa-unlock"></i> Unlock</button>`);
                }
            } else {
                if (isStaffMarksUser && examLocked) {
                    cell.append('<button type="button" class="btn btn-secondary m-1 bulk-lock-state-btn" disabled><i class="fa fa-lock"></i> Locked</button>');
                } else {
                    cell.append(`<button type="button" class="btn btn-dark m-1 lock-row-entry-btn" data-id="${marksId}"><i class="fa fa-lock"></i> Lock</button>`);
                }
                if (!isStaffMarksUser && !cell.find('a[href*="delete-marks/"]').length) {
                    const deleteUrl = cell.attr('data-delete-url');
                    cell.append(`<a class="btn btn-raised ripple btn-danger m-1" href="${escapeHtml(deleteUrl)}" onclick="confirmDelete(event)">Delete</a>`);
                }
            }
        });

        refreshBulkMarksSelection();
    }

    $(document).on('change', '.bulk-mark-entry-checkbox', refreshBulkMarksSelection);

    $(document).on('change', '#select_all_saved_marks', function () {
        const shouldSelect = $(this).prop('checked');
        $('.bulk-mark-entry-checkbox:visible:not(:disabled)').prop('checked', shouldSelect);
        refreshBulkMarksSelection();
    });

    $(document).on('click', '#bulk_lock_marks_btn, #bulk_unlock_marks_btn', function () {
        const action = this.id === 'bulk_lock_marks_btn' ? 'lock' : 'unlock';
        const selected = $('.bulk-mark-entry-checkbox:checked').filter(function () {
            const entryLocked = $(this).attr('data-entry-locked') === '1';
            return action === 'lock'
                ? !entryLocked && (!isStaffMarksUser || $(this).attr('data-exam-locked') !== '1')
                : entryLocked;
        });
        const marksIds = selected.map(function () {
            return this.value;
        }).get();

        if (!marksIds.length) return;

        const operation = action === 'lock' ? 'lock' : 'unlock';
        if (!confirm(`Are you sure you want to ${operation} ${marksIds.length} selected marks entr${marksIds.length === 1 ? 'y' : 'ies'}?`)) {
            return;
        }

        const button = $(this);
        button.prop('disabled', true);
        $.ajax({
            url: action === 'lock'
                ? "{{ url($marksUrlPrefix . 'bulk-lock-marks-entries') }}"
                : "{{ url('bulk-unlock-marks-entries') }}",
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                'Accept': 'application/json'
            },
            data: { marks_ids: marksIds },
            dataType: 'json',
            success: function (response) {
                updateBulkMarksEntryRow(response.updated_ids || [], action === 'lock');
                toastr.success(response.message || `Selected marks entries ${operation}ed successfully.`, 'Success');
            },
            error: function (xhr) {
                toastr.error(ajaxErrorMessage(xhr), `Error ${action === 'lock' ? 'Locking' : 'Unlocking'} Marks`);
            },
            complete: function () {
                refreshBulkMarksSelection();
            }
        });
    });

    $(document).on('input keyup', '#saved_marks_search', function () {
        filterSavedMarksEntries();
    });

    $(document).on('click', '#clear_saved_marks_search', function () {
        $('#saved_marks_search').val('');
        filterSavedMarksEntries();
    });

    $(document).on('click', '#toggle_teacher_filter_btn', function () {
        isTeacherFilterBypassed = !isTeacherFilterBypassed;
        filterSavedMarksEntries();
    });

    function deleteRowData(e) {
        const elm = e.target.parentElement.parentElement;
        elm.remove();
    }
        let currentClassAssignments = [];
        let isSyncingDropdowns = false;
        let hasLoadedMarksStudents = false;

        function isSelectedClassNurseryToTen() {
            const classText = ($('#class_name option:selected').text() || '').trim().toLowerCase();
            if (!classText || classText.indexOf('please select') !== -1 || classText.indexOf('no classes') !== -1) {
                return false;
            }
            if (/\b(nursery|pre[\s-]*nursery|lkg|ukg|kg[\s-]*1|kg[\s-]*2|kg)\b/i.test(classText)) {
                return true;
            }
            const digitMatch = classText.match(/\d+/);
            if (digitMatch) {
                const level = parseInt(digitMatch[0], 10);
                return level >= 1 && level <= 10;
            }
            return ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x'].indexOf(classText) !== -1;
        }

        function refreshLoadedStudentsForSelection() {
            if (!hasLoadedMarksStudents || !isSelectedClassNurseryToTen()) {
                return;
            }
            const teacherId = $('#teacher_name').val();
            const classId = $('#class_name').val();
            const sectionName = $('#section_name').val();
            const subjectId = $('#subject_name').val();
            const examId = $('#exam_name').val();

            if (!teacherId || !classId || !sectionName || !subjectId || !examId) {
                $("#studentdatatable").html('<tr><td colspan="12" class="text-center">No Data Found</td></tr>');
                return;
            }
            showStudentData();
        }

        document.getElementById("teacher_name").addEventListener("change", (e) => {
            hasLoadedMarksStudents = false;
            let teacher = e.target.value;
            let teacherText = $("#teacher_name option:selected").text().trim();
            let token = document.getElementsByName("_token")[0].value;

            if (!teacher) {
                currentTeacherFilter = {
                    active: false,
                    teacherId: '',
                    teacherName: '',
                    assignedClassIds: [],
                    assignedSubjectIds: [],
                    assignments: []
                };
                isTeacherFilterBypassed = false;
                filterSavedMarksEntries();

                $('#class_name').html('<option value="">-- Please select teacher first --</option>');
                $('#subject_name').html('<option value="">-- Please select class first --</option>');
                $('#section_name').html('<option value="">-- Please select class first --</option>');
                $('#exam_name').html('<option value="">-- Please select class first --</option>');
                currentClassAssignments = [];
                return;
            }

            currentTeacherFilter.active = true;
            currentTeacherFilter.teacherId = String(teacher);
            currentTeacherFilter.teacherName = teacherText;
            currentTeacherFilter.assignedClassIds = [];
            currentTeacherFilter.assignedSubjectIds = [];
            currentTeacherFilter.assignments = [];
            isTeacherFilterBypassed = false;
            filterSavedMarksEntries();

            $.ajax({
                data: {
                    teacher: teacher
                },
                url: "{{ url($marksUrlPrefix . 'getteachersdata') }}",
                headers: {
                    'X-CSRF-TOKEN': token
                },
                method: "POST",
                dataType: 'json',
                success: function(data) {
                    currentTeacherFilter.assignedClassIds = (data['classes'] || []).map(function(c) { return String(c.id || c.class_id); });
                    currentTeacherFilter.assignedSubjectIds = (data['subjects'] || []).map(function(s) { return String(s.id || s.subject_id); });
                    currentTeacherFilter.assignments = data['assignments'] || [];
                    filterSavedMarksEntries();

                    // Handle classes dropdown - display ONLY assigned classes
                    const classes = data['classes'] || [];
                    $('#class_name').html('');

                    if (classes.length === 1) {
                        const singleClass = classes[0];
                        const classId = singleClass.id || singleClass.class_id;
                        const className = singleClass.class_name || (singleClass.class ? singleClass.class.class_name : '');
                        $('#class_name').append('<option value="' + classId + '" selected>' + className + '</option>');
                        // Auto-select single valid class option and trigger cascade
                        $('#class_name').val(classId).trigger('change');
                    } else if (classes.length > 1) {
                        $('#class_name').append('<option value="">-- Please select --</option>');
                        for (let i = 0; i < classes.length; i++) {
                            const cls = classes[i];
                            const classId = cls.id || cls.class_id;
                            const className = cls.class_name || (cls.class ? cls.class.class_name : '');
                            $('#class_name').append('<option value="' + classId + '">' + className + '</option>');
                        }
                        $('#section_name').html('<option value="">-- Please select class first --</option>');
                        $('#subject_name').html('<option value="">-- Please select class first --</option>');
                        $('#exam_name').html('<option value="">-- Please select class first --</option>');
                    } else {
                        $('#class_name').html('<option value="">-- No classes assigned --</option>');
                        $('#section_name').html('<option value="">-- No classes assigned --</option>');
                        $('#subject_name').html('<option value="">-- No classes assigned --</option>');
                        $('#exam_name').html('<option value="">-- No classes assigned --</option>');
                    }
                },
                error: function(xhr, status, error) {
                    console.error(error);
                }
            });
        });

        function loadTeacherClassAssignments(classId, preferredSection = '', preferredSubject = '') {
            const teacher = $("#teacher_name").val();
            let token = document.getElementsByName("_token")[0].value;

            $('#subject_name').html('<option value="">-- Loading subjects... --</option>');
            $('#section_name').html('<option value="">-- Loading sections... --</option>');

            if (!teacher || !classId) {
                $('#section_name').html('<option value="">-- Please select class first --</option>');
                $('#subject_name').html('<option value="">-- Please select class first --</option>');
                return;
            }

            $.ajax({
                data: {
                    teacher: teacher,
                    class_name: classId
                },
                url: "{{ url($marksUrlPrefix . 'getteachersandsubject') }}",
                headers: {
                    'X-CSRF-TOKEN': token
                },
                method: "POST",
                dataType: 'json',
                success: function(data) {
                    currentClassAssignments = data.assignments || [];
                    const sections = data.sections || [];
                    const subjects = data.subjects || [];

                    // Populate Section dropdown - only assigned sections
                    $('#section_name').html('');
                    if (sections.length === 1) {
                        $('#section_name').append('<option value="' + sections[0] + '" selected>' + sections[0] + '</option>');
                    } else if (sections.length > 1) {
                        $('#section_name').append('<option value="">-- Please select --</option>');
                        for (let i = 0; i < sections.length; i++) {
                            const sec = sections[i];
                            const isSel = (preferredSection && preferredSection === sec) ? ' selected' : '';
                            $('#section_name').append('<option value="' + sec + '"' + isSel + '>' + sec + '</option>');
                        }
                    } else {
                        $('#section_name').html('<option value="">-- No sections assigned --</option>');
                    }

                    // Populate Subject dropdown - only assigned subjects for this class
                    $('#subject_name').html('');
                    if (subjects.length === 1) {
                        const sObj = subjects[0].subject || subjects[0];
                        const sId = subjects[0].subject_id || sObj.id;
                        const sName = capitalizeFirstLetter(sObj.subject_name);
                        const sType = sObj.subject_type || '';
                        $('#subject_name').append('<option value="' + sId + '" data-subject-type="' + sType + '" selected>' + sName + '</option>');
                    } else if (subjects.length > 1) {
                        $('#subject_name').append('<option value="">-- Please select --</option>');
                        for (let i = 0; i < subjects.length; i++) {
                            const sub = subjects[i];
                            const sObj = sub.subject || sub;
                            const sId = sub.subject_id || sObj.id;
                            const sName = capitalizeFirstLetter(sObj.subject_name);
                            const sType = sObj.subject_type || '';
                            const isSel = (preferredSubject && String(preferredSubject) === String(sId)) ? ' selected' : '';
                            $('#subject_name').append('<option value="' + sId + '" data-subject-type="' + sType + '"' + isSel + '>' + sName + '</option>');
                        }
                    } else {
                        $('#subject_name').html('<option value="">-- No subjects assigned --</option>');
                    }

                    // Interdependent auto-filtering:
                    // If section is already auto-selected (single section), filter subjects for that section
                    if ($('#section_name').val()) {
                        filterSubjectsByCurrentSection();
                    } else if ($('#subject_name').val()) {
                        // If subject is already auto-selected (single subject), filter sections for that subject
                        filterSectionsByCurrentSubject();
                    }

                    filterSubjectDropdownByType();
                    updateNonAcademicUiState();
                    if (!isNonAcademicSelected() && $('#exam_name').val()) {
                        setExamMaxMarks($('#exam_name').val());
                    }
                    checkMarksEntryStatus();
                },
                error: function(xhr, status, error) {
                    console.error(error);
                }
            });
        }

        function filterSubjectsByCurrentSection() {
            if (isSyncingDropdowns) return;
            isSyncingDropdowns = true;

            try {
                const selectedSection = $('#section_name').val();
                const classId = $('#class_name').val();
                const currentSub = $('#subject_name').val();

                if (!classId || !currentClassAssignments.length) return;

                let validAssignments = currentClassAssignments;
                if (selectedSection) {
                    validAssignments = validAssignments.filter(function(a) {
                        return String(a.class_id) === String(classId) && (a.section_name === selectedSection || a.section_name === 'All');
                    });
                }

                const subMap = {};
                validAssignments.forEach(function(a) {
                    subMap[a.subject_id] = { id: a.subject_id, subject_name: a.subject_name, subject_type: a.subject_type };
                });
                const validSubs = Object.values(subMap);

                $('#subject_name').html('');
                if (validSubs.length === 1) {
                    $('#subject_name').append('<option value="' + validSubs[0].id + '" data-subject-type="' + validSubs[0].subject_type + '" selected>' + capitalizeFirstLetter(validSubs[0].subject_name) + '</option>');
                } else if (validSubs.length > 1) {
                    $('#subject_name').append('<option value="">-- Please select --</option>');
                    validSubs.forEach(function(s) {
                        const sel = (currentSub && String(currentSub) === String(s.id)) ? ' selected' : '';
                        $('#subject_name').append('<option value="' + s.id + '" data-subject-type="' + s.subject_type + '"' + sel + '>' + capitalizeFirstLetter(s.subject_name) + '</option>');
                    });
                } else {
                    $('#subject_name').html('<option value="">-- No subjects assigned for this section --</option>');
                }

                filterSubjectDropdownByType();
                updateNonAcademicUiState();
            } finally {
                isSyncingDropdowns = false;
            }
        }

        function filterSectionsByCurrentSubject() {
            if (isSyncingDropdowns) return;
            isSyncingDropdowns = true;

            try {
                const selectedSubject = $('#subject_name').val();
                const classId = $('#class_name').val();
                const currentSec = $('#section_name').val();

                if (!classId || !currentClassAssignments.length) return;

                let validAssignments = currentClassAssignments;
                if (selectedSubject) {
                    validAssignments = validAssignments.filter(function(a) {
                        return String(a.class_id) === String(classId) && String(a.subject_id) === String(selectedSubject);
                    });
                }

                const secMap = {};
                validAssignments.forEach(function(a) {
                    secMap[a.section_name] = true;
                });
                const validSecs = Object.keys(secMap);

                $('#section_name').html('');
                if (validSecs.length === 1) {
                    $('#section_name').append('<option value="' + validSecs[0] + '" selected>' + validSecs[0] + '</option>');
                } else if (validSecs.length > 1) {
                    $('#section_name').append('<option value="">-- Please select --</option>');
                    validSecs.forEach(function(sec) {
                        const sel = (currentSec && currentSec === sec) ? ' selected' : '';
                        $('#section_name').append('<option value="' + sec + '"' + sel + '>' + sec + '</option>');
                    });
                } else {
                    $('#section_name').html('<option value="">-- No sections assigned for this subject --</option>');
                }
            } finally {
                isSyncingDropdowns = false;
            }
        }

        $(document).ready(function() {
            @if(!empty($stream_master) && !empty($stream_master->teacher_id))
                const editTeacherId = "{{ $stream_master->teacher_id }}";
                const editTeacherText = "{{ !empty($stream_master->Teacher) ? trim($stream_master->Teacher->first_name . ' ' . $stream_master->Teacher->last_name) : '' }}";
                currentTeacherFilter.active = true;
                currentTeacherFilter.teacherId = String(editTeacherId);
                currentTeacherFilter.teacherName = editTeacherText;
                currentTeacherFilter.assignedClassIds = ["{{ $stream_master->class_id }}"];
                currentTeacherFilter.assignedSubjectIds = ["{{ $stream_master->subject_id }}"];
                currentTeacherFilter.assignments = [{
                    class_id: "{{ $stream_master->class_id }}",
                    subject_id: "{{ $stream_master->subject_id }}",
                    section_name: "{{ $stream_master->section_name }}"
                }];
                filterSavedMarksEntries();

                let token = document.getElementsByName("_token")[0].value;
                $.ajax({
                    data: { teacher: editTeacherId },
                    url: "{{ url($marksUrlPrefix . 'getteachersdata') }}",
                    headers: { 'X-CSRF-TOKEN': token },
                    method: "POST",
                    dataType: 'json',
                    success: function(data) {
                        currentTeacherFilter.assignedClassIds = (data['classes'] || []).map(function(c) { return String(c.id || c.class_id); });
                        currentTeacherFilter.assignedSubjectIds = (data['subjects'] || []).map(function(s) { return String(s.id || s.subject_id); });
                        currentTeacherFilter.assignments = data['assignments'] || [];
                        filterSavedMarksEntries();
                    }
                });
            @else
                // Auto-select Teacher if only 1 valid teacher option exists
                const teacherSelect = $("#teacher_name");
                const validTeacherOpts = teacherSelect.find("option").filter(function() { return $(this).val() !== ""; });
                if (validTeacherOpts.length === 1 && !teacherSelect.val()) {
                    teacherSelect.val(validTeacherOpts.first().val());
                }

                if (teacherSelect.val()) {
                    document.getElementById("teacher_name").dispatchEvent(new Event("change"));
                } else {
                    filterSavedMarksEntries();
                }
            @endif
        });
        function checkMarksEntryStatus() {
            @if(!empty($stream_master))
                return;
            @endif
            const teacherName = $("#teacher_name").val();
            const className = $("#class_name").val();
            const sectionName = $("#section_name").val();
            const examName = $("#exam_name").val();
            const subjectName = $("#subject_name").val();
            let token = document.getElementsByName("_token")[0].value;

            resetMarksEntryStatus();
            if (!teacherName || !className || !sectionName || !examName || !subjectName) {
                return;
            }

            $.ajax({
                data: {
                    teacher_name: teacherName,
                    class_name: className,
                    section_name: sectionName,
                    exam_name: examName,
                    subject_name: subjectName
                },
                url: "{{ url($marksUrlPrefix . 'check-marks-entry-status') }}",
                headers: {
                    'X-CSRF-TOKEN': token
                },
                method: "POST",
                dataType: 'json',
                success: function(data) {
                    if (data.is_entry_locked) {
                        $('#marks_entry_status')
                            .removeClass('d-none alert-info alert-warning')
                            .addClass('alert-danger')
                            .html(`<strong><i class="fa fa-lock"></i> Marks Entry Locked:</strong> ${data.message} <a href="${data.edit_url}" class="alert-link btn btn-sm btn-info ms-2">View Locked Marks</a>`);
                        $('#show_students_btn').prop('disabled', false);
                        $('#marks_submit_btn').prop('disabled', true).addClass('d-none');
                        $('#lock_marks_btn').addClass('d-none');
                        $('#locked_badge_indicator').removeClass('d-none');
                        toastr.info("This marks entry is locked and finalized for marksheet printing.", "Entry Locked");
                        return;
                    }

                    if (data.is_exam_locked) {
                        $('#marks_entry_status')
                            .removeClass('d-none alert-info')
                            .addClass('alert-warning')
                            .html(data.message);
                        $('#show_students_btn').prop('disabled', true);
                        $('#marks_submit_btn').prop('disabled', true);
                        $("#studentdatatable").html('<tr><td colspan="12" class="text-center">Exam is locked. Contact admin to unlock.</td></tr>');
                        toastr.warning(data.message, "Exam Locked");
                        return;
                    }

                    if (data.exists) {
                        $('#marks_entry_status')
                            .removeClass('d-none alert-info')
                            .addClass('alert-warning')
                            .html(`${data.message} <a href="${data.edit_url}" class="alert-link btn btn-sm btn-primary ms-2">Open Existing Entry to Update or Lock</a>`);
                        $('#show_students_btn').prop('disabled', false);
                        $('#marks_id').val(data.marks_id);
                        if (isStaffMarksUser) {
                            $('#lock_marks_btn').removeClass('d-none');
                        }
                        toastr.info(data.message, "Entry Exists");
                    }
                },
                error: function(xhr, status, error) {
                    console.error(error);
                }
            });
        }
        function showStudentData() {
            var iso2 = $("#class_name").val();
            var section_name = $("#section_name").val();
            var subject_id = $("#subject_name").val();
            var exam_id = $("#exam_name").val();
            var teacher_id = $("#teacher_name").val();
            let token = document.getElementsByName("_token")[0].value;

            if (!teacher_id) {
                toastr.error("Please select a Teacher first.", "Required");
                return;
            }
            if (!iso2) {
                toastr.error("Please select a Class first.", "Required");
                return;
            }
            if (!section_name) {
                toastr.error("Please select a Section first.", "Required");
                return;
            }
            if (!subject_id) {
                toastr.error("Please select a Subject first.", "Required");
                return;
            }
            if (!exam_id) {
                toastr.error("Please select a Term/Exam first.", "Required");
                return;
            }

            const btn = $('#show_students_btn');
            hasLoadedMarksStudents = true;
            btn.prop('disabled', true).text('Loading Students...');

            $.ajax({
                data: {
                    class: iso2,
                    section_name: section_name,
                    subject_id: subject_id,
                    exam_name: exam_id,
                    teacher_name: teacher_id
                },
                url: "{{url($marksUrlPrefix . 'class-studentdata')}}",
                headers: {
                    'X-CSRF-TOKEN': token
                },
                method: "POST",
                dataType: 'json',
                success: function(data) {
                    btn.prop('disabled', false).text('Show Students');
                    if (!data || !data.students || data.students.length === 0) {
                        const emptyMsg = isSelectedClassNurseryToTen()
                            ? 'No eligible students found for the selected Class, Section & Subject.'
                            : 'No active students found for the selected Class & Section.';
                        $("#studentdatatable").html('<tr><td colspan="12" class="text-center text-muted fw-bold p-3">' + emptyMsg + '</td></tr>');
                        toastr.warning(emptyMsg, "No Students");
                        return;
                    }
                    let rows = '';
                    const isNonAcad = isNonAcademicSelected();
                    data.students.forEach((item, index) => {
                        rows += `
                        <tr class="student-row">
                            <td>${index + 1}</td>
                            <td><input type="checkbox" class="is_absent" /></td>
                            <td class="practical-column academic-column ${isNonAcad ? 'd-none' : ''}"><input type="checkbox" class="is_absent_pr" /></td>
                            <td>
                                ${item.scholar_no || ''}
                                <input type="hidden" class="scholar_no" value="${item.scholar_no || ''}" />
                            </td>
                            <td>${item.student_name}</td>
                            <td>
                                ${item.roll_no || ''}
                                <input type="hidden" class="student_id" value="${item.id}" />
                                <input type="hidden" class="roll_no" value="${item.roll_no || ''}" />
                            </td>
                            <td class="academic-column ${isNonAcad ? 'd-none' : ''}"><input type="text" class="form-control mark_theory" value="" /></td>
                            <td class="practical-column academic-column ${isNonAcad ? 'd-none' : ''}"><input type="text" class="form-control mark_practical" value="" /></td>
                            ${internalAssessmentCells()}
                            <td class="academic-column ${isNonAcad ? 'd-none' : ''}"><input type="text" class="form-control total_marks" value="" readonly /></td>
                            <td class="grade-cell">${isNonAcad ? renderGradeSelectHtml('') : renderGradeInputHtml('')}</td>
                            <td><button type="button" class="btn btn-danger btn-sm" onclick="deleteRowData(event)">Delete</button></td>
                        </tr>`;
                    });

                    $("#studentdatatable").html(rows);
                    if (!isNonAcad) {
                        if (!hasDirtySubjectMaxMarks) {
                            setExamMaxMarks($("#exam_name").val());
                        }
                        toggleInternalAssessmentColumns();
                        togglePracticalColumns();
                        $('.student-row').each(function () {
                            recalculateStudentTotal($(this));
                        });
                    } else {
                        updateNonAcademicUiState();
                    }
                    $('#studentdatatable .student-row').each(function () {
                        applyStudentAbsentState($(this));
                    });
                    toastr.success(`Loaded ${data.students.length} student(s).`, "Success");
                },
                error: function(xhr, status, error) {
                    btn.prop('disabled', false).text('Show Students');
                    console.error(error);
                    $("#studentdatatable").html('<tr><td colspan="12" class="text-center text-danger p-3">Error loading student data. Please try again.</td></tr>');
                    toastr.error(ajaxErrorMessage(xhr), "Error Loading Students");
                }
            });
        }
        $('#class_name').on('change', function() {
            hasLoadedMarksStudents = false;
            var classId = $(this).val();
            const examDropdown = document.getElementById('exam_name');

            // Clear previous options
            examDropdown.innerHTML = '<option value="">-- Please select --</option>';
            resetExamMaxMarks();
            resetMarksEntryStatus();
            $("#subject_name").removeData('selected-subject');
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
            $("#studentdatatable").html('<tr><td colspan="12" class="text-center">No Data Found</td></tr>');

            if (!classId) {
                $('#exam_name').html('<option value="">-- Please select class first --</option>');
                $('#section_name').html('<option value="">-- Please select class first --</option>');
                $('#subject_name').html('<option value="">-- Please select class first --</option>');
                return;
            }

            // Filter exams based on selected class ID
            const filteredExams = allExams.filter(exam => String(exam.marks_class_id) === String(classId) || String(exam.class_id) === String(classId));
            const uniqueExams = [];
            const seenExamIds = new Set();
            filteredExams.forEach(exam => {
                if (!seenExamIds.has(String(exam.id))) {
                    seenExamIds.add(String(exam.id));
                    uniqueExams.push(exam);
                }
            });

            // Populate the exam dropdown - auto-select if single valid option exists
            examDropdown.innerHTML = '';
            if (uniqueExams.length === 1) {
                const option = document.createElement('option');
                option.value = uniqueExams[0].id;
                option.textContent = capitalizeFirstLetter(uniqueExams[0].exam_name);
                option.selected = true;
                examDropdown.appendChild(option);
                setExamMaxMarks(uniqueExams[0].id);
            } else if (uniqueExams.length > 1) {
                examDropdown.innerHTML = '<option value="">-- Please select --</option>';
                uniqueExams.forEach(exam => {
                    const option = document.createElement('option');
                    option.value = exam.id;
                    option.textContent = capitalizeFirstLetter(exam.exam_name);
                    examDropdown.appendChild(option);
                });
            } else {
                examDropdown.innerHTML = '<option value="">-- No exams found --</option>';
            }

            // Load sections and subjects for this class
            loadTeacherClassAssignments(classId);
        });

        $('#section_name').on('change', function() {
            filterSubjectsByCurrentSection();
            checkMarksEntryStatus();
            refreshLoadedStudentsForSelection();
        });

        $('#subject_name').on('change', function() {
            const subjectId = $(this).val();
            $("#subject_name").data('selected-subject', subjectId);
            filterSectionsByCurrentSubject();
            updateNonAcademicUiState();
            if (!isNonAcademicSelected()) {
                setExamMaxMarks($("#exam_name").val());
            }
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
            checkMarksEntryStatus();
            refreshLoadedStudentsForSelection();
        });

        $('#exam_name').on('change', function() {
            setExamMaxMarks($(this).val());
            checkMarksEntryStatus();
        });

        @if(!empty($stream_master))
            setExamMaxMarks("{{ $stream_master->exam_id }}");
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
        @endif
        $('#max_marks_theory, #max_marks_practical').on('input', function() {
            hasDirtySubjectMaxMarks = true;
            if ($(this).attr('id') === 'max_marks_practical') {
                const practicalVal = Number($(this).val() || 0);
                const shouldShowPractical = practicalVal > 0;
                if ($('#practical_marks_toggle').is(':checked') !== shouldShowPractical) {
                    $('#practical_marks_toggle').prop('checked', shouldShowPractical);
                    togglePracticalColumns();
                }
            }
            refreshTotalMaxMarks();
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
        });
        $('#max_marks').on('input', function() {
            hasDirtySubjectMaxMarks = true;
            const total = Number($(this).val() || 0);
            if (total > 0) {
                $('.total_marks').attr('data-max', total);
            } else {
                $('.total_marks').removeAttr('data-max');
            }
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
        });

        $('#subject_type').on('change', function () {
            filterSubjectDropdownByType();
            updateNonAcademicUiState();
            checkMarksEntryStatus();
        });

        $('#internal_assessment_toggle').on('change', toggleInternalAssessmentColumns);
        $('#practical_marks_toggle').on('change', function () {
            if (!isPracticalEnabled() && Number($('#max_marks_practical').val() || 0) > 0) {
                hasDirtySubjectMaxMarks = true;
                $('#max_marks_practical').val(0);
            }
            togglePracticalColumns();
            refreshTotalMaxMarks();
            $('.student-row').each(function () {
                recalculateStudentTotal($(this));
            });
        });
        toggleInternalAssessmentColumns();
        togglePracticalColumns();
        $('#studentdatatable .student-row').each(function () {
            applyStudentAbsentState($(this));
        });
        applyMarksEntryLockState();
        filterSubjectDropdownByType();
        updateNonAcademicUiState();
        @if(!empty($stream_master))
            $('#subject_name').val('{{ $stream_master->subject_id }}');
        @endif
        $('#show_students_btn').on('click', () => {
             showStudentData();
        })
        $(document).on('input', '.mark_theory, .mark_practical, .internal_assessment_mark', function() {
            if (!validateObtainedMarks()) {
                $(this).val('');
            }
            recalculateStudentTotal($(this).closest('tr'));
        });
        $(document).on('change', '#studentdatatable .is_absent', function() {
            applyStudentAbsentState($(this).closest('.student-row'));
        });
        $(document).on('change', '#studentdatatable .is_absent_pr', function() {
            applyStudentAbsentState($(this).closest('.student-row'));
        });
        $(document).on('focus', '.mark_theory, .mark_practical, .internal_assessment_mark', function() {
            if (typeof this.select === 'function') {
                this.select();
            }
        });
        window.addEventListener('keydown', function(event) {
            const fieldSelector = '.mark_theory, .mark_practical, .internal_assessment_mark, .grade-dropdown';
            const directions = {
                ArrowLeft: { horizontal: -1 },
                ArrowRight: { horizontal: 1 },
                ArrowUp: { vertical: -1 },
                ArrowDown: { vertical: 1 }
            };
            const key = event.key || {
                37: 'ArrowLeft',
                38: 'ArrowUp',
                39: 'ArrowRight',
                40: 'ArrowDown'
            }[event.keyCode];
            const direction = directions[key];
            const currentField = event.target instanceof Element ? event.target.closest(fieldSelector) : null;
            if (!direction || !currentField) return;

            event.preventDefault();
            event.stopPropagation();

            const isEditableAndVisible = function(field) {
                return !field.disabled
                    && !field.readOnly
                    && field.getClientRects().length > 0
                    && window.getComputedStyle(field).visibility !== 'hidden';
            };
            const rows = Array.from(document.querySelectorAll('#studentdatatable .student-row'))
                .filter(row => row.getClientRects().length > 0);
            const currentRow = currentField.closest('.student-row');
            const visibleFields = Array.from(document.querySelectorAll('#studentdatatable ' + fieldSelector))
                .filter(isEditableAndVisible);
            const currentFieldIndex = visibleFields.indexOf(currentField);
            const rowIndex = rows.indexOf(currentRow);
            if (currentFieldIndex < 0 || rowIndex < 0) return;

            let targetField;
            if (direction.horizontal) {
                targetField = visibleFields[currentFieldIndex + direction.horizontal];
            } else {
                const targetRow = rows[rowIndex + direction.vertical];
                if (targetRow) {
                    const targetFields = Array.from(targetRow.querySelectorAll(fieldSelector))
                        .filter(isEditableAndVisible);
                    const fieldType = currentField.classList.contains('internal_assessment_mark')
                        ? currentField.dataset.iaCode
                        : currentField.classList.contains('grade-dropdown')
                            ? 'grade-dropdown'
                            : currentField.classList.contains('mark_practical')
                                ? 'mark_practical'
                                : 'mark_theory';
                    targetField = targetFields.find(field => {
                        if (currentField.classList.contains('internal_assessment_mark')) {
                            return field.classList.contains('internal_assessment_mark')
                                && field.dataset.iaCode === fieldType;
                        }
                        return field.classList.contains(fieldType);
                    });
                }
            }

            if (targetField) {
                targetField.focus();
                if (typeof targetField.select === 'function') {
                    targetField.select();
                }
            }
        }, true);
        $(document).on('input change', '.total_marks', function() {
            if (isNonAcademicSelected()) return;
            const row = $(this).closest('tr');
            const rounded = roundHalfUp($(this).val());
            $(this).val(rounded);
            row.find('.grade').val(gradeFromMaster(rounded));
        });
        function setMarksSaving(isSaving) {
            const submitBtn = $('#marks_submit_btn');
            submitBtn.prop('disabled', isSaving);
            submitBtn.text(isSaving ? 'Saving...' : 'Submit');
            $('#marks_save_status').toggleClass('d-none', !isSaving);
        }
        $('#isAbsentToggle').on('change', (e) => {
            let bodydata = document.getElementById("studentdatatable").children
            for (var i = 0; i < bodydata.length; i++) {
                var row = bodydata[i];
                row.children[1].children[0].checked = e.target.checked
                applyStudentAbsentState($(row));
            }
        })
        $('#isAbsentPrToggle').on('change', (e) => {
            let bodydata = document.getElementById("studentdatatable").children;
            for (var i = 0; i < bodydata.length; i++) {
                var row = bodydata[i];
                const chk = row.querySelector('.is_absent_pr');
                if (chk) {
                    chk.checked = e.target.checked;
                    applyStudentAbsentState($(row));
                }
            }
        });
    function handleSubmitData(event) {
        event.preventDefault();
        if (!validateObtainedMarks()) {
            return;
        }
        let token = document.getElementsByName("_token")[0].value;
        let data = [];
        let bodydata = document.getElementById("studentdatatable").children;
        let studentData = [];
        const isNonAcad = isNonAcademicSelected();
        $('#studentdatatable').find('.student-row').each(function () {
            const row = $(this);
            const studentId = row.find('.student_id').val();
            const rollNo = row.find('.roll_no').val();
            const scholarNo = row.find('.scholar_no').val();
            const markTheory = isNonAcad ? 0 : row.find('.mark_theory').val();
            const markPractical = (!isNonAcad && isPracticalEnabled()) ? row.find('.mark_practical').val() : 0;
            const totalMarks = isNonAcad ? 0 : row.find('.total_marks').val();
            const grade = row.find('.grade').val() || '';
            const result = '';
            const internalAssessments = isNonAcad ? {} : collectInternalAssessmentMarks(row);
            const isAbsent = row.find('.is_absent').is(':checked') ? 1 : 0;
            const isAbsentPr = (!isNonAcad && isPracticalEnabled() && row.find('.is_absent_pr').is(':checked')) ? 1 : 0;

            studentData.push({
                student_id: studentId,
                roll_no: rollNo,
                scholar_no: scholarNo,
                mark_theory: markTheory,
                mark_practical: markPractical,
                total_marks: totalMarks,
                grade: grade,
                result: result,
                internal_assessments: internalAssessments,
                internal_assessment_marks: JSON.stringify(internalAssessments),
                is_absent: isAbsent,
                is_absent_pr: isAbsentPr
            });
        });
        let postData = {
            teacher_name: $("#teacher_name").val(),
            class_name: $("#class_name").val(),
            section_name: $("#section_name").val(),
            exam_name: $("#exam_name").val(),
            subject_name: $("#subject_name").val(),
            max_marks_theory: isNonAcad ? 0 : $("#max_marks_theory").val(),
            max_marks_practical: (isNonAcad || !isPracticalEnabled()) ? 0 : $("#max_marks_practical").val(),
            max_marks: isNonAcad ? 0 : ($("#max_marks").val() || (Number($("#max_marks_theory").val() || 0) + ((isPracticalEnabled() ? Number($("#max_marks_practical").val() || 0) : 0)))),
            students: studentData
        };
        $.ajax({
            data: JSON.stringify(postData)
            , url: "{{url($marksUrlPrefix . 'save-marks')}}"
            , headers: {
                'X-CSRF-TOKEN': token
            }
            , method: "POST"
            , contentType: "application/json; charset=utf-8"
            , dataType: 'json'
            , beforeSend: function() {
                setMarksSaving(true);
            }
            , complete: function() {
                setMarksSaving(false);
            }
            , success: function(response) {
                if (response.status === "success") {
                    hasDirtySubjectMaxMarks = false;
                    if (response.subject_max_marks) {
                        updateSubjectMaxMarksCache(postData.exam_name, postData.class_name, postData.subject_name, response.subject_max_marks);
                    }
                    toastr.success("Marks saved successfully.", "Success");
                    if (response.marks_id) {
                        $('#marks_id').val(response.marks_id);
                        if (isStaffMarksUser) {
                            $('#lock_marks_btn').removeClass('d-none');
                        }
                    }
                    if (response.redirect_url) {
                        setTimeout(() => {
                            window.location.href = response.redirect_url;
                        }, 1200);
                    }
                } else {
                    console.error("Unexpected response format.");
                }
            },

            error: function(xhr, status, error) {
                console.error(error);
                toastr.error(ajaxErrorMessage(xhr), "Error");
            }
        });
    }

    function handleUpdateData(event) {
        event.preventDefault();
        if (!$('#exam_name').prop('disabled') && !$('#exam_name').val()) {
            toastr.error("Please select a valid Term/Exam before updating.", "Required");
            return;
        }
        if (!validateObtainedMarks()) {
            return;
        }
        let token = document.getElementsByName("_token")[0].value;
        let data = [];
        let bodydata = document.getElementById("studentdatatable").children;
        let studentData = [];
        const isNonAcad = isNonAcademicSelected();
        $('#studentdatatable').find('.student-row').each(function () {
            const row = $(this);
            const studentId = row.find('.student_id').val();
            const rollNo = row.find('.roll_no').val();
            const scholarNo = row.find('.scholar_no').val();
            const markTheory = isNonAcad ? 0 : row.find('.mark_theory').val();
            const markPractical = (!isNonAcad && isPracticalEnabled()) ? row.find('.mark_practical').val() : 0;
            const totalMarks = isNonAcad ? 0 : row.find('.total_marks').val();
            const grade = row.find('.grade').val() || '';
            const result = '';
            const internalAssessments = isNonAcad ? {} : collectInternalAssessmentMarks(row);
            const isAbsent = row.find('.is_absent').is(':checked') ? 1 : 0;
            const isAbsentPr = (!isNonAcad && isPracticalEnabled() && row.find('.is_absent_pr').is(':checked')) ? 1 : 0;

            studentData.push({
                student_id: studentId,
                roll_no: rollNo,
                scholar_no: scholarNo,
                mark_theory: markTheory,
                mark_practical: markPractical,
                total_marks: totalMarks,
                grade: grade,
                result: result,
                internal_assessments: internalAssessments,
                internal_assessment_marks: JSON.stringify(internalAssessments),
                is_absent: isAbsent,
                is_absent_pr: isAbsentPr
            });
        });
        let postData = {
            marks_id: $("#marks_id").val(),
            teacher_name: $("#teacher_name").val() || "{{ !empty($stream_master) ? $stream_master->teacher_id : '' }}",
            class_name: $("#class_name").val() || "{{ !empty($stream_master) ? $stream_master->class_id : '' }}",
            section_name: $("#section_name").val() || "{{ !empty($stream_master) ? $stream_master->section_name : '' }}",
            exam_name: $("#exam_name").val() || "{{ !empty($stream_master) ? $stream_master->exam_id : '' }}",
            subject_name: $("#subject_name").val() || "{{ !empty($stream_master) ? $stream_master->subject_id : '' }}",
            max_marks_theory: isNonAcad ? 0 : $("#max_marks_theory").val(),
            max_marks_practical: (isNonAcad || !isPracticalEnabled()) ? 0 : $("#max_marks_practical").val(),
            max_marks: isNonAcad ? 0 : ($("#max_marks").val() || (Number($("#max_marks_theory").val() || 0) + ((isPracticalEnabled() ? Number($("#max_marks_practical").val() || 0) : 0)))),
            students: studentData
        };
        $.ajax({
            data: JSON.stringify(postData)
            , url: "{{url($marksUrlPrefix . 'store-marks')}}"
            , headers: {
                'X-CSRF-TOKEN': token
            }
            , method: "POST"
            , contentType: "application/json; charset=utf-8"
            , dataType: 'json'
            , beforeSend: function() {
                setMarksSaving(true);
            }
            , complete: function() {
                setMarksSaving(false);
            }
            , success: function(response) {
                if (response.status === "success") {
                    hasDirtySubjectMaxMarks = false;
                    if (response.subject_max_marks) {
                        updateSubjectMaxMarksCache(postData.exam_name, postData.class_name, postData.subject_name, response.subject_max_marks);
                    }
                    toastr.success("Marks updated successfully.", "Success");
                    if (isStaffMarksUser && !isCurrentMarksEntryLocked) {
                        $('#lock_marks_btn').removeClass('d-none');
                    }
                } else {
                    console.error("Unexpected response format.");
                }
            },

            error: function(xhr, status, error) {
                console.error(error);
                toastr.error(ajaxErrorMessage(xhr), "Error");
            }
        });
    }

    $(document).on('click', '#lock_marks_btn', function(e) {
        e.preventDefault();

        const marksId = $('#marks_id').val() || "{{ !empty($stream_master) ? $stream_master->id : '' }}";
        const selectedClassText = $('#class_name option:selected').val() ? $('#class_name option:selected').text().trim() : '';
        const className = selectedClassText || "{{ !empty($stream_master) ? ($className ?? '') : '' }}";
        const sectionName = $('#section_name').val() || "{{ !empty($stream_master) ? $stream_master->section_name : '' }}";
        const selectedSubjectText = $('#subject_name option:selected').val() ? $('#subject_name option:selected').text().trim() : '';
        const subjectName = selectedSubjectText || "{{ !empty($stream_master) ? ($stream_master->Subject->subject_name ?? '') : '' }}";

        const msg = `Are you sure you want to lock marks entry for:\n\n` +
            `• Class: ${className}\n` +
            `• Section: ${sectionName}\n` +
            `• Subject: ${subjectName}\n\n` +
            `Locking indicates marks entry is complete and ready for marksheet printing.\n` +
            `Once locked, you will no longer be able to modify these marks, and ONLY ADMIN can unlock them.\n\n` +
            `Proceed to lock?`;

        if (!confirm(msg)) {
            return;
        }

        const token = document.getElementsByName("_token")[0].value;
        const postData = {
            marks_id: marksId,
            class_name: $('#class_name').val() || "{{ !empty($stream_master) ? $stream_master->class_id : '' }}",
            section_name: $('#section_name').val() || "{{ !empty($stream_master) ? $stream_master->section_name : '' }}",
            exam_name: $('#exam_name').val() || "{{ !empty($stream_master) ? $stream_master->exam_id : '' }}",
            subject_name: $('#subject_name').val() || "{{ !empty($stream_master) ? $stream_master->subject_id : '' }}",
            teacher_name: $('#teacher_name').val() || "{{ !empty($stream_master) ? $stream_master->teacher_id : '' }}"
        };

        const lockUrl = marksId
            ? "{{ url($marksUrlPrefix . 'lock-marks-entry') }}/" + marksId
            : "{{ url($marksUrlPrefix . 'lock-current-marks-entry') }}";

        const btn = $(this);
        btn.prop('disabled', true).text('Locking...');

        $.ajax({
            url: lockUrl,
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            },
            data: postData,
            dataType: 'json',
            success: function(resp) {
                toastr.success(resp.message || "Marks entry locked successfully.", "Locked");
                isCurrentMarksEntryLocked = true;
                $('#lock_marks_btn').addClass('d-none');
                $('#locked_badge_indicator').removeClass('d-none');
                $('#marks_submit_btn').prop('disabled', true).addClass('d-none');
                $('#studentdatatable').find('input, select, button').prop('disabled', true);
                $('#marks_entry_status')
                    .removeClass('d-none alert-info alert-warning')
                    .addClass('alert-danger')
                    .html(`<div class="d-flex align-items-center"><i class="fa fa-lock fa-2x me-3 text-danger"></i><div><strong>Marks Entry Locked:</strong> This marks entry is finalized and ready for marksheet printing. Only Admin can unlock it.</div></div>`);
                if (resp.view_url && window.location.href.indexOf('view-marks') === -1) {
                    setTimeout(() => {
                        window.location.href = resp.view_url;
                    }, 1200);
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-lock"></i> Lock Marks Entry');
                toastr.error(ajaxErrorMessage(xhr), "Error Locking Marks");
            }
        });
    });

    $(document).on('click', '.lock-row-entry-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();

        const btn = $(this);
        const marksId = btn.data('id');
        if (!marksId) return;

        const row = btn.closest('tr');
        const examText = row.find('td:nth-child(4)').text().trim();
        const classText = row.find('td:nth-child(5)').text().trim();
        const sectionText = row.find('td:nth-child(6)').text().trim();
        const subjectText = row.find('td:nth-child(7)').text().trim();

        const msg = `Are you sure you want to lock marks entry for:\n\n` +
            (classText ? `• Class: ${classText}\n` : '') +
            (sectionText ? `• Section: ${sectionText}\n` : '') +
            (subjectText ? `• Subject: ${subjectText}\n` : '') +
            (examText ? `• Exam: ${examText}\n\n` : '\n') +
            `Locking indicates marks entry is complete and ready for marksheet printing.\n` +
            `Once locked, you will no longer be able to modify these marks, and ONLY ADMIN can unlock them.\n\n` +
            `Proceed to lock?`;

        if (!confirm(msg)) {
            return;
        }

        const token = document.getElementsByName("_token")[0].value;
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Locking...');

        $.ajax({
            url: "{{ url($marksUrlPrefix . 'lock-marks-entry') }}/" + marksId,
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            },
            dataType: 'json',
            success: function(resp) {
                toastr.success(resp.message || "Marks entry locked successfully.", "Locked");
                updateBulkMarksEntryRow([marksId], true);

                const currentOpenId = $('#marks_id').val();
                if (String(currentOpenId) === String(marksId)) {
                    isCurrentMarksEntryLocked = true;
                    applyMarksEntryLockState();
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-lock"></i> Lock');
                toastr.error(ajaxErrorMessage(xhr), "Error Locking Marks");
            }
        });
    });

    $(document).on('click', '.unlock-row-entry-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();

        const btn = $(this);
        const marksId = btn.data('id');
        if (!marksId) return;

        if (!confirm('Unlock this marks entry so the teacher can edit marks again?')) {
            return;
        }

        const token = document.getElementsByName("_token")[0].value;
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Unlocking...');

        $.ajax({
            url: "{{ url('unlock-marks-entry') }}/" + marksId,
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            },
            dataType: 'json',
            success: function(resp) {
                toastr.success(resp.message || "Marks entry unlocked successfully.", "Unlocked");
                updateBulkMarksEntryRow([marksId], false);

                const currentOpenId = $('#marks_id').val();
                if (String(currentOpenId) === String(marksId)) {
                    isCurrentMarksEntryLocked = false;
                    location.reload();
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-unlock"></i> Unlock');
                toastr.error(ajaxErrorMessage(xhr), "Error Unlocking Marks");
            }
        });
    });

    $(document).on('click', '#admin_unlock_marks_btn', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        if (!id || !confirm('Unlock this marks entry so the teacher can edit marks again?')) {
            return;
        }
        const token = document.getElementsByName("_token")[0].value;
        const btn = $(this);
        btn.prop('disabled', true).text('Unlocking...');

        $.ajax({
            url: "{{ url('unlock-marks-entry') }}/" + id,
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            },
            dataType: 'json',
            success: function(resp) {
                toastr.success(resp.message || "Marks entry unlocked successfully.", "Unlocked");
                setTimeout(() => {
                    location.reload();
                }, 1000);
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-unlock"></i> Unlock Entry');
                toastr.error(ajaxErrorMessage(xhr), "Error Unlocking Marks");
            }
        });
    });
</script>



@endsection
