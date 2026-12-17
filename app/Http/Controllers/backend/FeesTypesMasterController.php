<?php

namespace App\Http\Controllers\backend;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Session;
use DB;
use App\Models\CommanModel;
use DataTables;
use App\Http\Requests\StoreFileRequest;
use PDF;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Services\PermissionService;

class FeesTypesMasterController extends Controller
{
    public function __construct(Request $request)
    {
        if (isset($_COOKIE['selectedYear'])) {
            $selectedYear = $_COOKIE['selectedYear'];
            // Now you can use $selectedYear in your PHP code
            $selectedYear;
        }
        
        if (!empty($request->session)){
            $db_name = $request->session; 
        } else if (!empty($request->session_name)){
            $db_name = $request->session_name;
        } else if (isset($_COOKIE['selectedYear'])) {
            $db_name = $_COOKIE['selectedYear'];
        } else if (session()->has('db_names')) {
            $db_name = session('db_names');
        } else {
            $db_name = env('DB_DATABASE', '2025_2026');
        }

        $dynamicConnectionName = 'dynamic';
        $dynamicConfig = Config::get("database.connections.{$dynamicConnectionName}");
        if (is_array($dynamicConfig) && ($dynamicConfig['driver'] ?? '') !== 'sqlite') {
            $dynamicConfig['database'] = $db_name;
            Config::set('database.connections.dynamic', $dynamicConfig);
            DB::reconnect('dynamic');
        }
    // print_r($db_name);die();
    }

    public function index(Request $request)
    {
        $fees_types_masterArr = DB::connection('dynamic')->table('fees_types_master')->where('is_delete', 0)->get();
        return view('backend.FeesTypeMaster.index',compact('fees_types_masterArr'));
    }

    public function view(Request $request)
    {
        $mobile_number = $request->post('mobile_number');

        if ($request->ajax()) {
  
            $data = Call::select('call_note')->where('mobile_number',$mobile_number)->latest()->get();
  
            return $data;
            
        }
        
        return view('backend.inquiry');
    }

    public function create(Request $request)
    {

        $insertArr = $request->all();
        unset($insertArr['_token']);
        // check exist

        $request->validate([
            'fees_type' => 'required',
            'session' => 'required',
        ]);

        $isExist =  DB::connection('dynamic')->table('fees_types_master')->select('id')->where('fees_type', $request->fees_type)->exists();    
        
        // if(!$isExist){DB::connection('dynamic')
        DB::connection('dynamic')->table('fees_types_master')->insert($insertArr);
            // CommanModel::insertData('fees_types_master',$insertArr);

        // }else{

        //     CommanModel::updateData('fees_types_master',['id'=>$isExist->id],$insertArr);
        // }

        return redirect()->back()->with('success', 'Fees type master created successfully');  
    }

    public function edit($id)
    {
        $fees_types_masterArr =  DB::connection('dynamic')->table('fees_types_master')->where('id', $id)->first();
        //CommanModel::getRowWhere('fees_types_master',['id'=>$id]);
        return view('backend.FeesTypeMaster.edit',compact('fees_types_masterArr'));
    }

    public function delete(Request $request)
    {
        print_r($request->all());die();
        $table = $request->table_name;
        $delete_resp = DB::connection('dynamic')->table($table)->where('id', $request->delete_id);//CommanModel::soft_delete($table,['id'=>$request->delete_id]);
        if($delete_resp=='TRUE'){
            return redirect()->back()->with('success', 'Record successfully removed');
        }elseif($delete_resp=='FALSE'){
            return redirect()->back()->with('error', 'Record not removed');
        }
    }

    public function update(Request $request)
    {   
        $update_id = $request->update_id;

        $updateArr = $request->all();
        unset($updateArr['_token']);
        unset($updateArr['update_id']);

        $inquiry_data = DB::connection('dynamic')->table('fees_types_master')->where('id', $update_id)->update($updateArr);
        //CommanModel::updateData('fees_types_master',['id'=>$update_id],$updateArr);

        return redirect('fees-types-master')->with('success', 'Fees type master updated successfully');
    }

    public function student_ledger(){

        // $challan_data = CommanModel::fetchDataArr('feesreceiptchallan');

        $data_student_name = DB::connection('dynamic')->table('student_registration')->select('student_name','id','scholar_no')->where('status','=','r')->get();

        // print_r($challan_data);
        // die();


        return view('backend.FeesTypeMaster.ledgershow',compact('data_student_name'));
    }
    public function cancle_student_ledger(){

        // $challan_data = CommanModel::fetchDataArr('feesreceiptchallan');

        // $data_student_name = DB::connection('dynamic')->table('inquiry_registration')->select('student_name','id')->get();

        $response = DB::table('inquiry_registration')
        ->select('inquiry_registration.*', 'student_registration.scholar_no')
        ->join('student_registration', 'student_registration.form_number', '=', 'inquiry_registration.form_number')
        ->get();
    
        $data_student_name = $response;

        // print_r($challan_data);
        // die();


        return view('backend.FeesTypeMaster.canclestudentledgershow',compact('data_student_name'));
    }

	public function search_student_ledger(Request $request){
        if ($request->isMethod('get') && !$request->has('student_id')) {
            return $this->student_ledger();
        }
        $student_id = (int) $request->student_id;

        $student_data = DB::connection('dynamic')->table('student_registration')->where('id', $student_id)->first();

        if (!$student_data) {
            return redirect()->back()->with('error', 'Student not found.');
        }

        $scholarNo = $request->scholar_number ?: ($student_data->scholar_no ?? '');
        $totalnextyear = $this->fetchStudentTotalNextYear($scholarNo);

        $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')
            ->where('student_id', $student_id)
            ->where(function($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            })
            ->get();

        $data_student_name = DB::connection('dynamic')->table('student_registration')->select('student_name','id','scholar_no')->get();

        $decoded_course_fees_data = $this->fetchStudentCourseFeesData($student_id, $student_data);

        $mergedRowsNew = $this->mergeLedger($decoded_course_fees_data,$challan_data,$student_data,$totalnextyear);
        $total_tuition_fees = $mergedRowsNew['total_tuition_fees'];
        $mergedRows = $mergedRowsNew['mergedRows'];
        return view('backend.FeesTypeMaster.ledgershow',compact('mergedRows','data_student_name','challan_data','student_data', 'student_id','totalnextyear', 'decoded_course_fees_data','total_tuition_fees' ));
    }

    private function fetchStudentTotalNextYear(?string $scholarNo)
    {
        if (empty($scholarNo) || !Schema::connection('dynamic')->hasTable('totalnextyear')) {
            return collect();
        }

        $query = DB::connection('dynamic')->table('totalnextyear')
            ->where('scholar_no', $scholarNo);

        if (Schema::connection('dynamic')->hasColumn('totalnextyear', 'is_delete')) {
            $query->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            });
        }

        return $query->get();
    }

    private function fetchStudentCourseFeesData(int $studentId, $studentData): array
    {
        $query = DB::connection('dynamic')->table('generate_duechartstatus')
            ->where('student_id', $studentId);

        if (Schema::connection('dynamic')->hasColumn('generate_duechartstatus', 'is_delete')) {
            $query->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            });
        }

        $courseFeesRows = $query->orderByDesc('id')->get();

        // When multiple due charts exist (e.g. promoted class vs previous class), use the latest row for the student's current class
        if ($courseFeesRows->count() > 1) {
            $studentClass = trim((string) ($studentData->class_name ?? ''));
            if ($studentClass !== '' && Schema::connection('dynamic')->hasColumn('generate_duechartstatus', 'class_name')) {
                $classMatched = $courseFeesRows->filter(function ($row) use ($studentClass) {
                    $rowClass = trim((string) ($row->class_name ?? ''));
                    return strcasecmp($rowClass, $studentClass) === 0
                        || ltrim($rowClass, '0') === ltrim($studentClass, '0');
                })->values();

                if ($classMatched->isNotEmpty()) {
                    $courseFeesRows = $classMatched;
                }
            }

            $courseFeesRows = collect([$courseFeesRows->first()]);
        }

        if ($courseFeesRows->isEmpty() && !empty($studentData->class_name)) {
            $courseFeesRows = DB::connection('dynamic')->table('course_fees_structure_master')
                ->where('class_name', $studentData->class_name)
                ->where('is_delete', 0)
                ->orderByDesc('id')
                ->limit(1)
                ->get();
        }

        $decoded = [];
        foreach ($courseFeesRows as $courseData) {
            $jsonData = json_decode($courseData->json_str ?? '', true);
            if (!empty($jsonData[0]['json_str'])) {
                $jsonDataMain = json_decode($jsonData[0]['json_str'], true);
                if (is_array($jsonDataMain)) {
                    $decoded[] = $jsonDataMain;
                }
            } elseif (is_array($jsonData) && isset($jsonData['fees_date'])) {
                $decoded[] = $jsonData;
            }
        }

        $adjustmentService = app(\App\Services\Fees\StudentFeeAdjustmentService::class);
        if (!empty($decoded) && $adjustmentService->hasActiveAdjustments($studentId, 'dynamic')) {
            $paidMap = $adjustmentService->getPaidMapByHeadTerm($studentId, 'dynamic');
            foreach ($decoded as $k => $item) {
                $decoded[$k] = $adjustmentService->applyToStructureArray($studentId, $item, 'dynamic', $paidMap);
            }
        }

        return $decoded;
    }

    private function mergeLedger($decoded_course_fees_data,$challan_data,$student_data,$totalnextyear) {
        $groupedFees = [];
        $oneTimeFeeHeads = ['ADMISSION FEES','CUATION MONEY', 'CAUTION MONEY', 'ALUMNI FEES'];
        $oneTimeNonRefundableDr = 0;
        $oneTimeRemarks = [];

        // Exemptions are already baked into generate_duechartstatus
        $exemption = null;
        $exemptPercent = 0;

        // Step 2: Prepare discount description if exemption is found
        $discountDescriptions = [];
        if ($exemption) {
        $discountMap = [
            'lum'     => 'Lump Sum',
            'lunch'   => 'Lunch Fee',
            'lssm'    => 'LSSM',
            'sibling' => 'Sibling',
            'staff'   => 'Staff',
        ];

        foreach ($discountMap as $key => $label) {
            if (!empty($exemption->$key)) {
                $discountDescriptions[] = $label;
            }
        }
        }

        $discountNote = $discountDescriptions ? 'Discount applied: ('.$exemptPercent. ')' . implode(', ', $discountDescriptions) : null;


        if (isset($decoded_course_fees_data) && !empty($decoded_course_fees_data)) {
            foreach ($decoded_course_fees_data as $course_data) {
                foreach ($course_data['fees'] as $index => $fee) {
                    $head = strtoupper($course_data['account_name'][$index]);
                    $term = $course_data['term'][$index];
                    $date = $course_data['fees_date'][$index];
                    $due = $course_data['due_date'][$index];
                    $date_key = $date."__rest";
                    if($head=="BUS FEES"){
                        $date_key = $date."__bus";
                    }   
                    
                    
                    $adjDelta = floatval($course_data['_adjustment_delta'][$index] ?? 0);
                    $adjNotes = $course_data['_adjustment_notes'][$index] ?? [];
                    $preAdjFee = isset($course_data['_pre_adjustment_fees'][$index])
                        ? floatval($course_data['_pre_adjustment_fees'][$index])
                        : floatval($fee);

                    $originalFee = $adjDelta < 0 ? $preAdjFee : floatval($fee);
                    $discountAmount = $adjDelta < 0 ? abs($adjDelta) : 0;
                    $finalFee = floatval($fee);
        
                    // Apply exemption for TUITION FEES
                    if ($head === 'TUITION FEES' && isset($exemptPercent) && $exemptPercent > 0) {
                        $exemptDisc = $originalFee * ($exemptPercent / 100);
                        $discountAmount += $exemptDisc;
                        $finalFee = max(0, $finalFee - $exemptDisc);
                    }
        
                    // Prepare discount note if available
                    $remark = $head . ' (' . $term . ')';
                    if (!empty($adjNotes)) {
                        $remark .= ' — ' . implode('; ', $adjNotes);
                    } elseif ($discountAmount > 0 && !empty($discountNote)) {
                        $remark .= ' — ' . $discountNote;
                    }
        
                    if (in_array($head, $oneTimeFeeHeads)) {
                        if (!str_contains($head, 'CAUTION') && !str_contains($head, 'CUATION')) {
                            $oneTimeNonRefundableDr += $originalFee;
                            $oneTimeRemarks[] = $remark;
                        }
                    } else {
                        if (!isset($groupedFees[$date_key])) {
                            $groupedFees[$date_key] = [
                                'total_fee' => 0,              // Original fee
                                'discount_fee' => 0,           // Final after discount
                                'total_fee_discount' => 0,     // Total discount applied
                                'details' => [],
                                'due_date' => $due,
                            ];
                        }
        
                        $groupedFees[$date_key]['total_fee'] += $originalFee;
                        $groupedFees[$date_key]['discount_fee'] += $finalFee;
                        $groupedFees[$date_key]['total_fee_discount'] += $discountAmount;
                        $groupedFees[$date_key]['details'][] = $remark;
                    }
                }
            }
        }
        

        $mergedRows = [];
        
        // Add one-time / opening balance rows cleanly without duplicates
        $json = json_decode($student_data->json_str ?? '', true);
        $batch = !empty($json['batch']) ? $json['batch'] : null;

        if ($oneTimeNonRefundableDr > 0) {
            $mergedRows[] = [
                'type' => 'dr',
                'due_date' => '-',
                'entry_date' => '01-04-2025',
                'amount_dr' => $oneTimeNonRefundableDr,
                'amount_cr' => '',
                'remarks' => implode(', ', array_unique($oneTimeRemarks)),
            ];
        }

        if ($totalnextyear->isNotEmpty()) {
            $tnyRefundable = 0.0;
            $tnyNonRefundable = 0.0;
            $tnyNonRefundableLabels = [];

            foreach ($totalnextyear as $tnyRow) {
                $tnyHead = strtoupper(trim((string) ($tnyRow->account_name ?? '')));
                $tnyFee = floatval($tnyRow->fees ?? 0);
                if (str_contains($tnyHead, 'CAUTION') || str_contains($tnyHead, 'CUATION')) {
                    $tnyRefundable += $tnyFee;
                } else {
                    $tnyNonRefundable += $tnyFee;
                    if ($tnyHead !== '') {
                        $tnyNonRefundableLabels[] = $tnyHead;
                    }
                }
            }

            $tnyEntryDate = $totalnextyear->first()?->fees_date
                ? \Carbon\Carbon::parse($totalnextyear->first()->fees_date)->format('d-m-Y')
                : '01-04-2025';

            // If non-refundable admission/alumni fees were paid via totalnextyear and not already in the due chart, add matching Dr row so they do not offset recurring tuition dues
            if ($tnyNonRefundable > 0 && $oneTimeNonRefundableDr <= 0) {
                $mergedRows[] = [
                    'type' => 'dr',
                    'due_date' => '-',
                    'entry_date' => $tnyEntryDate,
                    'amount_dr' => $tnyNonRefundable,
                    'amount_cr' => '',
                    'remarks' => 'Admission / One-Time Fees: ' . implode(', ', array_unique($tnyNonRefundableLabels)),
                ];
            }

            $mergedRows[] = [
                'type' => 'cr',
                'due_date' => '-',
                'entry_date' => $tnyEntryDate,
                'amount_dr' => '',
                'amount_cr' => $tnyNonRefundable > 0 ? $tnyNonRefundable : '',
                'refundable_cr' => $tnyRefundable > 0 ? (string) $tnyRefundable : '',
                'remarks' => 'Opening Balance',
                'source' => 'totalnextyear',
                'receipt_number' => $totalnextyear->first()?->receipt_number,
            ];
        } elseif ($oneTimeNonRefundableDr <= 0 && $batch !== '2025_2026') {
            $mergedRows[] = [
                'type' => 'cr',
                'due_date' => '-',
                'entry_date' => '2025-04-01',
                'amount_dr' => '',
                'amount_cr' => '',
                'refundable_cr' => '3000',
                'remarks' => 'Opening Balance',
            ];
        }
        
        

        // Add grouped fee (Dr)
        foreach ($groupedFees as $entry_date_key => $data) {
            $entry_date_arr = explode('__', $entry_date_key);
            $entry_date = $entry_date_arr[0];
            $mergedRows[] = [
                'type' => 'dr',
                'due_date' => $data['due_date'],
                'entry_date' => $entry_date,
                'amount_dr' => $data['total_fee'],
                'amount_dr_after_discount' => $data['discount_fee'],
                'amount_dr_discount' => $data['total_fee_discount'],
                'amount_cr' => '',
                'remarks' => "Installment :".implode(', ', $data['details']),
            ];
        }
        $total_tuition_fees = 0;
        // Add challan data (Cr)
        if (!empty($challan_data)) {
            foreach ($challan_data as $object) {
                $settle_date = "";
                // if($object->old_fee_rec_no!=""){
                //     $txn_no = explode("__",$object->old_fee_rec_no);
                //     if(isset($txn_no[1])){
                //         $razorpay_txn_no = $txn_no[1];
                //         $settle_date = DB::connection('dynamic')->table('student_online_fee_payments')
                //             ->where('payment_gateway_transaction_id', $razorpay_txn_no)
                //             ->orderBy('settlement_date', 'desc')  // or 'desc' for latest
                //             ->value('settlement_date');
                        
                //     }
                // }
                $data = json_decode($object->str_json, true) ?: [];
                $head_names = explode(',', (string)($data['head_name'] ?? ''));
                $head_rec_amounts = explode(',', (string)($data['head_rec_ammount'] ?? ''));
                $term_str = explode(',', (string)($data['term_str'] ?? ''));
                
                $payment_date = !empty($data['payment_date']) 
                    ? \Carbon\Carbon::parse($data['payment_date'])->format('d-m-Y')
                    : ($object->created_at ? \Carbon\Carbon::parse($object->created_at)->format('d-m-Y') : '');
                $due_upto = $object->due_upto;
                $remark = "";
                for ($i = 0; $i < count($head_names); $i++) {
                    $rec_amt = floatval($head_rec_amounts[$i] ?? 0);
                    if ($rec_amt <= 0) continue;
                    if($head_names[$i]=="TUITION FEES"){
                        $total_tuition_fees += $rec_amt;
                    }
                //    $remark .= " \n ".strtoupper(trim($head_names[$i])) . ' (' .$term_str[$i].' AMT:'. $rec_amt . ')';
                }
                $transactionId = $data['challan_id'] ?? null;
				$gatewayId = $transactionId;
                $settle_date = ""; 
				if (($data["from_employee"] ?? '') == "RAZORPAY" && $transactionId) {
					$payment = DB::table('student_online_fee_payments')
						->where('transaction_id', $transactionId)
						->first();

					if ($payment && $payment->payment_gateway_transaction_id) {
						$gatewayId = $payment->payment_gateway_transaction_id;
                        $settlementDate = $payment->settlement_date;
                        if ($settlementDate) {
                            $settle_date = Carbon::parse($settlementDate)->format('d-m-Y');
                        } 
					} else {
						$gatewayId = null;
					}
				}
                $remark .= "Voucher No. ".$object->id. " CHALLAN:".  $gatewayId." / MODE: ".$data["payment_by_select"]." / BY: ".$data["from_employee"];
                $isOnline = $this->isOnlinePaymentRecord($object);
                $mergedRows[] = [
                        'type' => 'cr',
                        'due_date' => $due_upto,
                        'entry_date' => ($settle_date!="") ? $settle_date : $payment_date,
                        'amount_dr' => '',
                        'amount_cr' => $data['sub_total_received'],
                        'remarks' => $remark,
                        'settle_date' => $settle_date,
                        'source' => 'feesreceiptchallan',
                        'challan_id' => $object->id,
                        'is_online' => $isOnline,
                    ];
            }
        }

        // Add active Refund Vouchers (Debit entry against Caution Money / refundable head)
        if (!empty($student_data)) {
            $studentId = $student_data->id;
            $scholarNo = $student_data->scholar_no ?? null;

            if (\Illuminate\Support\Facades\Schema::connection('dynamic')->hasTable('refund_vouchers')) {
                $refundVouchers = DB::connection('dynamic')->table('refund_vouchers')
                    ->where(function ($q) use ($studentId, $scholarNo) {
                        $q->where('student_id', $studentId);
                        if (!empty($scholarNo)) {
                            $q->orWhere('scholar_no', $scholarNo);
                        }
                    })
                    ->where('status', 'completed')
                    ->whereNull('deleted_at')
                    ->get();

                foreach ($refundVouchers as $rv) {
                    $rvDate = \Carbon\Carbon::parse($rv->voucher_date)->format('d-m-Y');
                    $rvRemark = "Refund Voucher #" . $rv->voucher_no . " (" . strtoupper($rv->refund_head) . " REFUND)";
                    if ($rv->payment_mode === 'Cheque' && !empty($rv->cheque_no)) {
                        $rvRemark .= " / Chq No: " . $rv->cheque_no;
                        if (!empty($rv->bank_name)) {
                            $rvRemark .= " [" . $rv->bank_name . "]";
                        }
                    } elseif ($rv->payment_mode === 'Cash') {
                        $rvRemark .= " / Mode: Cash";
                    }
                    if (!empty($rv->remarks)) {
                        $rvRemark .= " — " . $rv->remarks;
                    }

                    $mergedRows[] = [
                        'type' => 'dr',
                        'due_date' => '-',
                        'entry_date' => $rvDate,
                        'amount_dr' => '',
                        'amount_cr' => '',
                        'refundable_dr' => (float) $rv->refund_amount,
                        'refundable_cr' => '',
                        'remarks' => $rvRemark,
                        'source' => 'refund_voucher',
                        'voucher_id' => $rv->id,
                        'voucher_no' => $rv->voucher_no,
                    ];
                }
            }
        }
        
        // Sort merged array by entry_date (supporting both d-m-Y and Y-m-d)
        usort($mergedRows, function($a, $b) {
            try {
                $tsA = !empty($a['entry_date']) ? \Carbon\Carbon::parse($a['entry_date'])->timestamp : 0;
            } catch (\Throwable $e) {
                $tsA = 0;
            }
            try {
                $tsB = !empty($b['entry_date']) ? \Carbon\Carbon::parse($b['entry_date'])->timestamp : 0;
            } catch (\Throwable $e) {
                $tsB = 0;
            }
            return $tsA <=> $tsB;
        });
        $mergedRowsNew['total_tuition_fees'] = $total_tuition_fees;
        $mergedRowsNew['mergedRows'] = $mergedRows;
        return $mergedRowsNew;

    }
    // public function search_cancle_student_ledger(Request $request){
    //     // print_r($request->all());exit;

    //     $student_id = $request->student_id;

    //     $feesreceiptchallan_student_data = DB::connection('dynamic')->table('feesreceiptchallan')->select('str_json')->where('student_id',$student_id)->get();

    //     if(!empty($feesreceiptchallan_student_data[0])){
    //         $feesreceiptchallan_student_data_json = json_decode($feesreceiptchallan_student_data[0]->str_json);
    //         // $name_formno = $feesreceiptchallan_student_data_json->name_formno;
    //     }

    //     $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id', $student_id)->get();

    //     $student_data = DB::connection('dynamic')->table('student_registration')->where('id', $student_id)->first();

    //     $data_student_name = DB::connection('dynamic')->table('inquiry_registration')->select('student_name','id')->get();
    //     // print_r($challan_data);exit;

    //     return view('backend.FeesTypeMaster.canclestudentledgershow',compact('data_student_name','challan_data','student_data', 'student_id'));
    // }

    public function search_cancle_student_ledger(Request $request){
        $student_id = $request->student_id;
    
        $feesreceiptchallan_student_data = DB::connection('dynamic')->table('feesreceiptchallan')->select('str_json')->where('student_id',$student_id)->get();
    
        if(!empty($feesreceiptchallan_student_data[0])){
            $feesreceiptchallan_student_data_json = json_decode($feesreceiptchallan_student_data[0]->str_json);
        }
    
        $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id', $student_id)->get();
    
        $student_data = DB::connection('dynamic')->table('student_registration')->where('id', $student_id)->first();
    
        // $data_student_name = DB::connection('dynamic')->table('inquiry_registration')->select('student_name','id')->get();
        $response = DB::table('inquiry_registration')
        ->select('inquiry_registration.*', 'student_registration.scholar_no')
        ->join('student_registration', 'student_registration.form_number', '=', 'inquiry_registration.form_number')
        ->get();
    
        $data_student_name = $response;
    
        // Check if "All Students" option is selected
        if ($request->search_student == 'all') {
            $student_id = null; // Set student_id to null to fetch data for all students
        }
    
        return view('backend.FeesTypeMaster.canclestudentledgershow', compact('data_student_name', 'challan_data', 'student_data', 'student_id'));
    }
    










    /**
     * Delete a manually entered fee receipt/challan entry.
     * Restricted to Admin only. Online payment gateway records (e.g. Razorpay) cannot be deleted.
     */
    public function delete_feesreceiptchallan($id)
    {
        if (!PermissionService::isAdmin()) {
            return redirect()->back()->with('error', 'Unauthorized: Only administrators can delete fee receipt entries.');
        }

        $challan = DB::connection('dynamic')->table('feesreceiptchallan')->where('id', $id)->first();

        if (!$challan) {
            return redirect()->back()->with('error', 'Fee receipt/challan record not found.');
        }

        if ((int)$challan->is_delete === 1) {
            return redirect()->back()->with('error', 'Fee receipt/challan entry is already deleted.');
        }

        if ($this->isOnlinePaymentRecord($challan)) {
            return redirect()->back()->with('error', 'Online payment records (Razorpay) cannot be deleted. Only manually entered payment records can be deleted.');
        }

        DB::connection('dynamic')->table('feesreceiptchallan')->where('id', $id)->update([
            'is_delete' => 1,
            'updated_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Fee receipt/challan #' . $id . ' has been deleted successfully.');
    }

    /**
     * Determine if a feesreceiptchallan record is an online payment (e.g. Razorpay).
     *
     * @param  object|array  $challan
     * @return bool
     */
    public function isOnlinePaymentRecord($challan): bool
    {
        if (!$challan) {
            return false;
        }

        $challanObj = is_array($challan) ? (object) $challan : $challan;

        // 1. Check old_fee_rec_no for Razorpay payment id (pay_...) or transaction id (txn_...)
        $oldRec = strtolower(trim((string)($challanObj->old_fee_rec_no ?? '')));
        if ($oldRec !== '' && $oldRec !== '0' && (str_contains($oldRec, 'pay_') || str_contains($oldRec, 'txn_'))) {
            return true;
        }

        // 2. Parse str_json
        $json = is_array($challanObj->str_json ?? null)
            ? $challanObj->str_json
            : (json_decode($challanObj->str_json ?? '', true) ?: []);

        // 3. Check from_employee for RAZORPAY or GATEWAY
        $fromEmp = strtoupper(trim((string)($json['from_employee'] ?? '')));
        if ($fromEmp === 'RAZORPAY' || str_contains($fromEmp, 'RAZORPAY') || str_contains($fromEmp, 'GATEWAY')) {
            return true;
        }

        // 4. Check challan_id / transaction_id starting with txn_ or pay_
        $challanId = trim((string)($json['challan_id'] ?? ''));
        if ($challanId !== '' && (str_starts_with(strtolower($challanId), 'txn_') || str_starts_with(strtolower($challanId), 'pay_'))) {
            return true;
        }

        // 5. Check payment_by_select == ONLINE with transaction id
        $paymentBy = strtoupper(trim((string)($json['payment_by_select'] ?? '')));
        if ($paymentBy === 'ONLINE' && !empty($challanId)) {
            return true;
        }

        // 6. Check student_online_fee_payments table for matching transaction or payment gateway id
        if (!empty($challanId)) {
            $onlineRecordExists = DB::connection('dynamic')->table('student_online_fee_payments')
                ->where('transaction_id', $challanId)
                ->orWhere('payment_gateway_transaction_id', $challanId)
                ->exists();
            if ($onlineRecordExists) {
                return true;
            }
        }

        // 7. Check if old_fee_rec_no has multiple segments including pay_
        if ($oldRec !== '' && $oldRec !== '0') {
            $parts = explode('__', $oldRec);
            foreach ($parts as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '' && (str_starts_with(strtolower($trimmed), 'txn_') || str_starts_with(strtolower($trimmed), 'pay_'))) {
                    return true;
                }
            }
        }

        return false;
    }

    public function student_ledger_delete($id)
    {
        $a = explode('-', $id);
        if (isset($a[1]) && $a[0] === 'feesreceiptchallan') {
            return $this->delete_feesreceiptchallan($a[1]);
        }
        $b = $a[1] ?? $id;        
        $c = $a[0] ?? 'feesreceiptchallan';
        $delete_resp = DB::connection('dynamic')->table($c)->where('id', $b)->update(['is_delete' => 1]);
        if($delete_resp){
            return redirect('cancle_student_ledger')->with('success', 'Record successfully removed');
        }else{
            return redirect('cancle_student_ledger')->with('error', 'Record not removed');
        }
    }
    public function registerstaff(Request $request){
         echo"<pre>";
         print_r($request->all());
    }
    public function view_student_ledger($id)
    {
        $student_id = (int) $id;
        $student_data = DB::connection('dynamic')->table('student_registration')->where('id', $student_id)->first();

        if (!$student_data) {
            return redirect()->route('student_ledger')->with('error', 'Student ledger record not found.');
        }

        $totalnextyear = $this->fetchStudentTotalNextYear($student_data->scholar_no ?? '');
        $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')
            ->where('student_id', $student_id)
            ->where(function($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            })
            ->get();
        $data_student_name = DB::connection('dynamic')->table('student_registration')->select('student_name', 'id', 'scholar_no')->get();

        $decoded_course_fees_data = $this->fetchStudentCourseFeesData($student_id, $student_data);

        $mergedRowsNew = $this->mergeLedger($decoded_course_fees_data, $challan_data, $student_data, $totalnextyear);
        $total_tuition_fees = $mergedRowsNew['total_tuition_fees'];
        $mergedRows = $mergedRowsNew['mergedRows'];

        return view('backend.FeesTypeMaster.ledgershow', compact('mergedRows', 'data_student_name', 'challan_data', 'student_data', 'student_id', 'totalnextyear', 'decoded_course_fees_data', 'total_tuition_fees'));
    }


    public function export_stu_Pdf($id){

        $student_id = $id;

        $feesreceiptchallan_student_data = DB::table('feesreceiptchallan')->select('str_json')->where('student_id',$student_id)->where(function($q) { $q->whereNull('is_delete')->orWhere('is_delete', 0); })->get();

        if(!empty($feesreceiptchallan_student_data[0])){
            $feesreceiptchallan_student_data_json = json_decode($feesreceiptchallan_student_data[0]->str_json);
            // $name_formno = $feesreceiptchallan_student_data_json->name_formno;
        }

        $challan_data = DB::table('feesreceiptchallan')->where('student_id', $student_id)->where(function($q) { $q->whereNull('is_delete')->orWhere('is_delete', 0); })->get();

        $student_data = DB::table('student_registration')->where('id', $student_id)->first();

        $data_student_name = DB::table('inquiry_registration')->select('student_name','id')->get();        
                           
        $pdf = PDF::loadView('backend.FeesTypeMaster.ledgershow_pdf', compact('data_student_name','challan_data','student_data'));
        return $pdf->download('Student-ledger.pdf');
    }
    
    public function defaulter_list(){


        //$student_id = $request->student_id; 
        $student_data = DB::connection('dynamic')->table('student_registration')->where('class_name', 01)->get();
        if(!empty($student_data)){ 
            foreach($student_data as $student_data1){ 
        $totalnextyear = DB::connection('dynamic')->table('totalnextyear')->where('scholar_no',$student_data1->scholar_no)->get();
        
         $feesreceiptchallan_student_data = DB::connection('dynamic')->table('feesreceiptchallan')->select('str_json')->where('student_id',$student_data1->id)->where(function($q) { $q->whereNull('is_delete')->orWhere('is_delete', 0); })->get();

        if(!empty($feesreceiptchallan_student_data[0])){
            $feesreceiptchallan_student_data_json = json_decode($feesreceiptchallan_student_data[0]->str_json);
            // $name_formno = $feesreceiptchallan_student_data_json->name_formno;
        }

        $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id', $student_data1->id)->where(function($q) { $q->whereNull('is_delete')->orWhere('is_delete', 0); })->get();

        $student_data = DB::connection('dynamic')->table('student_registration')->where('id', $student_data1->id)->first();

        //$student_data_opening = DB::connection('dynamic')->table('opning_balance')->where('scholar_no', $student_data->scholar_no)->first();
        $data_student_name = DB::connection('dynamic')->table('student_registration')->select('student_name','id')->get();
        }}
        //return view('backend.FeesTypeMaster.ledgershow',compact('data_student_name','challan_data','student_data', 'student_id','totalnextyear'));
         return view('backend.FeesTypeMaster.defaulter');
    }

    /**
     * Print head-wise receipt for a specific challan entry
     */
    public function print_challan_receipt($id)
    {
        $challan = DB::connection('dynamic')->table('feesreceiptchallan')->where('id', $id)->first();

        if (!$challan || (int)$challan->is_delete === 1) {
            return redirect()->back()->with('error', 'Challan record not found or has been deleted.');
        }

        $json = json_decode($challan->str_json, true) ?: [];

        // Student data
        $student = null;
        if (!empty($challan->student_id)) {
            $student = DB::connection('dynamic')->table('student_registration')->where('id', $challan->student_id)->first();
        }
        if (!$student && !empty($json['name_scholarno'])) {
            $student = DB::connection('dynamic')->table('student_registration')->where('scholar_no', $json['name_scholarno'])->first();
        }

        $studentJson = $student ? (json_decode($student->json_str, true) ?: []) : [];

        // Parse head items
        $headNames = array_map('trim', explode(',', $json['head_name'] ?? ''));
        $headAmounts = array_map('trim', explode(',', $json['head_rec_ammount'] ?? ''));
        $headTerms = array_map('trim', explode(',', $json['term_str'] ?? ''));
        $headDueDates = array_map('trim', explode(',', $json['head_due_date'] ?? ''));

        $items = [];
        $totalAmount = 0;

        for ($i = 0; $i < count($headNames); $i++) {
            $name = $headNames[$i] ?? '';
            $amt = floatval($headAmounts[$i] ?? 0);
            $term = $headTerms[$i] ?? '';
            if ($name !== '' && $amt > 0) {
                $items[] = [
                    'head_name' => $name,
                    'term' => $term ?: '-',
                    'amount' => $amt,
                ];
                $totalAmount += $amt;
            }
        }

        // Late fees
        $lateFee = floatval($json['late_fees_rate_received'] ?? 0);
        if ($lateFee > 0) {
            $items[] = [
                'head_name' => 'LATE FEES',
                'term' => '-',
                'amount' => $lateFee,
            ];
            $totalAmount += $lateFee;
        }

        // Advance fees if any
        $advance = floatval($json['advance_received'] ?? 0);
        if ($advance > 0) {
            $items[] = [
                'head_name' => 'ADVANCE FEES',
                'term' => '-',
                'amount' => $advance,
            ];
            $totalAmount += $advance;
        }

        // Fallback if sub_total_received has amount but items were empty
        $subTotalReceived = floatval($json['sub_total_received'] ?? 0);
        if (empty($items) && $subTotalReceived > 0) {
            $items[] = [
                'head_name' => 'FEES RECEIVED',
                'term' => $challan->due_upto ?: '-',
                'amount' => $subTotalReceived,
            ];
            $totalAmount = $subTotalReceived;
        }

        // Determine session/batch
        $rawBatch = $studentJson['batch'] ?? $studentJson['session_name'] ?? $student?->session_name ?? session('db_names') ?? '2025_2026';
        if (preg_match('/(\d{4})[_\-\–\/\s]+(\d{2,4})/', $rawBatch, $m)) {
            $end = strlen($m[2]) == 2 ? $m[2] : substr($m[2], 2, 2);
            $formattedSession = $m[1] . '–' . $end;
        } else {
            $formattedSession = str_replace('_', '–', $rawBatch);
        }

        // Class formatting
        $rawClass = $json['name_classsection'] ?? $studentJson['classname'] ?? $student?->class_name ?? '';
        $classMap = [
            'nursery' => 'Nursery',
            'kg1' => 'KG-I',
            'kg2' => 'KG-II',
            '01' => 'I',
            '02' => 'II',
            '03' => 'III',
            '04' => 'IV',
            '05' => 'V',
            '06' => 'VI',
            '07' => 'VII',
            '08' => 'VIII',
            '09' => 'IX',
            '10' => 'X',
            '11' => 'XI',
            '12' => 'XII',
            '1' => 'I',
            '2' => 'II',
            '3' => 'III',
            '4' => 'IV',
            '5' => 'V',
            '6' => 'VI',
            '7' => 'VII',
            '8' => 'VIII',
            '9' => 'IX',
        ];
        $cleanedClass = strtolower(trim(preg_replace('/[^a-z0-9]/i', '', (string)$rawClass)));
        $formattedClass = $classMap[$cleanedClass] ?? $rawClass;

        // Number to words
        $amountInWords = $this->convertAmountToWords($totalAmount);

        $displayDate = !empty($json['payment_date']) ? Carbon::parse($json['payment_date'])->format('d-m-Y') : Carbon::now()->format('d-m-Y');

        return view('backend.FeesTypeMaster.challan_receipt', compact(
            'challan',
            'json',
            'student',
            'studentJson',
            'items',
            'totalAmount',
            'amountInWords',
            'formattedSession',
            'formattedClass',
            'displayDate'
        ));
    }

    /**
     * Convert integer/float number to Indian currency words
     */
    public function convertAmountToWords($number)
    {
        $number = (int) round($number);
        if ($number <= 0) return 'Zero Rupees Only';

        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $toWords = function ($n) use (&$toWords, $ones, $tens) {
            if ($n < 20) {
                return $ones[$n];
            }
            if ($n < 100) {
                return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
            }
            if ($n < 1000) {
                return trim($ones[intdiv($n, 100)] . ' Hundred ' . $toWords($n % 100));
            }
            if ($n < 100000) {
                return trim($toWords(intdiv($n, 1000)) . ' Thousand ' . $toWords($n % 1000));
            }
            if ($n < 10000000) {
                return trim($toWords(intdiv($n, 100000)) . ' Lakh ' . $toWords($n % 100000));
            }
            return trim($toWords(intdiv($n, 10000000)) . ' Crore ' . $toWords($n % 10000000));
        };

        return trim($toWords($number)) . ' Rupees Only';
    }

}
