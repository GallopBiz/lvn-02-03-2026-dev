<?php

namespace App\Services\Hrms;

use App\Models\Holidays;
use App\Models\HrmsEmployee;
use App\Models\HrmsEmployeeLeaveBalance;
use App\Models\HrmsLeaveRequest;
use Carbon\Carbon;

class ConsecutiveLeavePayrollService
{
    public const CONTINUOUS_LEAVE_THRESHOLD_DAYS = 5;

    public function isTemporaryStaff(HrmsEmployee $employee): bool
    {
        $employee->loadMissing('staffType');

        return stripos((string) optional($employee->staffType)->staff_type_name, 'temp') !== false;
    }

    public function getCasualLeaveTypeId(HrmsEmployee $employee): int
    {
        return $this->isTemporaryStaff($employee) ? 5 : 1;
    }

    public function isLwpLeaveRequest($leaveRequest): bool
    {
        $isPaid = optional($leaveRequest->leaveType)->is_paid;
        if ($isPaid !== null && (int) $isPaid === 0) {
            return true;
        }
        if ((int) $leaveRequest->leave_type_id === 6) {
            return true;
        }
        $typeName = (string) (optional($leaveRequest->leaveType)->name ?? '');

        return $typeName !== '' && (
            stripos($typeName, 'without pay') !== false
            || stripos($typeName, 'leave application') !== false
        );
    }

    /**
     * Evaluate the continuous leave span (including adjacent approved/pending leaves
     * and intervening Sundays / HRMS holidays) when submitting or updating a leave request.
     *
     * @return array{total_days:int, already_deducted_paid:float, contiguous_dates:array<int,string>}
     */
    public function evaluateContiguousPaidRequestSpan(
        int $employeeId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $excludeLeaveId = null
    ): array {
        $windowStart = $startDate->copy()->subDays(15);
        $windowEnd = $endDate->copy()->addDays(15);

        $holidaySet = $this->buildHolidayDateSet($windowStart, $windowEnd);

        $existingRequests = HrmsLeaveRequest::with('leaveType')
            ->where('employee_id', $employeeId)
            ->when($excludeLeaveId, fn ($q) => $q->where('id', '!=', $excludeLeaveId))
            ->whereRaw('LOWER(status) IN (?, ?)', ['approved', 'pending'])
            ->whereDate('start_date', '<=', $windowEnd->toDateString())
            ->whereDate('end_date', '>=', $windowStart->toDateString())
            ->get();

        $activeLeaveDates = [];
        $paidRequests = [];
        foreach ($existingRequests as $req) {
            $reqIsHalf = in_array(strtolower(trim((string) $req->is_half_day)), ['1', 'true', 'yes', 'on'], true);
            if ($reqIsHalf) {
                continue;
            }
            $rs = Carbon::parse($req->start_date)->max($windowStart);
            $re = Carbon::parse($req->end_date)->min($windowEnd);
            for ($d = $rs->copy(); $d->lte($re); $d->addDay()) {
                $activeLeaveDates[$d->format('Y-m-d')] = true;
            }
            if (!$this->isLwpLeaveRequest($req)) {
                $paidRequests[] = $req;
            }
        }

        for ($d = $startDate->copy(); $d->lte($endDate); $d->addDay()) {
            $activeLeaveDates[$d->format('Y-m-d')] = true;
        }

        $spanStart = $startDate->copy();
        while ($spanStart->gt($windowStart)) {
            $prev = $spanStart->copy()->subDay();
            $prevStr = $prev->format('Y-m-d');
            if (isset($activeLeaveDates[$prevStr]) || $this->isOffDay($prev, $holidaySet)) {
                $spanStart = $prev;
            } else {
                break;
            }
        }
        while ($spanStart->lt($startDate) && $this->isOffDay($spanStart, $holidaySet) && !isset($activeLeaveDates[$spanStart->format('Y-m-d')])) {
            $spanStart->addDay();
        }

        $spanEnd = $endDate->copy();
        while ($spanEnd->lt($windowEnd)) {
            $next = $spanEnd->copy()->addDay();
            $nextStr = $next->format('Y-m-d');
            if (isset($activeLeaveDates[$nextStr]) || $this->isOffDay($next, $holidaySet)) {
                $spanEnd = $next;
            } else {
                break;
            }
        }
        while ($spanEnd->gt($endDate) && $this->isOffDay($spanEnd, $holidaySet) && !isset($activeLeaveDates[$spanEnd->format('Y-m-d')])) {
            $spanEnd->subDay();
        }

        $contiguousDates = [];
        for ($d = $spanStart->copy(); $d->lte($spanEnd); $d->addDay()) {
            $contiguousDates[] = $d->format('Y-m-d');
        }

        $alreadyDeducted = 0.0;
        $spanStartStr = $spanStart->toDateString();
        $spanEndStr = $spanEnd->toDateString();
        foreach ($paidRequests as $pr) {
            $ps = Carbon::parse($pr->start_date)->toDateString();
            $pe = Carbon::parse($pr->end_date)->toDateString();
            if ($pe < $spanStartStr || $ps > $spanEndStr) {
                continue;
            }
            if ($pr->cl_days_deducted !== null) {
                $alreadyDeducted += (float) $pr->cl_days_deducted;
            } else {
                $days = 0.0;
                for ($d = Carbon::parse($ps); $d->lte(Carbon::parse($pe)); $d->addDay()) {
                    if ($d->dayOfWeek !== Carbon::SUNDAY) {
                        $days += 1.0;
                    }
                }
                $alreadyDeducted += $days;
            }
        }

        return [
            'total_days' => count($contiguousDates),
            'already_deducted_paid' => round($alreadyDeducted, 1),
            'contiguous_dates' => $contiguousDates,
        ];
    }

    /**
     * Evaluate monthly leave, intervening holidays/weekly offs, and balance adjustments for payroll.
     *
     * @param  array<int,string>  $holidayDates
     * @param  array<int,string>  $attendanceDates
     * @param  array<int,string>  $deductibleFullDayLwpDates
     * @param  array<int,string>  $deductibleHalfDayDates
     * @return array{
     *     unApplyLeave: float,
     *     sandwichCoveredDays: float,
     *     sandwichApplied: bool,
     *     approvedPaidLeaveDays: float,
     *     unpaidHolidayDays: int,
     *     clAdjustedDays: float
     * }
     */
    public function evaluateMonthForPayroll(
        HrmsEmployee $employee,
        Carbon $startDate,
        Carbon $endDate,
        array $holidayDates,
        bool $biometricRequired,
        array $attendanceDates,
        array $deductibleFullDayLwpDates,
        array $deductibleHalfDayDates,
        float $rejectedOrUnpaidHalfDays,
        float $unapprovedHalfDaysFromBiometric,
        bool $persist = false
    ): array {
        $isTempStaff = $this->isTemporaryStaff($employee);
        $clLeaveTypeId = $this->getCasualLeaveTypeId($employee);

        $clLeaveBalanceModel = $employee->leaveBalances->where('leave_type_id', $clLeaveTypeId)->first();
        $clBalance = $clLeaveBalanceModel ? max(0.0, (float) $clLeaveBalanceModel->balance) : 0.0;

        $holidaySet = array_flip($holidayDates);
        $attendanceSet = array_flip($attendanceDates);
        $lwpFullDaySet = array_flip($deductibleFullDayLwpDates);
        $halfDayUnpaidSet = array_flip($deductibleHalfDayDates);

        // Collect approved paid leave dates, rejected full-day paid leave dates, and cross-month context
        $extendedStart = $startDate->copy()->subDays(15);
        $extendedEnd = $endDate->copy()->addDays(15);
        $extendedHolidaySet = $this->buildHolidayDateSet($extendedStart, $extendedEnd) + $holidaySet;

        $leaveDates = [];
        $rejectedPaidLeaveDates = [];
        $approvedPaidRequests = [];
        $extendedNonPresentDates = [];
        $approvedHalfDayInMonth = 0.0;

        foreach ($employee->leaveRequest as $lr) {
            $lrStatus = strtolower(trim((string) $lr->status));
            $lrIsHalfDay = in_array(strtolower(trim((string) $lr->is_half_day)), ['1', 'true', 'yes', 'on'], true);
            $isLwp = $this->isLwpLeaveRequest($lr);

            if ($lrIsHalfDay) {
                if ($lrStatus === 'approved' && !$isLwp) {
                    $period = Carbon::parse($lr->start_date)->max($startDate)
                        ->toPeriod(Carbon::parse($lr->end_date)->min($endDate));
                    foreach ($period as $d) {
                        if ($d->betweenIncluded($startDate, $endDate)) {
                            $approvedHalfDayInMonth += 0.5;
                        }
                    }
                }
                continue;
            }

            $reqStart = Carbon::parse($lr->start_date);
            $reqEnd = Carbon::parse($lr->end_date);
            if ($reqEnd->lt($extendedStart) || $reqStart->gt($extendedEnd)) {
                continue;
            }

            $clampedStart = $reqStart->copy()->max($startDate);
            $clampedEnd = $reqEnd->copy()->min($endDate);

            if ($lrStatus === 'approved' && !$isLwp) {
                $approvedPaidRequests[] = $lr;
                if ($clampedStart->lte($clampedEnd)) {
                    foreach ($clampedStart->toPeriod($clampedEnd) as $d) {
                        $leaveDates[$d->format('Y-m-d')] = true;
                    }
                }
                $extStart = $reqStart->copy()->max($extendedStart);
                $extEnd = $reqEnd->copy()->min($extendedEnd);
                foreach ($extStart->toPeriod($extEnd) as $d) {
                    $extendedNonPresentDates[$d->format('Y-m-d')] = true;
                }
            } elseif ($lrStatus === 'rejected' && !$isLwp) {
                if ($clampedStart->lte($clampedEnd)) {
                    foreach ($clampedStart->toPeriod($clampedEnd) as $d) {
                        $rejectedPaidLeaveDates[$d->format('Y-m-d')] = true;
                    }
                }
            } elseif ($isLwp && in_array($lrStatus, ['approved', 'rejected', 'pending'], true)) {
                $extStart = $reqStart->copy()->max($extendedStart);
                $extEnd = $reqEnd->copy()->min($extendedEnd);
                foreach ($extStart->toPeriod($extEnd) as $d) {
                    $extendedNonPresentDates[$d->format('Y-m-d')] = true;
                }
            }
        }

        // Also include biometric absent working days up to 15 days before startDate if needed for cross-month continuity
        $adjacentBiometricPresentSet = [];
        if ($biometricRequired && optional($employee->biometricDetails)->ess_emp_code) {
            $adjLogs = \Illuminate\Support\Facades\DB::table('hrms_employee_attendance')
                ->where('ess_emp_code', $employee->biometricDetails->ess_emp_code)
                ->where(function ($q) use ($extendedStart, $startDate, $endDate, $extendedEnd) {
                    $q->whereBetween('log_date', [$extendedStart->toDateString(), $startDate->copy()->subDay()->toDateString()])
                        ->orWhereBetween('log_date', [$endDate->copy()->addDay()->toDateString(), $extendedEnd->toDateString()]);
                })
                ->pluck('log_date');
            foreach ($adjLogs as $ld) {
                $adjacentBiometricPresentSet[Carbon::parse($ld)->format('Y-m-d')] = true;
            }
        }

        // Build day-by-day status map for the payroll month
        $allDates = [];
        for ($dateCursor = $startDate->copy(); $dateCursor->lte($endDate); $dateCursor->addDay()) {
            $dateStr = $dateCursor->format('Y-m-d');
            if ($this->isOffDay($dateCursor, $holidaySet)) {
                $allDates[$dateStr] = 'holiday';
            } elseif (isset($lwpFullDaySet[$dateStr])) {
                $allDates[$dateStr] = 'lwp';
            } elseif (!$biometricRequired && isset($leaveDates[$dateStr])) {
                $allDates[$dateStr] = 'leave';
            } elseif (isset($attendanceSet[$dateStr])) {
                $allDates[$dateStr] = 'present';
            } elseif (isset($leaveDates[$dateStr])) {
                $allDates[$dateStr] = 'leave';
            } elseif (isset($halfDayUnpaidSet[$dateStr])) {
                $allDates[$dateStr] = 'half_day_unpaid';
            } elseif (isset($rejectedPaidLeaveDates[$dateStr])) {
                $allDates[$dateStr] = 'rejected_leave';
            } else {
                $allDates[$dateStr] = 'unapplied_absent';
            }
        }

        // Group consecutive non-present days into blocks
        $blocks = [];
        $currentBlock = [];
        foreach ($allDates as $date => $status) {
            if ($status !== 'present') {
                $currentBlock[$date] = $status;
            } elseif (!empty($currentBlock)) {
                $blocks[] = $currentBlock;
                $currentBlock = [];
            }
        }
        if (!empty($currentBlock)) {
            $blocks[] = $currentBlock;
        }

        $unApplyLeave = 0.0;
        $sandwichCoveredDays = 0.0;
        $sandwichApplied = false;
        $approvedPaidLeaveDays = $approvedHalfDayInMonth;
        $unpaidHolidayDays = 0;
        $clAdjustedDays = 0.0;
        $excessTempClToRefund = 0.0;
        $autoClDatesForPermanent = [];
        $autoClDateForTemp = null;
        $tempNormalizedRequests = [];

        foreach ($blocks as $block) {
            $blockDates = array_keys($block);
            $statuses = array_values($block);

            // Find first and last active leave/absence day inside the block (trim outer holidays)
            $activeIndices = [];
            foreach ($statuses as $idx => $st) {
                if ($st !== 'holiday') {
                    $activeIndices[] = $idx;
                }
            }
            if (empty($activeIndices)) {
                continue;
            }

            $firstIdx = $activeIndices[0];
            $lastIdx = $activeIndices[count($activeIndices) - 1];
            $leaveSpan = array_slice($block, $firstIdx, $lastIdx - $firstIdx + 1, true);
            $spanDates = array_keys($leaveSpan);
            $spanStatuses = array_values($leaveSpan);
            $inMonthSpanDays = count($spanDates);

            // Compute cross-month extension ONLY when the untruncated block touches month boundaries
            $prefixDays = 0;
            if ($blockDates[0] === $startDate->format('Y-m-d')) {
                $prefixDays = $this->countCrossMonthContinuation(
                    Carbon::parse($blockDates[0]),
                    -1,
                    $extendedStart,
                    $extendedHolidaySet,
                    $extendedNonPresentDates,
                    $biometricRequired ? $adjacentBiometricPresentSet : null
                );
            }
            $suffixDays = 0;
            if ($blockDates[count($blockDates) - 1] === $endDate->format('Y-m-d')) {
                $suffixDays = $this->countCrossMonthContinuation(
                    Carbon::parse($blockDates[count($blockDates) - 1]),
                    1,
                    $extendedEnd,
                    $extendedHolidaySet,
                    $extendedNonPresentDates,
                    $biometricRequired ? $adjacentBiometricPresentSet : null
                );
            }

            $effectiveSpanDays = $inMonthSpanDays + $prefixDays + $suffixDays;

            // Count composition of $leaveSpan
            $workingLeaveDatesInSpan = [];
            $holidayDaysInSpan = 0;
            $explicitLwpCount = 0;
            $unappliedAbsentDatesInSpan = [];
            $halfDayUnpaidInSpan = 0;

            foreach ($leaveSpan as $d => $st) {
                if ($st === 'leave') {
                    $workingLeaveDatesInSpan[] = $d;
                } elseif ($st === 'holiday') {
                    $holidayDaysInSpan++;
                } elseif ($st === 'lwp' || $st === 'rejected_leave') {
                    $explicitLwpCount++;
                } elseif ($st === 'unapplied_absent') {
                    $unappliedAbsentDatesInSpan[] = $d;
                } elseif ($st === 'half_day_unpaid') {
                    $halfDayUnpaidInSpan++;
                }
            }

            $fullDaySlotsInSpan = $inMonthSpanDays - $halfDayUnpaidInSpan;
            $unappliedCount = count($unappliedAbsentDatesInSpan);

            if ($effectiveSpanDays <= self::CONTINUOUS_LEAVE_THRESHOLD_DAYS) {
                // --- UP TO 5 CONSECUTIVE DAYS: retain existing holiday/weekly off rules ---
                $holidayAdjacent = false;
                $totalStatuses = count($statuses);
                for ($i = 0; $i < $totalStatuses; $i++) {
                    if ($statuses[$i] === 'holiday') {
                        $prev = $statuses[$i - 1] ?? null;
                        $j = $i;
                        while ($j + 1 < $totalStatuses && $statuses[$j + 1] === 'holiday') {
                            $j++;
                        }
                        $next = $statuses[$j + 1] ?? null;
                        if ($prev === 'leave' && $next === 'leave') {
                            $holidayAdjacent = true;
                            break;
                        }
                        $i = $j;
                    }
                }
                $startStatus = $statuses[0];
                $endStatus = $statuses[count($statuses) - 1];
                $sandwichDays = count($blockDates);

                if ($isTempStaff && $sandwichDays > 2 && $startStatus === 'leave' && $endStatus === 'leave' && $holidayAdjacent) {
                    $allDaysApproved = true;
                    foreach ($blockDates as $bd) {
                        $dObj = Carbon::parse($bd)->startOfDay();
                        $exists = HrmsLeaveRequest::where('employee_id', $employee->id)
                            ->where('leave_type_id', 5)
                            ->whereRaw('LOWER(status) = ?', ['approved'])
                            ->whereDate('start_date', '<=', $dObj)
                            ->whereDate('end_date', '>=', $dObj)
                            ->exists();
                        if (!$exists) {
                            $allDaysApproved = false;
                            break;
                        }
                    }

                    if ($allDaysApproved) {
                        $sandwichCoveredDays += $sandwichDays;
                        $sandwichApplied = true;
                        $approvedPaidLeaveDays += $sandwichDays;
                    } elseif ($clBalance >= $sandwichDays) {
                        $clBalance -= $sandwichDays;
                        $sandwichCoveredDays += $sandwichDays;
                        $sandwichApplied = true;
                        $approvedPaidLeaveDays += $sandwichDays;

                        if ($persist) {
                            $clStartDate = Carbon::parse($blockDates[0]);
                            $clEndDate = Carbon::parse($blockDates[count($blockDates) - 1]);
                            $existingApprovedLeave = HrmsLeaveRequest::where('employee_id', $employee->id)
                                ->where('leave_type_id', 5)
                                ->where('start_date', $clStartDate)
                                ->where('end_date', $clEndDate)
                                ->whereRaw('LOWER(status) = ?', ['approved'])
                                ->first();
                            if (!$existingApprovedLeave) {
                                HrmsLeaveRequest::create([
                                    'employee_id' => $employee->id,
                                    'leave_type_id' => 5,
                                    'start_date' => $clStartDate,
                                    'end_date' => $clEndDate,
                                    'status' => 'Approved',
                                    'reason' => 'Sandwich Rule Applied - Auto Approved',
                                ]);
                            }
                        }
                    } else {
                        $sandwichApplied = true;
                        $unApplyLeave += $sandwichDays;
                    }
                } else {
                    $approvedPaidLeaveDays += count($workingLeaveDatesInSpan);
                    $unApplyLeave += $explicitLwpCount;

                    if (!$isTempStaff && $unappliedCount > 0) {
                        $alloc = CasualLeaveBalanceService::allocate($clBalance, (float) $unappliedCount);
                        $clUsed = (float) $alloc['cl_days'];
                        $lwpFromUnapplied = (float) $alloc['lwp_days'];
                        $clBalance = round($clBalance - $clUsed, 1);
                        $clAdjustedDays += $clUsed;
                        $approvedPaidLeaveDays += $clUsed;
                        $unApplyLeave += $lwpFromUnapplied;

                        if ($persist && $clUsed > 0) {
                            $wholeDays = (int) floor($clUsed);
                            foreach (array_slice($unappliedAbsentDatesInSpan, 0, $wholeDays) as $dStr) {
                                $autoClDatesForPermanent[] = $dStr;
                            }
                        }
                    } else {
                        $unApplyLeave += $unappliedCount;
                    }
                }

                continue;
            }

            // --- MORE THAN 5 CONSECUTIVE DAYS (> 5): weekly offs & public holidays inside span are unpaid ---
            $sandwichApplied = $holidayDaysInSpan > 0;
            $unpaidHolidayDays += $holidayDaysInSpan;
            $sandwichCoveredDays += $holidayDaysInSpan;

            if (!$isTempStaff) {
                // Permanent staff:
                // - Approved paid leave working days stay paid (already deducted on application)
                // - Weekly offs & holidays inside >5-day period are unpaid (LWP)
                // - Explicit LWP/rejected leave working days are unpaid (LWP)
                // - Unapplied absences without leave application check CL balance first, remainder LWP
                $approvedPaidLeaveDays += count($workingLeaveDatesInSpan);
                $unApplyLeave += $holidayDaysInSpan + $explicitLwpCount;

                if ($unappliedCount > 0) {
                    $alloc = CasualLeaveBalanceService::allocate($clBalance, (float) $unappliedCount);
                    $clUsed = (float) $alloc['cl_days'];
                    $lwpFromUnapplied = (float) $alloc['lwp_days'];
                    $clBalance = round($clBalance - $clUsed, 1);
                    $clAdjustedDays += $clUsed;
                    $approvedPaidLeaveDays += $clUsed;
                    $unApplyLeave += $lwpFromUnapplied;

                    if ($persist && $clUsed > 0) {
                        $wholeDays = (int) floor($clUsed);
                        foreach (array_slice($unappliedAbsentDatesInSpan, 0, $wholeDays) as $dStr) {
                            $autoClDatesForPermanent[] = $dStr;
                        }
                    }
                }
            } else {
                // Temporary staff (> 5 consecutive days):
                // - If accumulated leave balance is available (or 1 paid day already deducted for this block),
                //   allow ONLY 1 paid leave day from balance and treat all remaining days (including holidays/weekly offs) as LWP.
                // - If no leave balance is available, treat ALL days in the span as LWP.
                $spanStartStr = $spanDates[0];
                $spanEndStr = $spanDates[count($spanDates) - 1];

                $overlappingPaid = [];
                $alreadyDeducted = 0.0;
                $paidGrantedInPriorMonth = false;

                foreach ($approvedPaidRequests as $pr) {
                    $ps = Carbon::parse($pr->start_date)->toDateString();
                    $pe = Carbon::parse($pr->end_date)->toDateString();
                    if ($pe < $spanStartStr || $ps > $spanEndStr) {
                        continue;
                    }
                    $overlappingPaid[] = $pr;
                    if ($ps < $startDate->toDateString() && $pr->cl_days_deducted !== null && (float) $pr->cl_days_deducted <= 1.0) {
                        $paidGrantedInPriorMonth = true;
                    }
                    if ($pr->cl_days_deducted !== null) {
                        $alreadyDeducted += (float) $pr->cl_days_deducted;
                    } else {
                        $reqWeekdays = 0.0;
                        $rs = Carbon::parse($ps)->max($startDate);
                        $re = Carbon::parse($pe)->min($endDate);
                        for ($d = $rs->copy(); $d->lte($re); $d->addDay()) {
                            if ($d->dayOfWeek !== Carbon::SUNDAY && !isset($holidaySet[$d->format('Y-m-d')])) {
                                $reqWeekdays += 1.0;
                            }
                        }
                        $alreadyDeducted += $reqWeekdays;
                    }
                }

                $paidAllowedForBlock = 0.0;
                if (!empty($overlappingPaid)) {
                    if ($paidGrantedInPriorMonth) {
                        $paidAllowedForBlock = 0.0;
                    } elseif ($alreadyDeducted > 0) {
                        $paidAllowedForBlock = min(1.0, $alreadyDeducted);
                        if ($alreadyDeducted > 1.0) {
                            $excessTempClToRefund += round($alreadyDeducted - 1.0, 1);
                            $tempNormalizedRequests = array_merge($tempNormalizedRequests, $overlappingPaid);
                        }
                    } elseif ($clBalance > 0) {
                        $paidAllowedForBlock = min(1.0, $clBalance);
                        $clBalance = round($clBalance - $paidAllowedForBlock, 1);
                        $clAdjustedDays += $paidAllowedForBlock;
                    }
                } elseif ($unappliedCount > 0 && $clBalance > 0) {
                    $paidAllowedForBlock = min(1.0, $clBalance);
                    $clBalance = round($clBalance - $paidAllowedForBlock, 1);
                    $clAdjustedDays += $paidAllowedForBlock;
                    if ($persist && $paidAllowedForBlock >= 1.0) {
                        $autoClDateForTemp = $unappliedAbsentDatesInSpan[0];
                    }
                }

                $paidAllowedForBlock = min($paidAllowedForBlock, (float) $fullDaySlotsInSpan);
                $approvedPaidLeaveDays += $paidAllowedForBlock;
                $unApplyLeave += max(0.0, (float) $fullDaySlotsInSpan - $paidAllowedForBlock);
            }
        }

        // Persist balance updates and auto-CL tracking records only during actual payroll generation
        if ($persist) {
            if ($excessTempClToRefund > 0) {
                $this->adjustLeaveBalance($employee->id, $clLeaveTypeId, $excessTempClToRefund);
                $firstAssigned = false;
                foreach ($tempNormalizedRequests as $req) {
                    $req->cl_days_deducted = $firstAssigned ? 0.0 : 1.0;
                    $firstAssigned = true;
                    $req->save();
                }
            }

            if ($clAdjustedDays > 0) {
                $this->adjustLeaveBalance($employee->id, $clLeaveTypeId, -$clAdjustedDays);
            }

            foreach ($autoClDatesForPermanent as $dStr) {
                $this->createAutoApprovedClIfMissing($employee->id, 1, $dStr, 'Auto Adjusted from CL (Unapplied Leave)');
            }

            if ($autoClDateForTemp !== null) {
                $this->createAutoApprovedClIfMissing($employee->id, 5, $autoClDateForTemp, 'Auto Adjusted 1 Paid Day from CL-T (>5 Days Leave)');
            }
        }

        $unApplyLeave += $rejectedOrUnpaidHalfDays + $unapprovedHalfDaysFromBiometric;

        return [
            'unApplyLeave' => round($unApplyLeave, 1),
            'sandwichCoveredDays' => $sandwichCoveredDays,
            'sandwichApplied' => $sandwichApplied,
            'approvedPaidLeaveDays' => round($approvedPaidLeaveDays, 1),
            'unpaidHolidayDays' => $unpaidHolidayDays,
            'clAdjustedDays' => round($clAdjustedDays, 1),
        ];
    }

    private function buildHolidayDateSet(Carbon $from, Carbon $to): array
    {
        $holidays = Holidays::forHrms()
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('HolidayStartDate', [$from->toDateString(), $to->toDateString()])
                    ->orWhereBetween('HolidayEndDate', [$from->toDateString(), $to->toDateString()])
                    ->orWhere(fn ($sq) => $sq->where('HolidayStartDate', '<=', $from->toDateString())
                        ->where('HolidayEndDate', '>=', $to->toDateString()));
            })
            ->get();

        $set = [];
        foreach ($holidays as $holiday) {
            $hs = Carbon::parse($holiday->HolidayStartDate)->max($from);
            $he = Carbon::parse($holiday->HolidayEndDate ?: $holiday->HolidayStartDate)->min($to);
            if ($hs->lte($he)) {
                foreach ($hs->toPeriod($he) as $day) {
                    $set[$day->format('Y-m-d')] = true;
                }
            }
        }

        return $set;
    }

    private function isOffDay(Carbon $date, array $holidaySet): bool
    {
        return $date->dayOfWeek === Carbon::SUNDAY || isset($holidaySet[$date->format('Y-m-d')]);
    }

    private function countCrossMonthContinuation(
        Carbon $edgeDate,
        int $stepDays,
        Carbon $limitDate,
        array $holidaySet,
        array $nonPresentDates,
        ?array $biometricPresentSet
    ): int {
        $count = 0;
        $trailingHolidays = 0;
        $cursor = $edgeDate->copy()->addDays($stepDays);

        while (($stepDays < 0 && $cursor->gte($limitDate)) || ($stepDays > 0 && $cursor->lte($limitDate))) {
            $dStr = $cursor->format('Y-m-d');
            if ($this->isOffDay($cursor, $holidaySet)) {
                $trailingHolidays++;
            } elseif (isset($nonPresentDates[$dStr])) {
                $count += $trailingHolidays + 1;
                $trailingHolidays = 0;
            } elseif ($biometricPresentSet !== null && !isset($biometricPresentSet[$dStr])) {
                // Only count unapplied absent across boundary if biometric attendance is required
                $count += $trailingHolidays + 1;
                $trailingHolidays = 0;
            } else {
                break;
            }
            $cursor->addDays($stepDays);
        }

        return $count;
    }

    private function adjustLeaveBalance(int $employeeId, int $leaveTypeId, float $delta): void
    {
        $balance = HrmsEmployeeLeaveBalance::where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->first();
        if ($balance) {
            $balance->balance = round(max(0.0, (float) $balance->balance + $delta), 1);
            $balance->save();
        }
    }

    private function createAutoApprovedClIfMissing(int $employeeId, int $leaveTypeId, string $dateStr, string $reason): void
    {
        $exists = HrmsLeaveRequest::where('employee_id', $employeeId)
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->exists();

        if (!$exists) {
            HrmsLeaveRequest::create([
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $dateStr,
                'end_date' => $dateStr,
                'status' => 'approved',
                'cl_days_deducted' => 1.0,
                'reason' => $reason,
            ]);
        }
    }
}
