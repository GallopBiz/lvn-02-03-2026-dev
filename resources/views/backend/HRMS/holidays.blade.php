@extends('backend.layouts.main')
@section('main-container')

    <style>
        .uperletter {
            text-transform: capitalize;
        }
    </style>

    @php
        $i = 0;
        $selectedHoliday = (!empty($stream_master) && count($stream_master) > 0) ? (is_array($stream_master) ? $stream_master[0] : $stream_master->first()) : null;
        $isPost = request()->isMethod('post');
        if ($isPost) {
            $checkedHrms = old('for_hrms') ? true : false;
            $checkedAcademic = old('for_academic') ? true : false;
        } elseif ($selectedHoliday) {
            $checkedHrms = (bool) $selectedHoliday->for_hrms;
            $checkedAcademic = (bool) $selectedHoliday->for_academic;
        } else {
            $checkedHrms = true;
            $checkedAcademic = false;
        }
    @endphp
    <div class="main-content">
        <div class="form_section1_div">
            <div class="breadcrumb">
                <h1 class="me-2">Holidays</h1>
            </div>

            {{-- <div class="separator-breadcrumb border-top"></div>
                  <form id="progress-form" class="p-4 progress-form" action="#"  novalidate method=""> --}}

            <div class="separator-breadcrumb border-top"></div>
            @if (!empty($stream_master))
                <form id="progress-form" class="p-4 progress-form" action="{{ url('store-holidays') }}" method="post">
                    <input type="hidden"
                        @if (!empty($stream_master)) @foreach ($stream_master as $streammaster)
                            value=" {{ $streammaster->HolidayID }}"
                            @endforeach
                        @else
                            value="" @endif
                        name="id">
                @else
                    <form id="progress-form" class="p-4 progress-form" action="{{ url('save-holidays') }}" method="post">
            @endif

            @csrf
            <div class="row">


                <div class="col-md-3 form-group mb-3">
                    <label for="HolidayName"> HolidayName</label>
                    <input class="form-control uperletter" id="HolidayName" name="HolidayName" type="text"
                        @if (!empty($stream_master)) @foreach ($stream_master as $streammaster)
                      value="{{ $streammaster->HolidayName }}"
                    @endforeach
                  @else
                    value="" @endif
                        placeholder="HolidayName" />
                    @error('HolidayName')
                        <div class="text-danger">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-3 form-group mb-3">
                    <label for="HolidayStartDate">Holiday Start Date</label>
                    <input class="form-control" id="HolidayStartDate" name="HolidayStartDate" type="date"
                        @if (!empty($stream_master)) @foreach ($stream_master as $streammaster)
                      value="{{ $streammaster->HolidayStartDate }}"
                    @endforeach
                  @else
                    value="" @endif
                        placeholder="Holiday Start Date" />
                    @error('HolidayStartDate')
                        <div class="text-danger">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3 form-group mb-3">
                    <label for="HolidayEndDate">Holiday End Date</label>
                    <input class="form-control" id="HolidayEndDate" name="HolidayEndDate" type="date"
                        @if (!empty($stream_master)) @foreach ($stream_master as $streammaster)
                      value="{{ $streammaster->HolidayEndDate }}"
                    @endforeach
                  @else
                    value="" @endif
                        placeholder="Holiday End Date" />
                    @error('HolidayEndDate')
                        <div class="text-danger">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-3 form-group mb-3">
                    <label for="HolidayDescription">Holiday Description</label>
                    <textarea class="form-control" id="HolidayDescription" name="HolidayDescription" rows="3"
                        placeholder="Holiday Description">{{ $selectedHoliday->HolidayDescription ?? ($streammaster->HolidayDescription ?? '') }}</textarea>
                </div>

                <div class="col-md-12 form-group mb-3">
                    <label class="d-block font-weight-bold mb-2">Apply Holiday To: <span class="text-danger">*</span></label>
                    <div class="form-check form-check-inline me-4">
                        <input class="form-check-input" type="checkbox" name="for_hrms" id="for_hrms" value="1" {{ $checkedHrms ? 'checked' : '' }}>
                        <label class="form-check-label font-weight-bold" for="for_hrms">
                            For HRMS Only
                        </label>
                        <span class="text-muted d-block small">(Staff biometric not mandatory, no salary deduction. Teachers can still mark attendance)</span>
                    </div>
                    <div class="form-check form-check-inline me-4">
                        <input class="form-check-input" type="checkbox" name="for_academic" id="for_academic" value="1" {{ $checkedAcademic ? 'checked' : '' }}>
                        <label class="form-check-label font-weight-bold" for="for_academic">
                            Academic
                        </label>
                        <span class="text-muted d-block small">(School holiday, blocks academic attendance, excluded from working days)</span>
                    </div>
                    @error('holiday_type')
                        <div class="text-danger mt-1 small font-weight-bold">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-12">
                    <button type="submit" class="btn btn-primary">Submit</button>
                    <button type="button" id="reset" class="btn btn-primary" name="btn"
                        value="Reset Form">Reset</button>

                    @if (request()->route()->getName() !== 'holidays')
                        <a href="{{ url('holidays') }}" class="btn btn-primary">Add New</a>
                    @endif

                </div>
            </div>
            </form>
            <br>
        </div>

        <div class="separator-breadcrumb border-top"></div>
        <div class="row">


            <div class="col-md-12 mb-4">
                <div class="breadcrumb">
                    <h1 class="me-2">List of Saved Holidays :-</h1>
                </div>
                <div class="separator-breadcrumb border-top"></div>

                <div class="card text-start">
                    <div class="card-body">
                        @php
                            $monthNames = [
                                1 => 'January',
                                2 => 'February',
                                3 => 'March',
                                4 => 'April',
                                5 => 'May',
                                6 => 'June',
                                7 => 'July',
                                8 => 'August',
                                9 => 'September',
                                10 => 'October',
                                11 => 'November',
                                12 => 'December',
                            ];
                            $selectedMonth = $selectedMonth ?? null;
                            $selectedYear = $selectedYear ?? null;
                            $availableYears = $availableYears ?? [date('Y')];
                            $baseFilterUrl = $selectedHoliday
                                ? url('view-holidays/' . $selectedHoliday->HolidayID)
                                : route('holidays');
                            $filterQueryParams = array_filter([
                                'month' => $selectedMonth,
                                'year' => $selectedYear,
                            ], fn($v) => $v !== null && $v !== '');
                            $filterQueryString = http_build_query($filterQueryParams);
                        @endphp

                        <form method="GET" action="{{ $baseFilterUrl }}" class="row align-items-end mb-3 g-2">
                            <div class="col-md-3 col-sm-6 form-group mb-2">
                                <label for="filter_month" class="font-weight-bold mb-1">Filter by Month</label>
                                <select name="month" id="filter_month" class="form-control" onchange="this.form.submit()">
                                    <option value="">All Months</option>
                                    @foreach ($monthNames as $monthNum => $monthLabel)
                                        <option value="{{ $monthNum }}" {{ (string) $selectedMonth === (string) $monthNum ? 'selected' : '' }}>
                                            {{ $monthLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2 col-sm-6 form-group mb-2">
                                <label for="filter_year" class="font-weight-bold mb-1">Year</label>
                                <select name="year" id="filter_year" class="form-control" onchange="this.form.submit()">
                                    <option value="">All Years</option>
                                    @foreach ($availableYears as $yr)
                                        <option value="{{ $yr }}" {{ (string) $selectedYear === (string) $yr ? 'selected' : '' }}>
                                            {{ $yr }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 col-sm-12 form-group mb-2 d-flex align-items-center gap-2">
                                <button type="submit" class="btn btn-primary me-2">Filter</button>
                                @if ($selectedMonth !== null || $selectedYear !== null)
                                    <a href="{{ $baseFilterUrl }}" class="btn btn-outline-secondary me-2">Reset</a>
                                @endif
                            </div>

                            <div class="col-md-3 col-sm-12 form-group mb-2 text-md-end">
                                <span class="badge bg-light text-dark border px-3 py-2">
                                    Total: {{ !empty($stream) ? count($stream) : 0 }} Holiday(s)
                                </span>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="display table table-striped table-bordered" id="deafult_ordering_table_wrapper"
                                style="width: 100%">
                                <thead>
                                    <tr>
                                        <th>Sr.</th>
                                        <th>Holiday Name</th>
                                        <th>Holiday Start Date</th>
                                        <th>Holiday End Date</th>
                                        <th>Applicable For</th>
                                        <th>Description</th>
                                        <th>Action </th>
                                        <!-- <th>Section</th>
                                        <th>Class Strength</th> -->
                                    </tr>
                                </thead>
                                <tbody>


                                    @if (!empty($stream) && count($stream) > 0)
                                        @foreach ($stream as $streams)
                                            <tr>
                                                <td>{{ ++$i }}</td>
                                                <td class= "uperletter">{{ $streams->HolidayName }}</td>
                                                {{-- <td>{{$streams->HolidayDate}}</td>  --}}
                                                <td>{{ date('d-m-Y', strtotime($streams->HolidayStartDate)) }}</td>
                                                <td>{{ date('d-m-Y', strtotime($streams->HolidayEndDate)) }}</td>
                                                <td>
                                                    @if($streams->for_hrms && $streams->for_academic)
                                                        <span class="badge bg-primary text-white">HRMS & Academic</span>
                                                    @elseif($streams->for_academic)
                                                        <span class="badge bg-info text-dark">Academic</span>
                                                    @elseif($streams->for_hrms)
                                                        <span class="badge bg-secondary text-white">For HRMS Only</span>
                                                    @else
                                                        <span class="badge bg-light text-dark">Not Set</span>
                                                    @endif
                                                </td>
                                                <td>{{ $streams->HolidayDescription }}</td>
                                                <td class='d-flex'>
                                                    <a class="btn btn-primary m-1"
                                                        href="{{ url('view-holidays') . '/' . $streams->HolidayID . ($filterQueryString ? '?' . $filterQueryString : '') }}">Edit</a>
                                                    <!-- <form id="deleteForm" method="post" action="{{ url('delete-holidays') }}">
                                        @csrf
                                        <input type="hidden" name="table_name" value="streams">
                                        <input type="hidden" name="delete_id" value="{{ $streams->id }}">
                                        <button type="button" class="btn btn-danger m-1" onclick="confirmDelete(event)">Delete</button>
                                    </form> -->
                                                    <a class="btn btn-raised ripple btn-danger m-1"
                                                        href="{{ url('delete-holidays') . '/' . $streams->HolidayID }}"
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

        <!-- end of main-content -->
    </div>





    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>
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

        function setupDateRange(startDateId, endDateId) {
            const startDateInput = document.getElementById(startDateId);
            const endDateInput = document.getElementById(endDateId);

            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', function() {
                    const startDate = new Date(startDateInput.value);

                    if (startDate) {
                        // Set the minimum date of the end date
                        endDateInput.min = startDateInput.value;

                        // Clear the end date if it is invalid
                        if (new Date(endDateInput.value) < startDate) {
                            endDateInput.value = '';
                        }
                    }
                });
            }
        }
        document.addEventListener('DOMContentLoaded', function() {
            $("#reset").on("click", function() {
                $("#HolidayName").val("");
                $("#HolidayStartDate").val("");
                $("#HolidayEndDate").val("");
                $("#HolidayDescription").val("");
                $("#for_hrms").prop("checked", true);
                $("#for_academic").prop("checked", false);
            });

            setupDateRange('HolidayStartDate', 'HolidayEndDate');

        })
    </script>



@endsection
