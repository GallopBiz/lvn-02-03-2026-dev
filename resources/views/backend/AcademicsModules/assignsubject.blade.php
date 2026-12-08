@extends('backend.layouts.main')
@section('main-container')

    @php
        $i = 0;
    @endphp
    <div class="main-content pt-4">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <div class="row">
            <div class="col-md-12 form-group mb-3">
                <div class="form_section1_div">
                    <div class="breadcrumb d-flex justify-content-between align-items-center">
                        <h1 class="me-2">Subject Combination Assign to Student</h1>
                        <a href="{{ route('AssignSubject.combinationWiseStudents') }}" class="btn btn-info">
                            Combination Wise Students
                        </a>
                    </div>

                    <div class="separator-breadcrumb border-top"></div>
                    @if (!empty($stream_master))
                        <form id="progress-form" class="p-4 progress-form" action="{{ url('store-AssignSubject') }}"
                            novalidate method="post">
                            <input type="hidden"
                                @if (!empty($stream_master))
                                    value=" {{ $stream_master->id }}"
                                @else
                                    value="" @endif
                                name="id">
                    @else
                            <form id="progress-form" class="p-4 progress-form" action="{{ url('save-AssignSubject') }}"
                                novalidate method="post">
                    @endif

                    @csrf
                    <div class="row">


                        <div class="col-md-3 form-group mb-3">
                            <label for="firstName1">Class Name</label>
                            <select id="class_name" class="form-control" name="class_name" autocomplete="" required @if (!empty($stream_master)) disabled @endif>
                                @if (!empty($stream_master))
                                    <option value="" disabled hidden>Please select</option>
                                    @foreach ($classlist as $each)
                                        <option value="{{ $each->class_name }}"
                                            {{ $stream_master->class_name == $each->class_name ? 'selected' : '' }}>
                                            {{ $each->class_name }}</option>
                                    @endforeach
                                @else
                                    <option value="" disabled selected>Please select</option>
                                    @foreach($classNames as $class)
                                        <option value="{{ $class->class_name }}">{{ $class->class_name }}</option>
                                    @endforeach
                                @endif
                                {{-- @foreach (config('global.class_name') as $each)
                       <option value="{{$each}}">{{$each}}</option>
                        @endforeach --}}
                            </select>
                            <span class="classname_msg validation_err"></span>
                        </div>


                        <div class="col-md-3 form-group mb-3">
                            <label for="section_name">Section</label>
                            <select id="section_name" class="form-control" name="section_name"
                                autocomplete="shipping address-level1" required @if (!empty($stream_master)) disabled @endif>
                                <?php //print_r($sectionname);die();
                                ?>

                                @if (!empty($stream_master))
                                    <option value="{{ $stream_master->section_name }}" selected>
                                        {{ $stream_master->section_name }}</option>
                                @else
                                @endif
                            </select>
                        </div>


                        <div class="col-md-3 form-group mb-3">
                            <br>
                            <button @if (!empty($stream_master)) disabled @endif type="button" id="show-students-button" class="btn btn-primary">Show Students</button>
                        </div>



                        <div class="col-md-4 form-group mb-3">
                            <label for="combination_name_dropdown">Bulk Combination</label>
                            <select name="combination_name_dropdown" class="form-control" id="combination_name_dropdown" @if (!empty($stream_master)) disabled @endif>
                                <option value="">-- Select combination for selected students --</option>
                                @foreach ($comlist as $com)
                                    <option value="{{ $com->id }}">{{ $com->combination_name }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">Select students below, then click bulk assign.</small>
                        </div>



                        <div class="col-md-3 form-group mb-3">
                            <br>
                            <button type="button" class="btn btn-success bulk-assign-comb-btn" disabled @if (!empty($stream_master)) disabled @endif>
                                Bulk Assign
                            </button>
                            {{-- <button type="reset" class="btn btn-primary" name="btn" value="Reset Form">Reset</button> --}}
                            {{-- @if (request()->route()->getName() !== 'AssignSubject')
                                <a href="{{ url('AssignSubject') }}" class="btn btn-primary">Add New</a>
                            @endif --}}

                        </div>

                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="row">
                <div class="col-md-12 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="mb-0">Students Details</h3>
                        <span class="badge badge-primary" id="selected_students_count">0 selected</span>
                    </div>
                    <div class="row">
                        <div class="col-md-12 mb-4">
                            <div class="card text-start">
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="display table table-striped table-bordered"
                                            id="deafult_ordering_table_wrapper" style="width: 100%">
                                            <thead>
                                                <tr>
                                                    <th><input type="checkbox" name="check_all" id="check_all"></th>
                                                    <th>Sr.</th>
                                                    <th>Class</th>
                                                    <th>Name</th>
                                                    <th>Assign Combination</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="student_combination_table">
                                                @if (!empty($stream_master))
                                                    <tr>
                                                        <td><input type="checkbox" name="check_bulk" id="check_bulk"></td>
                                                        <td>1</td>
                                                        <td>{{ $stream_master->class_name }}</td>
                                                        <td>{{ $stream_master->Student->student_name ?? 'N/A' }}</td>
                                                        <td>
                                                            <select name="combination_name" class="form-control student-combination" data-student-id="{{ $stream_master->Student->id ?? '' }}">
                                                                <option value="">-- Please select --</option>
                                                                @foreach ($comlist as $com)
                                                                    <option value="{{ $com->id }}" {{ $stream_master->assign_this_combtoall == $com->id ? 'selected' : '' }}>{{ $com->combination_name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                        <td>
                                                            <button type="button" class="btn btn-primary assign-comb-btn" data-studentclass="{{ $stream_master->class_name }}" data-student-id="{{ $stream_master->Student->id ?? '' }}">Assign</button>
                                                        </td>
                                                    </tr>
                                                @endif
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <th><input type="checkbox" name="check_all" id="check_all_footer"></th>
                                                    <th>Sr.</th>
                                                    <th>Class</th>
                                                    <th>Name</th>
                                                    <th>Assign Combination</th>
                                                    <th>Action</th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </form>

                        <div class="col-md-12 mb-4">
                            <div class="breadcrumb">
                                <h1 class="me-2">List of Saved Assignment :-</h1>
                            </div>
                            <div class="separator-breadcrumb border-top"></div>


                            <div class="card text-start">
                                <div class="card-body">
                                    <div class="row mb-3">
                                        <div class="col-md-3 form-group mb-2">
                                            <label for="saved_filter_class">Class</label>
                                            <select id="saved_filter_class" class="form-control">
                                                <option value="">All Classes</option>
                                                @foreach ($classlist as $each)
                                                    <option value="{{ $each->class_name }}">{{ $each->class_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3 form-group mb-2">
                                            <label for="saved_filter_section">Section</label>
                                            <select id="saved_filter_section" class="form-control">
                                                <option value="">All Sections</option>
                                                @foreach ($classes->pluck('section_name')->filter()->unique()->values() as $section)
                                                    <option value="{{ $section }}">{{ $section }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3 form-group mb-2">
                                            <label for="saved_filter_combination">Combination</label>
                                            <select id="saved_filter_combination" class="form-control">
                                                <option value="">All Combinations</option>
                                                @foreach ($comlist as $com)
                                                    <option value="{{ $com->id }}">{{ $com->combination_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3 form-group mb-2">
                                            <label>&nbsp;</label>
                                            <div class="d-flex">
                                                <button type="button" id="reset_saved_assignment_filters" class="btn btn-secondary mr-2">Reset</button>
                                                <button type="button" id="export_saved_assignments_excel" class="btn btn-success">Export Excel</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-2 d-flex flex-wrap align-items-center gap-2">
                                        <span class="badge badge-info" id="saved_assignment_result_count">0 records</span>
                                        <button type="button" id="bulk_edit_saved_assignments" class="btn btn-warning btn-sm ml-2" disabled>Bulk Edit</button>
                                        <button type="button" id="bulk_delete_saved_assignments" class="btn btn-danger btn-sm ml-2" disabled>Delete Selected</button>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="display table table-striped table-bordered"
                                            id="zero_configuration_table" style="width: 100%">
                                            <thead>
                                                <tr>
                                                    <th>
                                                        <input type="checkbox" id="check_all_saved_assignments">
                                                        Sr. No
                                                    </th>
                                                    <th>Student Name</th>
                                                    <th>Class</th>
                                                    <th>Scholar No.</th>
                                                    <th>Section</th>
                                                    <th>Assigned Combination</th>
                                                    <th>Action</th>

                                                </tr>
                                            </thead>
                                            <tbody>


                                                @if (!empty($subjectsassign))
                                                    @foreach ($subjectsassign as $streams)
                                                        <tr class="saved-assignment-row"
                                                            data-id="{{ $streams->id }}"
                                                            data-student-id="{{ $streams->students_details }}"
                                                            data-student-name="{{ $streams->Student->student_name ?? 'N/A' }}"
                                                            data-scholar-no="{{ $streams->Student->scholar_no ?? 'N/A' }}"
                                                            data-class="{{ $streams->class_name }}"
                                                            data-section="{{ $streams->section_name }}"
                                                            data-combination="{{ $streams->assign_this_combtoall }}"
                                                            data-combination-name="{{ $streams->combination->combination_name ?? 'N/A' }}">
                                                            <td>
                                                                <input type="checkbox" class="saved-assignment-delete-check" value="{{ $streams->id }}">
                                                                <span class="saved-assignment-sr">{{ ++$i }}</span>
                                                            </td>
                                                            <td>{{ $streams->Student->student_name ?? 'N/A' }}</td>
                                                            <td>{{ $streams->class_name }}</td>
                                                            <td>{{ $streams->Student->scholar_no ?? 'N/A' }}</td>
                                                            <td>{{ $streams->section_name ?? 'N/A' }}</td>
                                                            <td>{{ $streams->combination->combination_name ?? 'N/A' }}</td>

                                                            <td class='d-flex'>
                                                                <a class="btn btn-primary m-1" href="{{ url('view-AssignSubject') .'/'.$streams->id}}">Edit</a>
                                                                <!-- <form id="deleteForm" method="post" action="{{ url('delete-streammaster') }}">
                                        @csrf
                                        <input type="hidden" name="table_name" value="streams">
                                        <input type="hidden" name="delete_id" value="{{ $streams->id }}">
                                        <button type="button" class="btn btn-danger m-1" onclick="confirmDelete(event)">Delete</button>
                                    </form> -->
                                                                <?php $a = 'subject_assign_student' . '-' . $streams->id; ?>
                                                                <a class="btn btn-raised ripple btn-danger m-1"
                                                                    href="{{ url('delete-AssignSubject') . '/' . $a }}"
                                                                    onclick="confirmDelete(event)">Delete</a>
                                                            </td>
                                                        </tr>
                                                        <!-- </?php $i++; ?> -->
                                                    @endforeach
                                                @else
                                                    <tr>
                                                        <td colspan="7" class="text-center">No Data Found</td>
                                                    </tr>
                                                @endif
                                            </tbody>

                                            <tfoot>

                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- end of main-content -->
    </div>

    <!-- Bulk Edit Subject Combinations Modal -->
    <div class="modal fade" id="bulkEditSavedAssignmentsModal" tabindex="-1" role="dialog" aria-labelledby="bulkEditSavedAssignmentsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content bulk-edit-modal-content">
                <div class="modal-header bulk-edit-modal-header">
                    <h5 class="modal-title font-weight-bold mb-0 d-flex align-items-center" id="bulkEditSavedAssignmentsModalLabel">
                        <span>Bulk Edit Student Subject Combinations</span>
                        <span class="bulk-edit-header-count-pill ml-2" id="bulk_edit_selected_badge">0 selected</span>
                    </h5>
                    <button type="button" class="close text-white opacity-100" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" style="opacity: 1; text-shadow: none;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body bulk-edit-modal-body">
                    <div class="form-group mb-3">
                        <label class="font-weight-bold d-block bulk-edit-section-label">Choose Bulk Edit Operation</label>
                        <div class="d-flex flex-wrap" style="gap: 12px;">
                            <label class="bulk-edit-mode-option mb-0" for="bulk_mode_switch">
                                <input class="bulk-edit-mode-radio mr-2" type="radio" name="bulk_edit_mode" id="bulk_mode_switch" value="switch_combination" checked>
                                <span>Replace / Switch to an Existing Subject Combination</span>
                            </label>
                            <label class="bulk-edit-mode-option mb-0" for="bulk_mode_modify">
                                <input class="bulk-edit-mode-radio mr-2" type="radio" name="bulk_edit_mode" id="bulk_mode_modify" value="modify_subjects">
                                <span>Add, Remove, or Replace Subjects in Current Combinations</span>
                            </label>
                        </div>
                    </div>

                    <div id="bulk_edit_switch_panel" class="bulk-edit-panel p-3 mb-3">
                        <div class="form-group mb-2">
                            <label for="bulk_edit_target_combination" class="font-weight-bold bulk-edit-section-label">Target Subject Combination <span class="text-danger">*</span></label>
                            <select id="bulk_edit_target_combination" class="form-control">
                                <option value="">-- Select Target Combination --</option>
                                @foreach ($comlist as $com)
                                    <option value="{{ $com->id }}">{{ $com->combination_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="bulk_edit_target_subjects_preview" class="small" style="color: #4b5563;">
                            Select a combination to view its subjects.
                        </div>
                    </div>

                    <div id="bulk_edit_modify_panel" class="bulk-edit-panel p-3 mb-3" style="display: none;">
                        <p class="small mb-2" style="color: #4b5563;">
                            Unselected students sharing the old combination will <strong>not</strong> be affected. If the modified subject list matches an existing combination, it will be reused automatically to prevent duplicates.
                        </p>
                        <div class="row">
                            <div class="col-md-4 form-group mb-3">
                                <label for="bulk_edit_add_subjects" class="font-weight-bold bulk-edit-section-label">Add Subject(s)</label>
                                <select id="bulk_edit_add_subjects" class="form-control" multiple size="6">
                                    @foreach (($subjects ?? collect()) as $subj)
                                        <option value="{{ $subj->id }}">{{ $subj->subject_name }}{{ $subj->subject_type ? ' (' . $subj->subject_type . ')' : '' }}</option>
                                    @endforeach
                                </select>
                                <small style="color: #6b7280;">Hold Ctrl / Cmd to select multiple subjects to add.</small>
                            </div>
                            <div class="col-md-4 form-group mb-3">
                                <label for="bulk_edit_remove_subjects" class="font-weight-bold bulk-edit-section-label">Remove Subject(s)</label>
                                <select id="bulk_edit_remove_subjects" class="form-control" multiple size="6">
                                    @foreach (($subjects ?? collect()) as $subj)
                                        <option value="{{ $subj->id }}">{{ $subj->subject_name }}{{ $subj->subject_type ? ' (' . $subj->subject_type . ')' : '' }}</option>
                                    @endforeach
                                </select>
                                <small style="color: #6b7280;">Hold Ctrl / Cmd to select multiple subjects to remove.</small>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group mb-2">
                                    <label for="bulk_edit_replace_from" class="font-weight-bold bulk-edit-section-label">Replace Subject (From)</label>
                                    <select id="bulk_edit_replace_from" class="form-control">
                                        <option value="">-- Optional: Subject to replace --</option>
                                        @foreach (($subjects ?? collect()) as $subj)
                                            <option value="{{ $subj->id }}">{{ $subj->subject_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group mb-2">
                                    <label for="bulk_edit_replace_to" class="font-weight-bold bulk-edit-section-label">With Subject (To)</label>
                                    <select id="bulk_edit_replace_to" class="form-control">
                                        <option value="">-- Replacement subject --</option>
                                        @foreach (($subjects ?? collect()) as $subj)
                                            <option value="{{ $subj->id }}">{{ $subj->subject_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group mb-0">
                                    <label for="bulk_edit_custom_name" class="font-weight-bold bulk-edit-section-label">New Combination Name (Optional)</label>
                                    <input type="text" id="bulk_edit_custom_name" class="form-control" maxlength="150" placeholder="Auto-generated if left blank">
                                    <small style="color: #6b7280;">Used only if a new combination needs to be created.</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="font-weight-bold mb-0 bulk-edit-section-label">Preview of Selected Students &amp; Updated Subject Combinations</h6>
                        <button type="button" id="bulk_edit_generate_preview_btn" class="btn btn-primary btn-sm">
                            Refresh Preview
                        </button>
                    </div>
                    <div id="bulk_edit_preview_summary" class="small mb-2" style="color: #4b5563;">
                        Select an operation above and click <strong>Refresh Preview</strong> to inspect updated combinations before saving.
                    </div>
                    <div id="bulk_edit_preview_error" class="alert alert-danger py-2" style="display: none;"></div>
                    <div class="table-responsive bulk-edit-preview-wrap" style="max-height: 320px; overflow-y: auto;">
                        <table class="table table-sm table-bordered mb-0 bulk-edit-preview-table" id="bulk_edit_preview_table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Student</th>
                                    <th>Class / Section</th>
                                    <th>Current Combination &amp; Subjects</th>
                                    <th>Updated Combination &amp; Subjects</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="bulk_edit_preview_tbody">
                                <tr>
                                    <td colspan="6" class="text-center" style="color: #6b7280;">No preview generated yet.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bulk-edit-modal-footer">
                    <button type="button" class="btn bulk-edit-cancel-btn" data-dismiss="modal" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="bulk_edit_confirm_save_btn" class="btn btn-success" disabled>
                        Confirm &amp; Update Selected Students
                    </button>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>
    <style>
        .bulk-edit-modal-content {
            background-color: #ffffff;
            border: 1px solid #d9cff0;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 18px 45px rgba(45, 22, 77, 0.18);
        }

        .bulk-edit-modal-header {
            background: linear-gradient(135deg, #663399 0%, #4b237a 100%);
            color: #ffffff;
            border-bottom: 1px solid #4b237a;
            padding: 14px 20px;
        }

        .bulk-edit-modal-header .modal-title {
            color: #ffffff;
        }

        .bulk-edit-header-count-pill {
            display: inline-block;
            background-color: #ffffff;
            color: #4b237a;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            line-height: 1.2;
        }

        .bulk-edit-modal-body {
            background-color: #ffffff;
            color: #1f2937;
            padding: 18px 20px;
        }

        .bulk-edit-section-label {
            color: #2e1a47;
        }

        .bulk-edit-mode-option {
            display: inline-flex;
            align-items: center;
            background-color: #faf8ff;
            border: 1px solid #ddd4ee;
            border-radius: 6px;
            padding: 8px 14px;
            color: #2e1a47;
            font-weight: 600;
            cursor: pointer;
        }

        .bulk-edit-panel {
            background-color: #faf8ff;
            border: 1px solid #e2d9f3;
            border-radius: 8px;
        }

        .bulk-edit-preview-wrap {
            background-color: #ffffff;
            border: 1px solid #e2d9f3;
            border-radius: 8px;
        }

        .bulk-edit-preview-table {
            background-color: #ffffff;
            color: #1f2937;
        }

        .bulk-edit-preview-table thead th {
            background-color: #f3effc;
            color: #3b1d66;
            border-color: #ddd4ee;
            font-weight: 700;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .bulk-edit-preview-table tbody tr {
            background-color: #ffffff;
        }

        .bulk-edit-preview-table tbody tr:nth-child(even) {
            background-color: #fcfaff;
        }

        .bulk-edit-preview-table td {
            border-color: #ebe5f7;
            vertical-align: middle;
        }

        .bulk-subj-badge {
            display: inline-block;
            background-color: #ede9fe;
            color: #3b1d66;
            border: 1px solid #c4b5fd;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.3;
            padding: 3px 8px;
            margin: 0 4px 4px 0;
        }

        .bulk-subj-badge-added {
            background-color: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }

        .bulk-status-badge {
            display: inline-block;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.3;
            padding: 4px 10px;
            white-space: nowrap;
        }

        .bulk-status-pending {
            background-color: #ede9fe;
            color: #4c1d95;
            border: 1px solid #c4b5fd;
        }

        .bulk-status-unchanged {
            background-color: #e0f2fe;
            color: #075985;
            border: 1px solid #bae6fd;
        }

        .bulk-status-update-existing {
            background-color: #dbeafe;
            color: #1e40af;
            border: 1px solid #93c5fd;
        }

        .bulk-status-update-new {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .bulk-status-error {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .bulk-edit-modal-footer {
            background-color: #ffffff;
            border-top: 1px solid #e2d9f3;
            padding: 12px 20px;
        }

        .bulk-edit-cancel-btn {
            background-color: #ffffff;
            color: #3b1d66;
            border: 1px solid #c4b5fd;
            font-weight: 600;
        }

        .bulk-edit-cancel-btn:hover {
            background-color: #f5f3ff;
            color: #2e1a47;
        }

        #zero_configuration_table_filter {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
        }

        #zero_configuration_table_filter label {
            margin-bottom: 0;
        }

        @media (max-width: 576px) {
            #zero_configuration_table_filter {
                justify-content: flex-start;
                flex-wrap: wrap;
            }
        }
    </style>
    <script>
        const bulkAssignLocked = @json(!empty($stream_master));

        function updateBulkAssignState() {
            const selectedCount = $('input[name="check_bulk"]:checked').length;
            const hasCombination = $('#combination_name_dropdown').val() !== '';

            $('#selected_students_count').text(selectedCount + ' selected');
            $('.bulk-assign-comb-btn').prop('disabled', bulkAssignLocked || selectedCount === 0 || !hasCombination);

            const totalRows = $('input[name="check_bulk"]').length;
            $('#check_all, #check_all_footer').prop('checked', totalRows > 0 && selectedCount === totalRows);
        }

        // Toggle all checkboxes when "check_all" is clicked
        $(document).on('change', '#check_all, #check_all_footer', function () {
            const isChecked = $(this).is(':checked');
            const combination = $('#combination_name_dropdown').val();

            $('input[name="check_bulk"]').prop('checked', isChecked);

            if (isChecked && combination) {
                $('input[name="check_bulk"]').closest('tr').find('.student-combination').val(combination);
            }

            updateBulkAssignState();
        });

        $(document).on('change', 'input[name="check_bulk"]', function () {
            const combination = $('#combination_name_dropdown').val();

            if ($(this).is(':checked') && combination) {
                $(this).closest('tr').find('.student-combination').val(combination);
            }

            updateBulkAssignState();
        });

        $(document).on('change', '#combination_name_dropdown', function () {
            const combination = $(this).val();

            if (combination) {
                $('input[name="check_bulk"]:checked').each(function () {
                    $(this).closest('tr').find('.student-combination').val(combination);
                });
            }

            updateBulkAssignState();
        });
    </script>
    <script>
        $(document).on('click', '.bulk-assign-comb-btn', function () {
            const button = $(this);
            const token = $('meta[name="csrf-token"]').attr('content');

            const selected = [];
            $('input[name="check_bulk"]:checked').each(function () {
                const row = $(this).closest('tr');
                const studentId = row.find('.assign-comb-btn').data('student-id');
                const studentClass = row.find('.assign-comb-btn').data('studentclass');
                const combination = document.getElementById('combination_name_dropdown').value;

                if (!combination) {
                    toastr.error(`Please select combination for student ID ${studentId}`);
                    return;
                }

                selected.push({
                    student_id: studentId,
                    class_name: studentClass,
                    section_name: $('#section_name').val(),
                    combination_name: combination
                });
            });

            if (selected.length === 0) {
                toastr.warning("No students selected or combinations missing.");
                return;
            }

            Swal.fire({
                title: 'Confirm Assignment',
                text: `You are about to assign combinations to ${selected.length} students.`,
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, Assign'
            }).then((result) => {
                if (result.isConfirmed) {
                    button.prop('disabled', true).text('Assigning...');

                    $.ajax({
                        url: "{{ url('store-AssignSubject') }}",
                        type: 'POST',
                        data: {
                            _token: token,
                            bulk_assign: true,
                            assignments: selected
                        },
                        success: function (response) {
                            toastr.success("Combinations assigned successfully.");
                            setTimeout(() => location.reload(), 1500);
                        },
                        error: function (xhr) {
                            toastr.error("Bulk assignment failed: " + xhr.responseJSON?.message || "Unknown error");
                            button.text('Bulk Assign');
                            updateBulkAssignState();
                        }
                    });
                }
            });
        });
    </script>

    <script>
        $(document).on('click', '.assign-comb-btn', function () {
            const studentId = $(this).data('student-id');
            const studentclass = $(this).data('studentclass');
            const combination = $(`.student-combination[data-student-id="${studentId}"]`).val();
            const token = $('meta[name="csrf-token"]').attr('content');

            if (!combination) {
                toastr.error("Please select a combination.");
                return;
            }

            $.ajax({
                url: "{{ url('store-AssignSubject') }}", // You need to define this route in web.php
                type: 'POST',
                data: {
                    _token: token,
                    studentclass: studentclass,
                    section_name: $('#section_name').val(),
                    student_id: studentId,
                    combination_name: combination
                },
                success: function (response) {
                    toastr.success("Assigned successfully");
                    //alert("Assigned successfully");
                },
                error: function (xhr) {
                    toastr.error("Assignment failed: " + xhr.responseJSON?.message || "Unknown error");
                    //alert("Assignment failed: " + xhr.responseJSON?.message || "Unknown error");
                }
            });
        });

    </script>
    <script>
        /* $(document).on('click', '.bulk-assign-comb-btn', function () {
            const class_name = document.getElementById('class_name').value;
            const combination = document.getElementById('combination_name_dropdown').value;
            const token = $('meta[name="csrf-token"]').attr('content');
            if (!class_name) {
                toastr.error("Please select a Class first.");
                return;
            }
            if (!combination) {
                toastr.error("Please select a combination.");
                return;
            }
            $.ajax({
                url: "{{ url('store-AssignSubject') }}",
                type: 'POST',
                data: {
                    _token: token,
                    bulkupdate: "bulkupdate",
                    class_name: class_name,
                    combination: combination
                },
                success: function (response) {
                    toastr.success("Assigned successfully");
                    setTimeout(() => {
                        window.location.href = "{{ route('AssignSubject') }}";
                    }, 1500);
                },
                error: function (xhr) {
                    toastr.error("Assignment failed: " + xhr.responseJSON?.message || "Unknown error");
                }
            });
        }); */

    </script>
    <script>
        function confirmDelete(event) {
            event.preventDefault(); // Prevents the default link navigation

            Swal.fire({
                title: 'Are you sure?',
                text: "You won't be able to revert this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    // If the user clicks on "Yes, delete it!", navigate to the delete URL
                    window.location.href = event.target.href;
                }
            });
        }

        document.addEventListener("DOMContentLoaded", function() {


            function renderStudentCombinationRows(rows) {
                const tableSelector = '#deafult_ordering_table_wrapper';
                const tableBody = $('#student_combination_table');

                if ($.fn.DataTable && $.fn.DataTable.isDataTable(tableSelector)) {
                    $(tableSelector).DataTable().destroy();
                }

                tableBody.html(rows.join(''));
            }

            function emptyStudentCombinationRow(message) {
                return `
                    <tr>
                        <td colspan="6" class="text-center">${message}</td>
                    </tr>
                `;
            }

            $('#show-students-button').click(function() {
                const button = $(this);
                var selectedClass = $('#class_name').val();
                var selectedSection = $('#section_name').val();

                if (!selectedClass) {
                    renderStudentCombinationRows([emptyStudentCombinationRow('Please select a class first.')]);
                    return;
                }

                $.ajax({
                    url: "{{ url('find-student_combination') }}",
                    type: 'POST',
                    beforeSend: function() {
                        button.prop('disabled', true).text('Loading...');
                        renderStudentCombinationRows([emptyStudentCombinationRow('Loading students...')]);
                        updateBulkAssignState();
                    },
                    data: {
                        _token: '{{ csrf_token() }}',
                        class_name: selectedClass,
                        section_name: selectedSection
                    },
                    success: function(response) {

                        let data = Array.isArray(response) ? response : [];
                        let rows = [];

                        if (data.length === 0) {
                            renderStudentCombinationRows([emptyStudentCombinationRow('No unassigned students found for selected class/section.')]);
                            updateBulkAssignState();
                            return;
                        }

                        for (var i = 0; i < data.length; i++) {
                            var student_name = data[i].student_name;
                            var student_id = data[i].id;
                            var class_name = data[i].class_name;
                            var section_name = data[i].section_name;

                            let dropdownStr = `
                                <select name="combination_name" class="form-control student-combination" data-student-id="${student_id}">
                                    <option value="">-- Please select --</option>
                                    @foreach ($comlist as $com)
                                        <option value="{{ $com->id }}">{{ $com->combination_name }}</option>
                                    @endforeach
                                </select>

                                `

                            let tRow = `
                                <tr>
                                        <td><input type="checkbox" name="check_bulk"></td>
                                        <td>${i+1}</td>
                                        <td>${class_name}</td>
                                        <td>${student_name}</td>
                                        <td>${dropdownStr}</td>
                                        <td><button type="button" class="btn btn-primary assign-comb-btn" data-studentsection="${section_name}" data-studentclass="${class_name}" data-student-id="${student_id}">Assign</button></td>

                                    </tr>
                                `

                            rows.push(tRow);
                        }
                        renderStudentCombinationRows(rows);
                        updateBulkAssignState();
                    },
                    error: function(xhr) {
                        const message = xhr.responseJSON?.message || 'Unable to fetch students. Please try again.';
                        renderStudentCombinationRows([emptyStudentCombinationRow(message)]);
                        updateBulkAssignState();
                    },
                    complete: function() {
                        button.prop('disabled', false).text('Show Students');
                    }
                });
            });

        })
    </script>
    <script>
        const allClasses = @json($classes);

        document.getElementById('class_name').addEventListener('change', function () {
            const selectedClass = this.value;
            const sectionDropdown = document.getElementById('section_name');
            sectionDropdown.innerHTML = '<option value="">-- Select Section --</option>';

            const sections = allClasses
                .filter(c => c.class_name === selectedClass)
                .map(c => c.section_name);

            [...new Set(sections)].forEach(section => {
                const opt = document.createElement('option');
                opt.value = section;
                opt.textContent = section;
                sectionDropdown.appendChild(opt);
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var select = document.getElementById('combination_name_dropdown');
            for (var i = 0; i < select.options.length; i++) {
                select.options[i].innerText = select.options[i].innerText.toUpperCase();
            }
        });
    </script>
    <script>
        let savedAssignmentTable = null;
        const savedAssignmentFilterName = 'saved-assignment-filters';

        function normalizeFilterValue(value) {
            return (value || '').toString().trim().toLowerCase();
        }

        function bindSavedAssignmentTableEvents(table) {
            table.off('draw.savedAssignment');
            table.on('draw.savedAssignment', function () {
                const info = table.page.info();

                table.rows({ page: 'current', search: 'applied' }).every(function (rowIndex, tableLoop, rowLoop) {
                    $(this.node()).find('.saved-assignment-sr').text(info.start + rowLoop + 1);
                });

                updateSavedAssignmentBulkDeleteState();
                updateSavedAssignmentResultCount();
            });
        }

        function getSavedAssignmentRows(selector) {
            const table = savedAssignmentTable || ($.fn.DataTable && $.fn.DataTable.isDataTable('#zero_configuration_table')
                ? $('#zero_configuration_table').DataTable()
                : null);

            if (table) {
                return $(table.rows(selector || {}).nodes());
            }

            return $('.saved-assignment-row');
        }

        function getSavedAssignmentSelectedIds() {
            return getSavedAssignmentRows()
                .find('.saved-assignment-delete-check:checked')
                .map(function () {
                    return $(this).val();
                })
                .get();
        }

        function updateSavedAssignmentBulkDeleteState() {
            const selectedCount = getSavedAssignmentSelectedIds().length;
            const filteredRows = getSavedAssignmentRows({ search: 'applied' });
            const filteredCheckboxes = filteredRows.find('.saved-assignment-delete-check');
            const checkedFilteredCount = filteredCheckboxes.filter(':checked').length;

            $('#bulk_edit_saved_assignments')
                .prop('disabled', selectedCount === 0)
                .text(selectedCount > 0 ? 'Bulk Edit (' + selectedCount + ')' : 'Bulk Edit');

            $('#bulk_delete_saved_assignments')
                .prop('disabled', selectedCount === 0)
                .text(selectedCount > 0 ? 'Delete Selected (' + selectedCount + ')' : 'Delete Selected');

            $('#check_all_saved_assignments').prop(
                'checked',
                filteredCheckboxes.length > 0 && checkedFilteredCount === filteredCheckboxes.length
            ).prop(
                'indeterminate',
                checkedFilteredCount > 0 && checkedFilteredCount < filteredCheckboxes.length
            );
        }

        function placeSavedAssignmentBulkDeleteButton() {
            const filter = $('#zero_configuration_table_filter');
            const deleteBtn = $('#bulk_delete_saved_assignments');
            const editBtn = $('#bulk_edit_saved_assignments');

            if (!filter.length) {
                return;
            }

            if (deleteBtn.length && !filter.find('#bulk_delete_saved_assignments').length) {
                deleteBtn
                    .detach()
                    .removeClass('btn-sm ml-2')
                    .addClass('saved-assignment-delete-toolbar-btn')
                    .prependTo(filter);
            }

            if (editBtn.length && !filter.find('#bulk_edit_saved_assignments').length) {
                editBtn
                    .detach()
                    .removeClass('btn-sm ml-2')
                    .addClass('saved-assignment-edit-toolbar-btn')
                    .prependTo(filter);
            }
        }

        function registerSavedAssignmentFilter() {
            if (!$.fn.DataTable || $.fn.dataTable.ext.search.some(filter => filter.filterName === savedAssignmentFilterName)) {
                return;
            }

            const savedAssignmentFilter = function(settings, data, dataIndex) {
                if (settings.nTable.id !== 'zero_configuration_table') {
                    return true;
                }

                const row = $(settings.aoData[dataIndex].nTr);
                const selectedClass = normalizeFilterValue($('#saved_filter_class').val());
                const selectedSection = normalizeFilterValue($('#saved_filter_section').val());
                const selectedCombination = normalizeFilterValue($('#saved_filter_combination').val());
                const rowClass = normalizeFilterValue(row.data('class'));
                const rowSection = normalizeFilterValue(row.data('section'));
                const rowCombination = normalizeFilterValue(row.data('combination'));

                const matchesClass = !selectedClass || rowClass === selectedClass;
                const matchesSection = !selectedSection || rowSection === selectedSection;
                const matchesCombination = !selectedCombination || rowCombination === selectedCombination;

                return matchesClass && matchesSection && matchesCombination;
            };

            savedAssignmentFilter.filterName = savedAssignmentFilterName;
            $.fn.dataTable.ext.search.push(savedAssignmentFilter);
        }

        function getSavedAssignmentTable() {
            const tableSelector = '#zero_configuration_table';

            if ($.fn.DataTable && $.fn.DataTable.isDataTable(tableSelector)) {
                savedAssignmentTable = $(tableSelector).DataTable();
                bindSavedAssignmentTableEvents(savedAssignmentTable);
                return savedAssignmentTable;
            }

            if ($.fn.DataTable) {
                savedAssignmentTable = $(tableSelector).DataTable({
                    pageLength: 10,
                    lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
                    ordering: true,
                    searching: true,
                    columnDefs: [
                        { orderable: false, targets: [0, 6] }
                    ],
                    language: {
                        zeroRecords: 'No saved assignments found for selected filters.'
                    }
                });
                bindSavedAssignmentTableEvents(savedAssignmentTable);
                placeSavedAssignmentBulkDeleteButton();
            }

            return savedAssignmentTable;
        }

        function updateSavedAssignmentResultCount() {
            const table = getSavedAssignmentTable();
            let count = 0;

            if (table) {
                count = table.rows({ search: 'applied' }).count();
            } else {
                count = $('.saved-assignment-row:visible').length;
            }

            $('#saved_assignment_result_count').text(count + (count === 1 ? ' record' : ' records'));
        }

        function applySavedAssignmentFilters() {
            const table = getSavedAssignmentTable();

            if (table) {
                table.draw();
            } else {
                const selectedClass = normalizeFilterValue($('#saved_filter_class').val());
                const selectedSection = normalizeFilterValue($('#saved_filter_section').val());
                const selectedCombination = normalizeFilterValue($('#saved_filter_combination').val());
                let visibleCount = 0;

                $('.saved-assignment-row').each(function () {
                    const row = $(this);
                    const rowClass = normalizeFilterValue(row.data('class'));
                    const rowSection = normalizeFilterValue(row.data('section'));
                    const rowCombination = normalizeFilterValue(row.data('combination'));
                    const isVisible = (!selectedClass || rowClass === selectedClass)
                        && (!selectedSection || rowSection === selectedSection)
                        && (!selectedCombination || rowCombination === selectedCombination);

                    row.toggle(isVisible);

                    if (isVisible) {
                        visibleCount++;
                        row.find('.saved-assignment-sr').text(visibleCount);
                    }
                });
            }

            updateSavedAssignmentBulkDeleteState();
            updateSavedAssignmentResultCount();
        }

        function exportSavedAssignmentsExcel() {
            applySavedAssignmentFilters();

            const rows = [];
            const table = getSavedAssignmentTable();
            rows.push(['Sr. No', 'Student Name', 'Class', 'Scholar No.', 'Section', 'Assigned Combination']);

            const filteredRows = table
                ? $(table.rows({ search: 'applied' }).nodes())
                : $('.saved-assignment-row:visible');

            filteredRows.each(function (index) {
                const cells = $(this).find('td');
                rows.push([
                    index + 1,
                    $(cells[1]).text().trim(),
                    $(cells[2]).text().trim(),
                    $(cells[3]).text().trim(),
                    $(cells[4]).text().trim(),
                    $(cells[5]).text().trim()
                ]);
            });

            if (rows.length === 1) {
                toastr.warning('No saved assignments to export.');
                return;
            }

            const htmlRows = rows.map(function (row) {
                return '<tr>' + row.map(function (cell) {
                    return '<td>' + $('<div>').text(cell).html() + '</td>';
                }).join('') + '</tr>';
            }).join('');

            const excelHtml = `
                <html>
                    <head><meta charset="utf-8"></head>
                    <body>
                        <table>${htmlRows}</table>
                    </body>
                </html>
            `;
            const blob = new Blob([excelHtml], { type: 'application/vnd.ms-excel' });
            const link = document.createElement('a');
            const date = new Date().toISOString().slice(0, 10);

            link.href = URL.createObjectURL(blob);
            link.download = 'saved-subject-assignments-' + date + '.xls';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        }

        $(document).ready(function () {
            registerSavedAssignmentFilter();
            getSavedAssignmentTable();
            placeSavedAssignmentBulkDeleteButton();
            applySavedAssignmentFilters();
        });

        $(document).on('change', '#saved_filter_class, #saved_filter_section, #saved_filter_combination', applySavedAssignmentFilters);

        $(document).on('click', '#check_all_saved_assignments, .saved-assignment-delete-check', function (event) {
            event.stopPropagation();
        });

        $(document).on('change', '#check_all_saved_assignments', function () {
            getSavedAssignmentRows({ search: 'applied' })
                .find('.saved-assignment-delete-check')
                .prop('checked', $(this).is(':checked'));

            updateSavedAssignmentBulkDeleteState();
        });

        $(document).on('change', '.saved-assignment-delete-check', updateSavedAssignmentBulkDeleteState);

        $(document).on('click', '#reset_saved_assignment_filters', function () {
            $('#saved_filter_class, #saved_filter_section, #saved_filter_combination').val('');
            applySavedAssignmentFilters();
        });

        $(document).on('click', '#export_saved_assignments_excel', exportSavedAssignmentsExcel);

        $(document).on('click', '#bulk_delete_saved_assignments', function () {
            const button = $(this);
            const ids = getSavedAssignmentSelectedIds();

            if (ids.length === 0) {
                toastr.warning('Please select assignments to delete.');
                return;
            }

            Swal.fire({
                title: 'Delete selected assignments?',
                text: 'You are about to delete ' + ids.length + ' saved assignment(s).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, delete'
            }).then((result) => {
                if (!result.isConfirmed) {
                    return;
                }

                button.prop('disabled', true).text('Deleting...');

                $.ajax({
                    url: "{{ url('bulk-delete-AssignSubject') }}",
                    type: 'POST',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        ids: ids
                    },
                    success: function (response) {
                        toastr.success(response.message || 'Selected assignments deleted successfully.');
                        setTimeout(() => location.reload(), 1000);
                    },
                    error: function (xhr) {
                        toastr.error(xhr.responseJSON?.message || 'Bulk delete failed. Please try again.');
                        updateSavedAssignmentBulkDeleteState();
                    }
                });
            });
        });
    </script>
    <script>
        const bulkEditCombinationSubjectsMap = @json(
            $comlist->mapWithKeys(function ($c) {
                return [
                    $c->id => ($c->subjects ? $c->subjects->pluck('subject_name')->values()->all() : []),
                ];
            })
        );
        let lastValidBulkEditPayload = null;

        function escapeBulkHtml(value) {
            return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
        }

        function showBulkEditModal() {
            const modalEl = document.getElementById('bulkEditSavedAssignmentsModal');
            if (!modalEl) {
                return;
            }

            if (modalEl.parentNode !== document.body) {
                document.body.appendChild(modalEl);
            }

            if (window.jQuery && typeof window.jQuery.fn.modal === 'function') {
                try {
                    window.jQuery(modalEl).modal('show');
                    return;
                } catch (err) {
                    console.warn('jQuery modal show error:', err);
                }
            }

            if (window.bootstrap && window.bootstrap.Modal) {
                try {
                    if (typeof window.bootstrap.Modal.getOrCreateInstance === 'function') {
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                        return;
                    }
                    const modalObj = (typeof window.bootstrap.Modal.getInstance === 'function'
                        ? window.bootstrap.Modal.getInstance(modalEl)
                        : null) || new window.bootstrap.Modal(modalEl);
                    modalObj.show();
                    return;
                } catch (err) {
                    console.warn('Bootstrap modal show error:', err);
                }
            }

            modalEl.classList.add('show');
            modalEl.style.display = 'block';
            modalEl.removeAttribute('aria-hidden');
            modalEl.setAttribute('aria-modal', 'true');
            document.body.classList.add('modal-open');

            if (!document.getElementById('bulkEditModalBackdropFallback') && !document.querySelector('.modal-backdrop')) {
                const backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop fade show';
                backdrop.id = 'bulkEditModalBackdropFallback';
                backdrop.onclick = hideBulkEditModal;
                document.body.appendChild(backdrop);
            }
        }

        function hideBulkEditModal() {
            const modalEl = document.getElementById('bulkEditSavedAssignmentsModal');
            if (!modalEl) {
                return;
            }

            if (window.jQuery && typeof window.jQuery.fn.modal === 'function') {
                try {
                    window.jQuery(modalEl).modal('hide');
                    return;
                } catch (err) {
                    console.warn('jQuery modal hide error:', err);
                }
            }

            if (window.bootstrap && window.bootstrap.Modal) {
                try {
                    const modalObj = typeof window.bootstrap.Modal.getInstance === 'function'
                        ? window.bootstrap.Modal.getInstance(modalEl)
                        : null;
                    if (modalObj) {
                        modalObj.hide();
                        return;
                    }
                } catch (err) {
                    console.warn('Bootstrap modal hide error:', err);
                }
            }

            modalEl.classList.remove('show');
            modalEl.style.display = 'none';
            modalEl.setAttribute('aria-hidden', 'true');
            modalEl.removeAttribute('aria-modal');
            document.body.classList.remove('modal-open');

            const fallbackBackdrop = document.getElementById('bulkEditModalBackdropFallback');
            if (fallbackBackdrop) {
                fallbackBackdrop.remove();
            }
            $('.modal-backdrop').remove();
        }

        function collectBulkEditPayload() {
            const ids = getSavedAssignmentSelectedIds();
            const mode = $('input[name="bulk_edit_mode"]:checked').val() || 'switch_combination';

            return {
                _token: $('meta[name="csrf-token"]').attr('content'),
                ids: ids,
                mode: mode,
                combination_id: mode === 'switch_combination' ? ($('#bulk_edit_target_combination').val() || '') : null,
                add_subject_ids: mode === 'modify_subjects' ? ($('#bulk_edit_add_subjects').val() || []) : [],
                remove_subject_ids: mode === 'modify_subjects' ? ($('#bulk_edit_remove_subjects').val() || []) : [],
                replace_from_subject_id: mode === 'modify_subjects' ? ($('#bulk_edit_replace_from').val() || '') : null,
                replace_to_subject_id: mode === 'modify_subjects' ? ($('#bulk_edit_replace_to').val() || '') : null,
                custom_combination_name: mode === 'modify_subjects' ? ($('#bulk_edit_custom_name').val() || '').trim() : ''
            };
        }

        function renderSelectedStudentsInitialPreview() {
            const selectedRows = getSavedAssignmentRows().filter(function () {
                return $(this).find('.saved-assignment-delete-check').is(':checked');
            });
            const tbody = $('#bulk_edit_preview_tbody');
            tbody.empty();

            selectedRows.each(function (idx) {
                const row = $(this);
                const combId = row.data('combination');
                const subjects = bulkEditCombinationSubjectsMap[combId] || [];
                const subjectsBadges = subjects.length
                    ? subjects.map(s => '<span class="bulk-subj-badge">' + escapeBulkHtml(s) + '</span>').join('')
                    : '<span class="small" style="color: #6b7280;">No subjects mapped</span>';

                tbody.append(
                    '<tr>' +
                        '<td>' + (idx + 1) + '</td>' +
                        '<td><strong>' + escapeBulkHtml(row.data('student-name')) + '</strong><div class="small" style="color: #6b7280;">Scholar: ' + escapeBulkHtml(row.data('scholar-no')) + '</div></td>' +
                        '<td>' + escapeBulkHtml(row.data('class')) + ' - ' + escapeBulkHtml(row.data('section') || 'N/A') + '</td>' +
                        '<td><div class="font-weight-bold mb-1" style="color: #2e1a47;">' + escapeBulkHtml(row.data('combination-name')) + '</div><div>' + subjectsBadges + '</div></td>' +
                        '<td class="small" style="color: #6b7280;">Click <em>Refresh Preview</em> or choose a change above</td>' +
                        '<td><span class="bulk-status-badge bulk-status-pending">Pending Preview</span></td>' +
                    '</tr>'
                );
            });

            $('#bulk_edit_preview_error').hide().text('');
            $('#bulk_edit_confirm_save_btn').prop('disabled', true);
            lastValidBulkEditPayload = null;
        }

        function renderPreviewRows(response) {
            const rows = response.rows || [];
            const tbody = $('#bulk_edit_preview_tbody');
            tbody.empty();

            rows.forEach(function (row, idx) {
                const currentBadges = (row.current_subjects || []).length
                    ? row.current_subjects.map(s => '<span class="bulk-subj-badge">' + escapeBulkHtml(s) + '</span>').join('')
                    : '<span class="small" style="color: #6b7280;">None</span>';

                const targetBadges = (row.target_subjects || []).length
                    ? row.target_subjects.map(function (s) {
                        const isAdded = (row.current_subjects || []).indexOf(s) === -1;
                        return '<span class="bulk-subj-badge' + (isAdded ? ' bulk-subj-badge-added' : '') + '">' + escapeBulkHtml(s) + '</span>';
                    }).join('')
                    : '<span class="small" style="color: #6b7280;">None</span>';

                let statusBadge = '<span class="bulk-status-badge bulk-status-unchanged">No Change</span>';
                if (row.action === 'error') {
                    statusBadge = '<span class="bulk-status-badge bulk-status-error">Invalid</span><div class="small text-danger mt-1">' + escapeBulkHtml(row.error) + '</div>';
                } else if (row.action === 'create_new') {
                    statusBadge = '<span class="bulk-status-badge bulk-status-update-new">Will Update (New Comb)</span>';
                } else if (row.action === 'reuse_existing' || row.action === 'switch_existing') {
                    statusBadge = '<span class="bulk-status-badge bulk-status-update-existing">Will Update (Existing Comb)</span>';
                }

                tbody.append(
                    '<tr>' +
                        '<td>' + (idx + 1) + '</td>' +
                        '<td><strong>' + escapeBulkHtml(row.student_name) + '</strong><div class="small" style="color: #6b7280;">Scholar: ' + escapeBulkHtml(row.scholar_no) + '</div></td>' +
                        '<td>' + escapeBulkHtml(row.class_name) + ' - ' + escapeBulkHtml(row.section_name || 'N/A') + '</td>' +
                        '<td><div class="font-weight-bold mb-1" style="color: #2e1a47;">' + escapeBulkHtml(row.current_combination_name) + '</div><div>' + currentBadges + '</div></td>' +
                        '<td><div class="font-weight-bold mb-1" style="color: #2e1a47;">' + escapeBulkHtml(row.target_combination_name) + '</div><div>' + targetBadges + '</div></td>' +
                        '<td>' + statusBadge + '</td>' +
                    '</tr>'
                );
            });
        }

        function requestBulkEditPreview() {
            const payload = collectBulkEditPayload();
            if (!payload.ids || payload.ids.length === 0) {
                toastr.warning('Please select at least one student assignment.');
                return;
            }

            if (payload.mode === 'switch_combination' && !payload.combination_id) {
                renderSelectedStudentsInitialPreview();
                $('#bulk_edit_preview_summary').text('Select a target combination to preview updates.');
                return;
            }

            if (
                payload.mode === 'modify_subjects'
                && (!payload.add_subject_ids || payload.add_subject_ids.length === 0)
                && (!payload.remove_subject_ids || payload.remove_subject_ids.length === 0)
                && !payload.replace_from_subject_id
            ) {
                renderSelectedStudentsInitialPreview();
                $('#bulk_edit_preview_summary').text('Choose at least one subject to add, remove, or replace.');
                return;
            }

            const previewBtn = $('#bulk_edit_generate_preview_btn');
            previewBtn.prop('disabled', true).text('Loading...');
            $('#bulk_edit_preview_error').hide().text('');
            $('#bulk_edit_confirm_save_btn').prop('disabled', true);

            $.ajax({
                url: "{{ route('AssignSubject.bulkEditPreview') }}",
                type: 'POST',
                data: payload,
                success: function (response) {
                    renderPreviewRows(response);
                    const summaryText = response.updatable_count + ' student(s) will be updated, '
                        + response.unchanged_count + ' unchanged'
                        + (response.new_combinations_count > 0 ? ', ' + response.new_combinations_count + ' new combination(s) created (duplicates avoided).' : '.');
                    $('#bulk_edit_preview_summary').html('<strong>Preview:</strong> ' + escapeBulkHtml(summaryText));

                    if (!response.has_errors && response.updatable_count > 0) {
                        lastValidBulkEditPayload = payload;
                        $('#bulk_edit_confirm_save_btn').prop('disabled', false);
                    } else {
                        lastValidBulkEditPayload = null;
                        $('#bulk_edit_confirm_save_btn').prop('disabled', true);
                    }
                },
                error: function (xhr) {
                    const data = xhr.responseJSON || {};
                    if (data.rows && data.rows.length) {
                        renderPreviewRows(data);
                    }
                    let msg = data.message || 'Unable to generate preview.';
                    if (data.errors) {
                        const firstKey = Object.keys(data.errors)[0];
                        if (firstKey && data.errors[firstKey] && data.errors[firstKey][0]) {
                            msg = data.errors[firstKey][0];
                        }
                    }
                    $('#bulk_edit_preview_error').text(msg).show();
                    lastValidBulkEditPayload = null;
                    $('#bulk_edit_confirm_save_btn').prop('disabled', true);
                },
                complete: function () {
                    previewBtn.prop('disabled', false).text('Refresh Preview');
                }
            });
        }

        $(document).on('click', '#bulk_edit_saved_assignments', function () {
            const ids = getSavedAssignmentSelectedIds();
            if (ids.length === 0) {
                toastr.warning('Please select at least one student assignment.');
                return;
            }

            $('#bulk_edit_selected_badge').text(ids.length + ' selected');
            $('#bulk_mode_switch').prop('checked', true);
            $('#bulk_edit_switch_panel').show();
            $('#bulk_edit_modify_panel').hide();
            $('#bulk_edit_target_combination').val('');
            $('#bulk_edit_target_subjects_preview').text('Select a combination to view its subjects.');
            $('#bulk_edit_add_subjects').val([]);
            $('#bulk_edit_remove_subjects').val([]);
            $('#bulk_edit_replace_from').val('');
            $('#bulk_edit_replace_to').val('');
            $('#bulk_edit_custom_name').val('');
            $('#bulk_edit_preview_summary').html('Select an operation above and inspect the live preview before confirming.');
            renderSelectedStudentsInitialPreview();
            showBulkEditModal();
        });

        $(document).on('change', '.bulk-edit-mode-radio', function () {
            const mode = $('input[name="bulk_edit_mode"]:checked').val();
            if (mode === 'modify_subjects') {
                $('#bulk_edit_switch_panel').hide();
                $('#bulk_edit_modify_panel').show();
            } else {
                $('#bulk_edit_modify_panel').hide();
                $('#bulk_edit_switch_panel').show();
            }
            requestBulkEditPreview();
        });

        $(document).on('change', '#bulk_edit_target_combination', function () {
            const combId = $(this).val();
            const subjects = combId ? (bulkEditCombinationSubjectsMap[combId] || []) : [];
            if (!combId) {
                $('#bulk_edit_target_subjects_preview').text('Select a combination to view its subjects.');
            } else if (subjects.length === 0) {
                $('#bulk_edit_target_subjects_preview').text('Subjects: None mapped');
            } else {
                $('#bulk_edit_target_subjects_preview').html(
                    '<strong style="color: #2e1a47;">Subjects:</strong> ' +
                    subjects.map(s => '<span class="bulk-subj-badge">' + escapeBulkHtml(s) + '</span>').join('')
                );
            }
            requestBulkEditPreview();
        });

        $(document).on('change', '#bulk_edit_add_subjects, #bulk_edit_remove_subjects, #bulk_edit_replace_from, #bulk_edit_replace_to', requestBulkEditPreview);
        $(document).on('click', '#bulk_edit_generate_preview_btn', requestBulkEditPreview);
        $(document).on('click', '#bulkEditSavedAssignmentsModal [data-dismiss="modal"], #bulkEditSavedAssignmentsModal [data-bs-dismiss="modal"]', function (e) {
            e.preventDefault();
            hideBulkEditModal();
        });

        $(document).on('click', '#bulk_edit_confirm_save_btn', function () {
            const payload = collectBulkEditPayload();
            const saveBtn = $(this);

            Swal.fire({
                title: 'Confirm Bulk Edit?',
                text: 'You are about to update subject combinations for ' + payload.ids.length + ' selected student(s). Unselected students will not be modified.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, Update Combinations'
            }).then((result) => {
                if (!result.isConfirmed) {
                    return;
                }

                saveBtn.prop('disabled', true).text('Updating...');

                $.ajax({
                    url: "{{ route('AssignSubject.bulkEdit') }}",
                    type: 'POST',
                    data: payload,
                    success: function (response) {
                        hideBulkEditModal();
                        toastr.success(response.message || 'Subject combinations updated successfully.');
                        setTimeout(() => location.reload(), 1000);
                    },
                    error: function (xhr) {
                        const data = xhr.responseJSON || {};
                        let msg = data.message || 'Bulk edit failed. Please check the preview and try again.';
                        if (data.errors) {
                            const firstKey = Object.keys(data.errors)[0];
                            if (firstKey && data.errors[firstKey] && data.errors[firstKey][0]) {
                                msg = data.errors[firstKey][0];
                            }
                        }
                        $('#bulk_edit_preview_error').text(msg).show();
                        toastr.error(msg);
                    },
                    complete: function () {
                        saveBtn.prop('disabled', false).text('Confirm & Update Selected Students');
                    }
                });
            });
        });
    </script>

@endsection
