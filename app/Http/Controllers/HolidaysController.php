<?php

namespace App\Http\Controllers;
use App\Models\CommanModel;
use App\Models\Holidays;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HolidaysController extends Controller
{
    private function prepareHolidayListingData(Request $request): array
    {
        $selectedMonth = $request->filled('month') ? (int) $request->input('month') : null;
        if ($selectedMonth !== null && ($selectedMonth < 1 || $selectedMonth > 12)) {
            $selectedMonth = null;
        }

        $selectedYear = $request->filled('year') ? (int) $request->input('year') : null;
        if ($selectedYear !== null && ($selectedYear < 1900 || $selectedYear > 2100)) {
            $selectedYear = null;
        }

        $allHolidays = Holidays::all();

        $years = [];
        foreach ($allHolidays as $holiday) {
            if (!empty($holiday->HolidayStartDate)) {
                $startYear = Carbon::parse($holiday->HolidayStartDate)->year;
                $endYear = !empty($holiday->HolidayEndDate)
                    ? Carbon::parse($holiday->HolidayEndDate)->year
                    : $startYear;
                for ($y = min($startYear, $endYear); $y <= max($startYear, $endYear); $y++) {
                    $years[$y] = $y;
                }
            }
        }
        $currentYear = (int) date('Y');
        $years[$currentYear] = $currentYear;
        if ($selectedYear !== null) {
            $years[$selectedYear] = $selectedYear;
        }
        $availableYears = array_values($years);
        rsort($availableYears);

        $stream = $allHolidays;
        if ($selectedMonth !== null || $selectedYear !== null) {
            $stream = $allHolidays->filter(function ($holiday) use ($selectedMonth, $selectedYear) {
                if (empty($holiday->HolidayStartDate)) {
                    return false;
                }

                $start = Carbon::parse($holiday->HolidayStartDate)->startOfDay();
                $end = !empty($holiday->HolidayEndDate)
                    ? Carbon::parse($holiday->HolidayEndDate)->endOfDay()
                    : $start->copy()->endOfDay();

                if ($end->lt($start)) {
                    $end = $start->copy()->endOfDay();
                }

                if ($selectedYear !== null && $selectedMonth !== null) {
                    $rangeStart = Carbon::createFromDate($selectedYear, $selectedMonth, 1)->startOfMonth()->startOfDay();
                    $rangeEnd = Carbon::createFromDate($selectedYear, $selectedMonth, 1)->endOfMonth()->endOfDay();
                    return $start->lte($rangeEnd) && $end->gte($rangeStart);
                }

                if ($selectedMonth !== null) {
                    for ($y = $start->year; $y <= $end->year; $y++) {
                        $rangeStart = Carbon::createFromDate($y, $selectedMonth, 1)->startOfMonth()->startOfDay();
                        $rangeEnd = Carbon::createFromDate($y, $selectedMonth, 1)->endOfMonth()->endOfDay();
                        if ($start->lte($rangeEnd) && $end->gte($rangeStart)) {
                            return true;
                        }
                    }
                    return false;
                }

                $rangeStart = Carbon::createFromDate($selectedYear, 1, 1)->startOfDay();
                $rangeEnd = Carbon::createFromDate($selectedYear, 12, 31)->endOfDay();
                return $start->lte($rangeEnd) && $end->gte($rangeStart);
            })->values();
        }

        return compact('stream', 'selectedMonth', 'selectedYear', 'availableYears');
    }

    public function index(Request $request){
        return view('backend.HRMS.holidays', $this->prepareHolidayListingData($request));
    }

    
    public function create(Request $request){
        $validator = Validator::make($request->all(), [
            'HolidayName' => 'required|string|max:255',
            'HolidayStartDate' => 'required|date',
            'HolidayEndDate' => 'required|date'
        ]);
        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $forHrms = $request->boolean('for_hrms') ? 1 : 0;
        $forAcademic = $request->boolean('for_academic') ? 1 : 0;

        if (!$forHrms && !$forAcademic) {
            return redirect()->back()
                ->withErrors(['holiday_type' => 'Please select at least one holiday type (For HRMS Only or Academic).'])
                ->withInput();
        }

        $data = [
            'HolidayName' => $request->HolidayName,
            'HolidayStartDate' => $request->HolidayStartDate,
            'HolidayEndDate' => $request->HolidayEndDate,
            'HolidayDescription' => $request->HolidayDescription,
            'for_hrms' => $forHrms,
            'for_academic' => $forAcademic,
        ];

        Holidays::create($data);
        return redirect()->route('holidays')->with('success','Holidays has been created successfully.');
    }

    public function view(Request $request, $id){
        $stream_master = Holidays::where('HolidayID',$id)->get();
        return view('backend.HRMS.holidays', array_merge(
            compact('stream_master'),
            $this->prepareHolidayListingData($request)
        ));
    }

    public function store(Request $request){
        $validator = Validator::make($request->all(), [
            'HolidayName' => 'required|string|max:255',
            'HolidayStartDate' => 'required|date',
            'HolidayEndDate' => 'required|date'
        ]);
        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $forHrms = $request->boolean('for_hrms') ? 1 : 0;
        $forAcademic = $request->boolean('for_academic') ? 1 : 0;

        if (!$forHrms && !$forAcademic) {
            return redirect()->back()
                ->withErrors(['holiday_type' => 'Please select at least one holiday type (For HRMS Only or Academic).'])
                ->withInput();
        }

        $data = [
            'HolidayName' => $request->HolidayName,
            'HolidayStartDate' => $request->HolidayStartDate,
            'HolidayEndDate' => $request->HolidayEndDate,
            'HolidayDescription' => $request->HolidayDescription,
            'for_hrms' => $forHrms,
            'for_academic' => $forAcademic,
        ];
        // Attendance::whereId($request->id)->update($data);
        Holidays::where('HolidayID',$request->id)->update($data);
        return redirect()->route('holidays')->with('success','Holidays has been updated successfully.');
    }

    public function holidays_delete($id)
    {
        // echo $id;
        // exit;Position
        $a = explode('-',$id);
        $b = $a[1];        
        $c = $a[0];
        // $delete_resp = CommanModel::soft_delete($c,['id'=>$b]);
        $delete_resp = CommanModel::soft_delete($c,['HolidayID'=>$b]);
        if($delete_resp=='TRUE'){
            return redirect()->back()->with('success', 'Record successfully removed');
        }elseif($delete_resp=='FALSE'){
            return redirect()->back()->with('error', 'Record not removed');
        }
    }

    public function delete($id){
        $stream = Holidays::where('HolidayID',$id);
        $stream->delete();
        return redirect()->route('holidays')->with('success','Deleted successfully.');
    }

}
