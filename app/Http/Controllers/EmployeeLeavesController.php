<?php

namespace App\Http\Controllers;

use App\Models\CommanModel;
use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLeaveBalance;
use App\Models\HrmsLeaveRequest;
use App\Models\HrmsLeaveStaffAllocation;
use App\Models\HrmsLeaveType;
use App\Models\Leaverequests;
use App\Models\Employees;
use App\Models\HrmsLeaveDatewiseEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Validator;
use App\Jobs\SendLeaveNotificationJob;
use App\Mail\LeaveAppliedNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\Hrms\CasualLeaveBalanceService;
use App\Services\Hrms\ConsecutiveLeavePayrollService;

class EmployeeLeavesController extends Controller
{
		public function index(Request $request)
	{
		$query = HrmsLeaveRequest::with(['employee', 'leaveType']);

		// Employee wise filter
		if ($request->filled('employee_id')) {
			$query->where('employee_id', $request->employee_id);
		}

		// Leave status wise filter
		if ($request->filled('status')) {
			$query->where('status', $request->status);
		}

		// From date
		if ($request->filled('from_date')) {
            $query->whereDate('start_date', '>=', $request->from_date);
		}

		// To date
		if ($request->filled('to_date')) {
			$query->whereDate('end_date', '<=', $request->to_date);
		}

		// Search (employee name / reason)
		if ($request->filled('search')) {
			$search = $request->search;
			$query->where(function ($q) use ($search) {
				$q->whereHas('employee', function ($qq) use ($search) {
					$qq->where('first_name', 'like', "%$search%")
					   ->orWhere('last_name', 'like', "%$search%");
				})
				->orWhere('reason', 'like', "%$search%");
			});
		}

		$results = $query->orderBy('id', 'desc')->get();
		/* Manual pagination (same pattern as Daily Collection) */
		$page = Paginator::resolveCurrentPage('page');
		$perPage = 20;
		$total = $results->count();

		$paginatedResults = $results
			->slice(($page - 1) * $perPage, $perPage)
			->values();

		$stream = new LengthAwarePaginator(
			$paginatedResults,
			$total,
			$perPage,
			$page,
			[
				'path' => Paginator::resolveCurrentPath(),
				'pageName' => 'page',
			]
		);

		$employees = HrmsEmployee::active()
			->orderBy('first_name')
			->orderBy('last_name')
			->get();
		$leaveTypes = HrmsLeaveType::all();
		$leaveTypesByStaffType = HrmsLeaveStaffAllocation::with('leaveType')
			->get()
			->groupBy('hrms_staff_type_id')
			->map(function ($allocations) {
				return $allocations->pluck('leaveType')->filter();
			});

		return view(
			'backend.HRMS.employeeleaverequests',
			compact('stream', 'employees', 'leaveTypes', 'leaveTypesByStaffType')
		);
	}

    public function export(Request $request)
    {
        $query = HrmsLeaveRequest::with(['employee', 'leaveType']);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('start_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('end_date', '<=', $request->to_date);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('employee', function ($qq) use ($search) {
                    $qq->where('first_name', 'like', "%$search%")
                       ->orWhere('last_name', 'like', "%$search%");
                })
                ->orWhere('reason', 'like', "%$search%");
            });
        }

        $leaveRequests = $query->orderBy('id', 'desc')->get();
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename=Employee_Leave_Requests.csv',
        ];

        return response()->stream(function () use ($leaveRequests) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Sr.', 'Employee Name', 'Start Date', 'End Date', 'Total Leaves',
                'Leave Type', 'Half Day Type', 'Reason', 'Status', 'Leave Submitted Date & Time',
            ]);

            foreach ($leaveRequests as $index => $leaveRequest) {
                $totalLeaves = $leaveRequest->is_half_day
                    ? 0.5
                    : Carbon::parse($leaveRequest->start_date)->diffInDays(Carbon::parse($leaveRequest->end_date)) + 1;
                $employeeName = trim(($leaveRequest->employee->first_name ?? '') . ' ' . ($leaveRequest->employee->last_name ?? ''));

                fputcsv($output, [
                    $index + 1,
                    $employeeName,
                    $leaveRequest->start_date,
                    $leaveRequest->end_date,
                    $totalLeaves,
                    $leaveRequest->leaveType->name ?? 'N/A',
                    $leaveRequest->is_half_day ? ucfirst($leaveRequest->half_day_type) . ' Half' : '-',
                    $leaveRequest->reason,
                    $leaveRequest->status,
                    $leaveRequest->created_at ? $leaveRequest->created_at->format('d-m-Y h:i A') : '-',
                ]);
            }

            fclose($output);
        }, 200, $headers);
    }


    public function getLeaveTypesByEmployee(Request $request) {
        $employeeId = $request->employee_id;
        $employee = HrmsEmployee::where('id', $employeeId)->first();
        $leaveAllocated = HrmsLeaveStaffAllocation::where('hrms_staff_type_id', $employee->staff_type_id)->get();
        $leaveAllocatedIds = $leaveAllocated->pluck('leave_type_id')->toArray();
        $leaveTypes = HrmsLeaveType::whereIn('id', $leaveAllocatedIds)->get();
        foreach ($leaveTypes as $leaveType) {
            $employeeLeaveBalance = HrmsEmployeeLeaveBalance::where('employee_id', $employeeId)->where('leave_type_id', $leaveType->id)->first();
            $leaveType->name = $leaveType->name.'('.$employeeLeaveBalance->balance.' available)';
        }
        return response()->json($leaveTypes);
    }

    public function view($id) {
        $stream_master = HrmsLeaveRequest::where('id',$id)->first();
        $stream = HrmsLeaveRequest::orderBy('id','desc')->paginate(5); 
        $employees = HrmsEmployee::where(function($q) use ($stream_master) {
            $q->where('employee_status', 'active');
            if ($stream_master && $stream_master->employee_id) {
                $q->orWhere('id', $stream_master->employee_id);
            }
        })->orderBy('first_name')->orderBy('last_name')->get();

        $employee = HrmsEmployee::where('id', $stream_master->employee_id)->first();
        $leaveAllocated = HrmsLeaveStaffAllocation::where('hrms_staff_type_id', $employee->staff_type_id)->get();
        $leaveAllocatedIds = $leaveAllocated->pluck('leave_type_id')->toArray();
        $leaveTypes = HrmsLeaveType::whereIn('id', $leaveAllocatedIds)->get();
        foreach ($leaveTypes as $leaveType) {
            $employeeLeaveBalance = HrmsEmployeeLeaveBalance::where('employee_id', $stream_master->employee_id)->where('leave_type_id', $leaveType->id)->first();
            $leaveType->name = $leaveType->name.'('.$employeeLeaveBalance->balance.' available)';
        }
        return view('backend.HRMS.leaverequests', compact('stream_master','stream','leaveTypes','employees'));
    }

	public function updateLeaveStatus(Request $request, $id)
{
    $mainRequest = HrmsLeaveRequest::findOrFail($id);
    $newStatus = $request->input('status');
	$isHalfDay = in_array(strtolower(trim((string) $mainRequest->is_half_day)), ['1', 'true', 'yes', 'on'], true);

	if (!in_array($newStatus, ['approved', 'rejected'])) {
	    return back()->with('error', 'Invalid status.');
	}

	if ($isHalfDay) {
	    $this->ensureHalfDayCasualLeaveDeducted($mainRequest);
	}

	$employee = HrmsEmployee::find($mainRequest->employee_id);
	$originalLeaveType = HrmsLeaveType::find($mainRequest->leave_type_id);

    /*
    |--------------------------------------------------------------------------
    | LEAVE ROLLBACK ON REJECTION – ONLY ONCE
    |--------------------------------------------------------------------------
    */
    if ($newStatus === 'rejected' && $mainRequest->rollback_done == 0) {
        if ($isHalfDay) {
            if ($mainRequest->cl_days_deducted !== null && $employee) {
                app(CasualLeaveBalanceService::class)->refund(
                    $employee,
                    (float) $mainRequest->cl_days_deducted
                );
            }
        } elseif ($originalLeaveType && $originalLeaveType->is_paid) {
            if ($mainRequest->cl_days_deducted !== null) {
                $leaveBalance = HrmsEmployeeLeaveBalance::where('employee_id', $mainRequest->employee_id)
                    ->where('leave_type_id', $mainRequest->leave_type_id)
                    ->first();
                if ($leaveBalance) {
                    $leaveBalance->balance = round((float) $leaveBalance->balance + (float) $mainRequest->cl_days_deducted, 1);
                    $leaveBalance->save();
                }
            } else {
                $period = CarbonPeriod::create(
                    Carbon::parse($mainRequest->start_date),
                    Carbon::parse($mainRequest->end_date)
                );

                foreach ($period as $date) {
                    if ($date->dayOfWeek !== Carbon::SUNDAY) {
                        $leaveBalance = HrmsEmployeeLeaveBalance::where('employee_id', $mainRequest->employee_id)
                            ->where('leave_type_id', $mainRequest->leave_type_id)
                            ->first();

                        if ($leaveBalance) {
                            $leaveBalance->balance = round((float) $leaveBalance->balance + 1, 1);
                            $leaveBalance->save();
                        }
                    }
                }
            }
        }

        // mark rollback as completed
        $mainRequest->rollback_done = 1;
    }

    // update status
    $mainRequest->status = $newStatus;
    $mainRequest->save();

    /*
    |--------------------------------------------------------------------------
    | APPROVAL LOGIC WITH DATE-WISE LEAVE TYPE ADJUSTMENT
    |--------------------------------------------------------------------------
    */
    if ($newStatus === 'approved') {
        $leaveTypesByDate = $request->input('leave_types', []);
        if ($isHalfDay && empty($leaveTypesByDate)) {
            $leaveTypesByDate[$mainRequest->start_date] = $mainRequest->leave_type_id;
        }

        DB::transaction(function () use (
            $mainRequest,
            $employee,
            $originalLeaveType,
            $leaveTypesByDate,
            $isHalfDay
        ) {
            $remainingTrackedDeducted = $mainRequest->cl_days_deducted !== null && !$isHalfDay
                ? (float) $mainRequest->cl_days_deducted
                : null;

            foreach ($leaveTypesByDate as $date => $newLeaveTypeId) {
                $newLeaveTypeId = (int) $newLeaveTypeId;
                $newLeaveType = HrmsLeaveType::find($newLeaveTypeId);

                if ($isHalfDay) {
                    $clDaysDeducted = $mainRequest->cl_days_deducted;
                } elseif ($remainingTrackedDeducted !== null && $newLeaveType && $newLeaveType->is_paid) {
                    $clDaysDeducted = $remainingTrackedDeducted;
                    $remainingTrackedDeducted = 0.0;
                } else {
                    $clDaysDeducted = null;
                }

                // If Admin changed the leave type for this date:
                if ($newLeaveTypeId !== (int) $mainRequest->leave_type_id) {
                    // 1. Refund the originally deducted leave balance for this day
                    if ($isHalfDay) {
                        if ($mainRequest->cl_days_deducted !== null && $employee) {
                            app(CasualLeaveBalanceService::class)->refund(
                                $employee,
                                (float) $mainRequest->cl_days_deducted
                            );
                            $clDaysDeducted = null;
                        }
                    } elseif ($originalLeaveType && $originalLeaveType->is_paid) {
                        $refundStep = 1.0;
                        if ($remainingTrackedDeducted !== null) {
                            $refundStep = min(1.0, $remainingTrackedDeducted);
                            $remainingTrackedDeducted = round(max(0.0, $remainingTrackedDeducted - $refundStep), 1);
                        }
                        if ($refundStep > 0) {
                            $oldBalance = HrmsEmployeeLeaveBalance::where('employee_id', $mainRequest->employee_id)
                                ->where('leave_type_id', $mainRequest->leave_type_id)
                                ->first();
                            if ($oldBalance) {
                                $oldBalance->balance = round((float) $oldBalance->balance + $refundStep, 1);
                                $oldBalance->save();
                            }
                        }
                    }

                    // 2. If the newly selected leave type is paid, deduct for this day
                    if ($newLeaveType && $newLeaveType->is_paid) {
                        if ($isHalfDay && $employee) {
                            $clDaysDeducted = app(CasualLeaveBalanceService::class)->deduct($employee, 0.5);
                        } else {
                            $newBalance = HrmsEmployeeLeaveBalance::where('employee_id', $mainRequest->employee_id)
                                ->where('leave_type_id', $newLeaveTypeId)
                                ->first();
                            if ($newBalance) {
                                $newBalance->balance = round((float) $newBalance->balance - 1, 1);
                                $newBalance->save();
                            }
                        }
                    }
                }

                HrmsLeaveRequest::create([
                    'employee_id' => $mainRequest->employee_id,
                    'leave_type_id' => $newLeaveTypeId,
                    'start_date' => $date,
                    'end_date' => $date,
                    'reason' => $mainRequest->reason,
                    'status' => 'approved',
                    'is_half_day' => $mainRequest->is_half_day,
                    'half_day_type' => $mainRequest->half_day_type,
                    'cl_days_deducted' => $clDaysDeducted,
                    'is_admin_modified' => (bool) ($mainRequest->is_admin_modified ?? false),
                    'modified_by' => $mainRequest->modified_by ?? null,
                    'modified_at' => $mainRequest->modified_at ?? null,
                    'admin_modification_note' => $mainRequest->admin_modification_note ?? null,
                ]);
            }

            $mainRequest->delete();
        });
    }

    return back()->with('success', 'Leave request processed date-wise.');
}

    public function editLeaveRequest(Request $request, $id)
    {
        $leaveRequest = HrmsLeaveRequest::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'leave_type_id' => 'required|integer|exists:hrms_leave_types,id',
            'reason' => 'required|string',
            'half_day_type' => 'nullable|in:first,second',
            'admin_remark' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('error', $validator->errors()->first());
        }

        Carbon::setWeekendDays([Carbon::SUNDAY]);
        $oldStart = Carbon::parse($leaveRequest->start_date);
        $oldEnd = Carbon::parse($leaveRequest->end_date);
        $newStart = Carbon::parse($request->input('start_date'));
        $newEnd = Carbon::parse($request->input('end_date'));

        $oldIsHalfDay = in_array(strtolower(trim((string) $leaveRequest->is_half_day)), ['1', 'true', 'yes', 'on'], true);
        $newIsHalfDay = $request->boolean('is_half_day');
        $oldHalfDayType = $oldIsHalfDay ? strtolower(trim((string) $leaveRequest->half_day_type)) : '';
        $newHalfDayType = $newIsHalfDay ? strtolower(trim((string) ($request->input('half_day_type') ?: 'first'))) : null;

        if ($newIsHalfDay && !$newStart->equalTo($newEnd)) {
            return back()->with('error', 'Half day leave is only allowed for a single day.');
        }

        $employee = HrmsEmployee::findOrFail($leaveRequest->employee_id);
        $oldLeaveType = HrmsLeaveType::find($leaveRequest->leave_type_id);
        $newLeaveTypeId = (int) $request->input('leave_type_id');
        $newLeaveType = HrmsLeaveType::findOrFail($newLeaveTypeId);

        $statusLower = strtolower(trim((string) $leaveRequest->status));
        $balanceIsActive = $statusLower !== 'rejected' && empty($leaveRequest->rollback_done);

        $oldDays = $oldIsHalfDay ? 0.5 : ($oldStart->diffInWeekdays($oldEnd) + 1);
        $newDays = $newIsHalfDay ? 0.5 : ($newStart->diffInWeekdays($newEnd) + 1);

        try {
            DB::transaction(function () use (
                $leaveRequest,
                $employee,
                $oldLeaveType,
                $newLeaveType,
                $newLeaveTypeId,
                $oldIsHalfDay,
                $newIsHalfDay,
                $oldHalfDayType,
                $newHalfDayType,
                $oldStart,
                $oldEnd,
                $newStart,
                $newEnd,
                $oldDays,
                $newDays,
                $balanceIsActive,
                $request
            ) {
                $newClDaysDeducted = $leaveRequest->cl_days_deducted;

                if ($balanceIsActive) {
                    // 1. Reverse previous leave balance deduction
                    if ($oldIsHalfDay) {
                        if ($leaveRequest->cl_days_deducted !== null) {
                            app(CasualLeaveBalanceService::class)->refund(
                                $employee,
                                (float) $leaveRequest->cl_days_deducted
                            );
                        } elseif ($oldLeaveType && $oldLeaveType->is_paid) {
                            $oldBalance = HrmsEmployeeLeaveBalance::where('employee_id', $employee->id)
                                ->where('leave_type_id', $leaveRequest->leave_type_id)
                                ->lockForUpdate()
                                ->first();
                            if ($oldBalance) {
                                $oldBalance->balance = round((float) $oldBalance->balance + 0.5, 1);
                                $oldBalance->save();
                            }
                        }
                    } elseif ($oldLeaveType && $oldLeaveType->is_paid) {
                        $refundOld = $leaveRequest->cl_days_deducted !== null
                            ? (float) $leaveRequest->cl_days_deducted
                            : (float) $oldDays;
                        $oldBalance = HrmsEmployeeLeaveBalance::where('employee_id', $employee->id)
                            ->where('leave_type_id', $leaveRequest->leave_type_id)
                            ->lockForUpdate()
                            ->first();
                        if ($oldBalance) {
                            $oldBalance->balance = round((float) $oldBalance->balance + $refundOld, 1);
                            $oldBalance->save();
                        }
                    }

                    // 2. Apply updated leave balance deduction
                    $newClDaysDeducted = null;
                    if ($newIsHalfDay) {
                        if ($newLeaveType->is_paid) {
                            $newClDaysDeducted = app(CasualLeaveBalanceService::class)->deduct($employee, 0.5);
                        }
                    } elseif ($newLeaveType->is_paid) {
                        $consecutiveService = app(ConsecutiveLeavePayrollService::class);
                        $newBalance = HrmsEmployeeLeaveBalance::where('employee_id', $employee->id)
                            ->where('leave_type_id', $newLeaveTypeId)
                            ->lockForUpdate()
                            ->first();
                        $isTempPaidOverLimit = false;
                        $deductAmount = (float) $newDays;
                        if ($consecutiveService->isTemporaryStaff($employee)) {
                            $spanInfo = $consecutiveService->evaluateContiguousPaidRequestSpan((int) $employee->id, $newStart, $newEnd, (int) $leaveRequest->id);
                            if ($spanInfo['total_days'] > ConsecutiveLeavePayrollService::CONTINUOUS_LEAVE_THRESHOLD_DAYS) {
                                $isTempPaidOverLimit = true;
                                $remainingCap = max(0.0, 1.0 - (float) $spanInfo['already_deducted_paid']);
                                $deductAmount = round(min((float) ($newBalance ? $newBalance->balance : 0), $remainingCap), 1);
                                $newClDaysDeducted = $deductAmount;
                            }
                        }
                        if (!$newBalance || (!$isTempPaidOverLimit && (float) $newBalance->balance < $deductAmount)) {
                            throw new \DomainException("Insufficient leave balance in {$newLeaveType->name} ({$deductAmount} day(s) required).");
                        }
                        $newBalance->balance = round(max(0.0, (float) $newBalance->balance - $deductAmount), 1);
                        $newBalance->save();
                    }
                } elseif (!$newIsHalfDay) {
                    $newClDaysDeducted = null;
                }

                $changes = [];
                if ((int) $leaveRequest->leave_type_id !== $newLeaveTypeId) {
                    $oldName = $oldLeaveType->name ?? 'N/A';
                    $changes[] = "Leave Type: {$oldName} -> {$newLeaveType->name}";
                }
                if ($oldStart->toDateString() !== $newStart->toDateString() || $oldEnd->toDateString() !== $newEnd->toDateString()) {
                    $changes[] = 'Dates: ' . $oldStart->format('d-m-Y') . ' to ' . $oldEnd->format('d-m-Y')
                        . ' -> ' . $newStart->format('d-m-Y') . ' to ' . $newEnd->format('d-m-Y');
                }
                $oldHalfLabel = $oldIsHalfDay ? ucfirst($oldHalfDayType ?: 'first') . ' Half' : 'Full Day';
                $newHalfLabel = $newIsHalfDay ? ucfirst($newHalfDayType) . ' Half' : 'Full Day';
                if ($oldHalfLabel !== $newHalfLabel) {
                    $changes[] = "Duration: {$oldHalfLabel} -> {$newHalfLabel}";
                }
                $newReason = trim((string) $request->input('reason'));
                if (trim((string) $leaveRequest->reason) !== $newReason) {
                    $changes[] = 'Note updated';
                }
                $adminRemark = trim((string) $request->input('admin_remark', ''));
                if ($adminRemark !== '') {
                    $changes[] = "Remark: {$adminRemark}";
                }

                $updateData = [
                    'leave_type_id' => $newLeaveTypeId,
                    'start_date' => $newStart->toDateString(),
                    'end_date' => $newEnd->toDateString(),
                    'reason' => $newReason,
                    'is_half_day' => $newIsHalfDay ? 1 : 0,
                    'half_day_type' => $newIsHalfDay ? $newHalfDayType : null,
                    'cl_days_deducted' => $newClDaysDeducted,
                ];

                if (!empty($changes) && Schema::hasColumn('hrms_leave_requests', 'is_admin_modified')) {
                    $summary = implode(' | ', $changes);
                    $existingNote = trim((string) ($leaveRequest->admin_modification_note ?? ''));
                    $updateData['is_admin_modified'] = true;
                    $updateData['modified_by'] = auth()->id();
                    $updateData['modified_at'] = now();
                    $updateData['admin_modification_note'] = $existingNote !== ''
                        ? ($existingNote . '; ' . $summary)
                        : $summary;
                }

                $leaveRequest->update($updateData);
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Leave request updated successfully.');
    }

    private function ensureHalfDayCasualLeaveDeducted(HrmsLeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->cl_days_deducted !== null) {
            return;
        }

        $employee = HrmsEmployee::findOrFail($leaveRequest->employee_id);
        $leaveType = HrmsLeaveType::find($leaveRequest->leave_type_id);

        DB::transaction(function () use ($leaveRequest, $employee, $leaveType) {
            if ($leaveType && $leaveType->is_paid && !$leaveRequest->rollback_done) {
                $requestedBalance = HrmsEmployeeLeaveBalance::where('employee_id', $leaveRequest->employee_id)
                    ->where('leave_type_id', $leaveRequest->leave_type_id)
                    ->lockForUpdate()
                    ->first();

                if ($requestedBalance) {
                    $requestedBalance->balance = round((float) $requestedBalance->balance + 0.5, 1);
                    $requestedBalance->save();
                }
            }

            $leaveRequest->cl_days_deducted = app(CasualLeaveBalanceService::class)->deduct($employee, 0.5);
            $leaveRequest->save();
        });
    }





    public function delete($id){
        $stream = Leaverequests::findOrFail($id);
        $stream->delete();
        return redirect()->route('leaverequests')->with('success','Deleted successfully.');
    }
}
