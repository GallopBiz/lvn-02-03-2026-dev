<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Feesreceiptchallan;
use App\Models\Student_registration;
use App\Models\Generate_duechartstatus;
use DB;
use Carbon\Carbon;
use App\Models\Course_fees_head_master;
use App\Models\Late_fees_master;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Auth;

class FeesreceiptchallanController extends Controller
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
            DB::purge('dynamic');
            DB::reconnect('dynamic');
        }

    }

    public function index(){
        $data_student_name = DB::connection('dynamic')->table('student_registration')
            ->select('id','student_name','form_number','scholar_no')
            ->where(function($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->where('status','r')
            ->orderBy('student_name', 'ASC')
            ->get();
        $course_fees_head_orders_list_arr = DB::connection('dynamic')->table('course_fees_head_master')->orderBy('order','ASC')->get();
        // echo"<pre>";print_r($$course_fees_head_orders_list_arr);exit;
        $late_fees_master = DB::connection('dynamic')->table('late_fees_master')->where('id',1)->first();
        $lumpsum_fees = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Lum Sum Rebate')->first();
        $siblings = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Sibling')->first();
        $staff_ward = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Staff Ward')->first();
        $lvn = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Member OF Lokmanya Shiksha Samiti')->first();
		
		$next_voucher_no = DB::connection('dynamic')
    ->select("SHOW TABLE STATUS LIKE 'feesreceiptchallan'");

$next_voucher_no = $next_voucher_no[0]->Auto_increment ?? 1;

		
        return view('backend.Fees-module.Fees_receipt_challan',compact('data_student_name','course_fees_head_orders_list_arr','late_fees_master','lumpsum_fees','siblings','staff_ward','lvn', 'next_voucher_no'));
    }

    public function fees_receipt_challan_new(){
        $data_student_name = DB::connection('dynamic')->table('student_registration')
            ->select('id','student_name','form_number','scholar_no')
            ->where(function($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->where('status','r')
            ->orderBy('student_name', 'ASC')
            ->get();
        $course_fees_head_orders_list_arr = DB::connection('dynamic')->table('course_fees_head_master')->orderBy('order','ASC')->get();
        // echo"<pre>";print_r($$course_fees_head_orders_list_arr);exit;
        $late_fees_master = DB::connection('dynamic')->table('late_fees_master')->where('id',1)->first();
        $lumpsum_fees = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Lum Sum Rebate')->first();
        $siblings = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Sibling')->first();
        $staff_ward = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Staff Ward')->first();
        $lvn = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','Member OF Lokmanya Shiksha Samiti')->first();
        return view('backend.Fees-module.Fees_receipt_challan_new',compact('data_student_name','course_fees_head_orders_list_arr','late_fees_master','lumpsum_fees','siblings','staff_ward','lvn'));
    }

    public function search_student_name(Request $request){
        $result = DB::connection('dynamic')->table('inquiry_registration')->select('student_name','id')->where("student_name","LIKE", "%{$request->post('student_name')}%")->get();
        return json_encode($result);
    }

    public function get_student_info(Request $request){
        $result = DB::connection('dynamic')->table('student_registration')
            ->where(function($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->where('id',$request->post('student_id'))
            ->first();//Student_registration::where('id',$request->post('student_id'))->first();
        if (!$result) {
            return json_encode([
                'formno' => '',
                'student_name' => '',
                'fathername' => '',
                'scholar_no' => '',
                'adm_dt' => '',
                'class_name' => '',
                'fee_commitment_remarks' => '',
                'due_upto' => [],
                'siblings' => '0',
                'course_fees_head_orders_list_arr' => [],
            ]);
        }
        $due_chart_data = DB::connection('dynamic')->table('feesreceiptchallan')->select('str_json')->where('student_id',$request->post('student_id'))->first();//Feesreceiptchallan::select('str_json')->where('student_id',$request->post('student_id'))->first();

        $due_dates = DB::connection('dynamic')->table('course_fees_structure_master')->select('json_str')->where('class_name','=',$result->class_name)->first();
        
        $due_dates_j = (!empty($due_dates)) ? json_decode($due_dates->json_str,1) : '' ;
        $due_dates_ja = (!empty($due_dates_j)) ? $due_dates_j['due_date'] : '' ;
        // $due_dates_j = json_decode($due_dates->json_str,1);
        // $due_dates_ja = $due_dates_j['due_date'];

       $course_fees_head_orders_list_arr = DB::connection('dynamic')->table('course_fees_head_master')->select('ac_head_name')->orderBy('order','ASC')->get();

       $arr = json_decode($result->json_str,1);
       $arr = is_array($arr) ? $arr : [];
    //    print_r($arr['is_sibling_applied_for_admission']);die();
        $result1 = [];
        $data = [];
        $data2 = [];
        foreach($arr as $k => $ar){

            if('fathername' == $k) {
                $result->fathername = $ar;
                $data[] = [
                        $k => $ar,             
                ];
            }
            if('siblings_name' == $k) {
                $result1['1'] = [
                    $k => $ar,
                ];
            }
        }
        $originalDate = $result->registration_date;
        $formattedDate = $result->registration_date;
        try {
            // Try parsing with Carbon to handle both formats intelligently
            $date = Carbon::parse($originalDate);
            $formattedDate = $date->format('d-m-Y');
        } catch (\Exception $e) {
            // $formattedDate = null; // or handle the error as needed
        }
        $data_dt[] = ['adm_dt' => $formattedDate];
        $data1 = array_merge($data,$data_dt);
        for ($i=0;$i<count($data1);$i++){
            $data2 = [
                'formno' => (!empty($result->form_number)) ? $result->form_number : '',
                'student_name' => (!empty($result->student_name)) ? $result->student_name : '',
                'fathername' => (!empty($result->fathername)) ? $result->fathername : '',
                'scholar_no' => (!empty($result->scholar_no)) ? $result->scholar_no : '',
                // 'siblings' => (!empty($result1['siblings_name'])) ? $result1['siblings_name'] : '',
                'adm_dt' => $formattedDate,
                'class_name' => (!empty($result->class_name)) ? $result->class_name : '',
                'fee_commitment_remarks' => (!empty($result->fee_commitment_remarks)) ? $result->fee_commitment_remarks : '',
                'due_upto' => (!empty($due_dates_ja)) ? array_unique($due_dates_ja) : '' ,
            ];
        }

        // if(!empty($due_chart_data) && $due_chart_data->json_str!==null){
            
        //     $json_str_arr = json_decode($due_chart_data->json_str,1);
        //     $decode_json = json_decode($json_str_arr[0]['json_str'],1);
        //     $result = [];
        //     $demoIndex = 1;
        //     for ($i = 0; $i < count($decode_json["fees_date"]); $i++) {
        //         $demoData = [
        //             "fees_date" => $decode_json["fees_date"][$i],
        //             "account_name" => $decode_json["account_name"][$i],
        //             "fees" => $decode_json["fees"][$i],
        //             "due_date" => $decode_json["due_date"][$i],
        //             "term" => $decode_json["term"][$i]
        //         ];
        //         $result["Demo" . $demoIndex] = $demoData;
        //         $demoIndex++;
        //     }

        //     $data2['due_chart_data'] = $result;
        // }
        $data2['siblings'] = (!empty($arr['is_sibling_applied_for_admission']) ? $arr['is_sibling_applied_for_admission'] : '0');
        $data2['course_fees_head_orders_list_arr'] = $course_fees_head_orders_list_arr;
        // $data2['generate_due_chat'] = $generate_due_chat;
        return json_encode($data2);
    }

    public function student_fees_leadger(){
        $user = auth()->user();
        $sessionId = Auth::user()->id;
        $challan_data = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id', $sessionId)->get();
        $student_data = DB::connection('dynamic')->table('student_registration')
            ->where(function($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->where('id', $sessionId)
            ->first();
        return view('backend.student_panel.studentledgershow',compact('challan_data','student_data')); 
        // print_r($data);exit;

    }
    public function get_student_fees_struct(Request $request){

        $generate_due = DB::connection('dynamic')->table('generate_duechartstatus')->where('student_id','=',$request->post('student_id'))->first();
        $generate_due_j = json_decode($generate_due->json_str,1);
        $generate_due_chat_ar = json_decode($generate_due_j[0]['json_str'], true);
        $adjStudentId = (int) $request->post('student_id');
        if (is_array($generate_due_chat_ar) && class_exists(\App\Services\Fees\StudentFeeAdjustmentService::class)) {
            try {
                $adjustmentService = app(\App\Services\Fees\StudentFeeAdjustmentService::class);
                if ($adjustmentService->hasActiveAdjustments($adjStudentId, 'dynamic')) {
                    $paidMap = $adjustmentService->getPaidMapByHeadTerm($adjStudentId, 'dynamic');
                    $generate_due_chat_ar = $adjustmentService->applyToStructureArray($adjStudentId, $generate_due_chat_ar, 'dynamic', $paidMap);
                }
            } catch (\Throwable $e) {
                // Skip custom adjustments if service/tables are unavailable on target environment
            }
        }
        $generate_due_chat = is_array($generate_due_chat_ar)
            ? json_decode(json_encode($generate_due_chat_ar))
            : json_decode($generate_due_j[0]['json_str']);

        $due_chart_data = DB::connection('dynamic')->table('feesreceiptchallan')
            ->select('str_json')
            ->where('student_id', '=', $request->post('student_id'))
            ->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            })
            ->get();
        $data2 = [];
        $advance_received = 0;
        $tuition_amount_ = 0;
        $discount = 0;
        if(!empty($due_chart_data)){
            
            $json_str_arr = json_decode($due_chart_data,1);
            // $decode_json = json_decode('{"head_name":"ADMISSION FEES,ALUMNI FEES,CUATION MONEY","head_due_amount":"3000,1050,2000","head_rec_ammount":"3000,,","term_str":"1st,1st,1st","head_to_date":"2023-08-10,2023-08-10,2023-08-10","head_due_date":"2023-08-24,2023-08-24,2023-08-24","name_father":"Balram Prajapat","name_classsection":null,"name_admdt":"2023-07-18T09:29:21.000000Z","name_formno":"7303","name_scholarno":null,"feestype":"0","total_dueamount":null,"fee_commitment_remarks":null,"received_amount_details_remarks":null,"by_cash":"3000","late_fees_rate":"23434","late_fees_rate_due":null,"late_fees_rate_received":null,"payment_by_select":null,"late_fees_waive_off_due":null,"late_fees_waive_off_received":null,"from_employee":null,"old_advance_fees_due":null,"old_advance_fees_received":null,"from_party":null,"transfer_to_party":null,"late_fees_on_posting_due":null,"late_fees_on_posting_received":null,"advance_due":null,"advance_received":null,"late_fees_account":null,"advance_fees_account":null}',1);
            $result = [];
            $demoIndex = 1;
            foreach($json_str_arr as $json_str){
                $json_str_json = json_decode($json_str['str_json'],1);
                // $head_names = explode(',', $json_str_json['head_name']);
                //print_r($json_str_json);die;
                $head_names = !empty($json_str_json['head_name']) ? explode(',', $json_str_json['head_name']) : [];

                $head_due_amount = explode(',', $json_str_json['head_due_amount']);
                $head_rec_ammount = explode(',', $json_str_json['head_rec_ammount']);
                $term_str = explode(',', $json_str_json['term_str']);
                $head_to_date = explode(',', $json_str_json['head_to_date']);
                $head_due_date = explode(',', $json_str_json['head_due_date']);
                $advance_received = $json_str_json['advance_received'];
                $tuition_amount_ = isset($json_str_json['tuition_amount_']) ? $json_str_json['tuition_amount_'] : 0;
                $discount = $json_str_json['discount'];
                for ($i = 0; $i < count($head_names); $i++) {
                    if($head_due_amount[$i] === $head_rec_ammount[$i]){
                        $demoData = [
                            "head_name" => $head_names[$i],
                            "head_due_amount" => $head_due_amount[$i],
                            "head_rec_ammount" => $head_rec_ammount[$i],
                            "term_str" => $term_str[$i],
                            "head_to_date" => $head_to_date[$i],
                            "head_due_date" => $head_due_date[$i],
                        ];
                    } else {
                        $demoData = [
                            "head_name" => $head_names[$i],
                            "head_due_amount" => $head_due_amount[$i],
                            "head_rec_ammount" => $head_rec_ammount[$i],
                            "term_str" => $term_str[$i],
                            "head_to_date" => $head_to_date[$i],
                            "head_due_date" => $head_due_date[$i],
                        ];
                        
                    }
                    $demoIndex++;
                    $result[$demoIndex] = $demoData;
                    $demoIndex++;
                }
                
            }

            // print_r($discount);die;
            $uniqueData = [];

            foreach ($result as $key => $value) {
                $headName = $value['head_name'].'_'.$value['term_str'];
                $headRecAmount = $value['head_rec_ammount'];
            
                if (!isset($uniqueData[$headName])) {
                    $uniqueData[$headName] = [
                        "head_name" => $value['head_name'],
                        "head_due_amount" => $value['head_due_amount'],
                        "term_str" => $value['term_str'],
                        "head_to_date" => $value['head_to_date'],
                        "head_due_date" => $value['head_due_date'],
                        'head_rec_ammount' => 0,
                    ];
                }
            
                // Calculate the total received amount for each head_name
                if (!empty($headRecAmount)) {
                    $uniqueData[$headName]['head_rec_ammount'] += (float) $headRecAmount;
                }
            }

            $finalUniqueData = array_values($uniqueData);

            // added to update left fees based on generate due chart:
            // Get already paid heads for easy checking
            $paid_keys = [];
            foreach ($finalUniqueData as $paid) {
                $key = $paid['head_name'] . '-' . $paid['term_str'];
                $paid_keys[$key] = $paid;
            }

            // Build full due_chart_data from generate_due_chat
            $new_due_chart = [];

            $generate = $generate_due_chat_ar;
            $count = count($generate['fees']);

            for ($i = 0; $i < $count; $i++) {
                $head_name = $generate['account_name'][$i];
                $term = $generate['term'][$i];
                $key = $head_name . '-' . $term;

                $new_due_chart[] = [
                    'head_name' => $head_name,
                    'head_due_amount' => $generate['fees'][$i],
                    'term_str' => $term,
                    'head_to_date' => $generate['fees_date'][$i],
                    'head_due_date' => $generate['due_date'][$i],
                    'head_rec_ammount' => isset($paid_keys[$key]) ? $paid_keys[$key]['head_rec_ammount'] : 0
                ];
            }

            // end here code 
            

            $data2['due_chart_data']= $new_due_chart;
            $data2['discount'] = $discount;
        }
        
        $data2['advance_received'] = $advance_received;
        $data2['generate_due_chat'] = $generate_due_chat;
        $data2['tuition_amount_'] = $tuition_amount_;
        return json_encode($data2);
    }


    function cleanDecimal($value) {
        // Convert to string if it's not already
        $value = (string) $value;

        // Remove trailing ".00" if present
        if (preg_match('/^\d+\.00$/', $value)) {
            return substr($value, 0, -3); // Remove last 3 characters
        }

        return $value;
    }

    public function get_student_fees_struct_view(Request $request){
        $adjStudentId = (int) $request->post('student_id');
        $studentRecord = DB::connection('dynamic')->table('student_registration')
            ->select('class_name')
            ->where('id', $adjStudentId)
            ->first();

        $dueQuery = DB::connection('dynamic')->table('generate_duechartstatus')
            ->where('student_id', '=', $adjStudentId);
        if (\Illuminate\Support\Facades\Schema::connection('dynamic')->hasColumn('generate_duechartstatus', 'is_delete')) {
            $dueQuery->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            });
        }
        $dueRows = $dueQuery->orderByDesc('id')->get();
        if ($dueRows->count() > 1 && $studentRecord && !empty($studentRecord->class_name)
            && \Illuminate\Support\Facades\Schema::connection('dynamic')->hasColumn('generate_duechartstatus', 'class_name')) {
            $studentClass = trim((string) $studentRecord->class_name);
            $classMatched = $dueRows->filter(function ($row) use ($studentClass) {
                $rowClass = trim((string) ($row->class_name ?? ''));
                return strcasecmp($rowClass, $studentClass) === 0
                    || ltrim($rowClass, '0') === ltrim($studentClass, '0');
            })->values();
            if ($classMatched->isNotEmpty()) {
                $dueRows = $classMatched;
            }
        }
        $generate_due = $dueRows->first();

        $generate_due_chat_ar = null;
        if ($generate_due && !empty($generate_due->json_str)) {
            $generate_due_j = json_decode($generate_due->json_str, true);
            if (!empty($generate_due_j[0]['json_str'])) {
                $generate_due_chat_ar = json_decode($generate_due_j[0]['json_str'], true);
            } elseif (is_array($generate_due_j) && isset($generate_due_j['fees'])) {
                $generate_due_chat_ar = $generate_due_j;
            }
        }

        if (is_array($generate_due_chat_ar) && class_exists(\App\Services\Fees\StudentFeeAdjustmentService::class)) {
            try {
                $adjustmentService = app(\App\Services\Fees\StudentFeeAdjustmentService::class);
                if ($adjustmentService->hasActiveAdjustments($adjStudentId, 'dynamic')) {
                    $paidMap = $adjustmentService->getPaidMapByHeadTerm($adjStudentId, 'dynamic');
                    $generate_due_chat_ar = $adjustmentService->applyToStructureArray($adjStudentId, $generate_due_chat_ar, 'dynamic', $paidMap);
                }
            } catch (\Throwable $e) {
                // Skip custom adjustments if service/tables are unavailable on target environment
            }
        }
        $generate_due_chat = is_array($generate_due_chat_ar)
            ? json_decode(json_encode($generate_due_chat_ar))
            : null;

        // Fetch ALL active (non-deleted) challans so cumulative payments match get_student_fees_struct
        $allStudentChallans = DB::connection('dynamic')->table('feesreceiptchallan')
            ->select('id', 'due_upto', 'str_json')
            ->where('student_id', '=', $adjStudentId)
            ->where(function ($q) {
                $q->whereNull('is_delete')->orWhere('is_delete', 0);
            })
            ->orderBy('id', 'asc')
            ->get();

        $challanIdFilter = $request->post('challan_id');
        $dateFilter = $request->post('date');
        $selectedChallans = $allStudentChallans;
        if (!empty($challanIdFilter)) {
            $matchedById = $allStudentChallans->where('id', (int) $challanIdFilter);
            if ($matchedById->isNotEmpty()) {
                $selectedChallans = $matchedById;
            }
        } elseif (!empty($dateFilter)) {
            $matchedByDate = $allStudentChallans->where('due_upto', $dateFilter);
            if ($matchedByDate->isNotEmpty()) {
                $selectedChallans = $matchedByDate;
            }
        }

        $data2 = [];
        $advance_received = 0;
        $discount = [];
        $all_value = [
            'by_cash' => 0,
            'payment_by_select' => '',
            'payment_date' => '',
            'settlement_date' => '',
            'payment_gateway_txn_id' => '',
            'received_amount_details_remarks' => '',
            'fee_commitment_remarks' => '',
            'total_received' => 0,
            'balance_f' => 0,
            'late_fees_rate_due' => 0,
            'late_fees_rate_received' => 0,
            'late_fees_waive_off_due' => 0,
            'old_advance_fees_due' => 0,
            'old_advance_fees_received' => 0,
            'sub_total_due' => 0,
            'sub_total_received' => 0,
            'late_fees_on_posting_due' => 0,
            'late_fees_on_posting_received' => 0,
            'advance_received' => 0,
            'grand_total_due' => 0,
            'grand_total_received' => 0,
            'balance_due' => 0,
            'late_fees_account' => 0,
            'advance_fees_account' => 0,
        ];

        foreach ($selectedChallans as $challanRow) {
            $objs = json_decode($challanRow->str_json ?? '', true);
            if (!is_array($objs)) {
                continue;
            }
            $paymentGatewayTxnId = "";
            $settlement_date = "";
            if (!empty($objs['challan_id'])) {
                $paymentGatewayData = DB::connection('dynamic')->table('student_online_fee_payments')
                    ->where('transaction_id', $objs['challan_id'])
                    ->select('payment_gateway_transaction_id', 'settlement_date')
                    ->first();
                $paymentGatewayTxnId = $paymentGatewayData->payment_gateway_transaction_id ?? "";
                $settlement_date = $paymentGatewayData->settlement_date ?? "";
            }
            $subTotalReceived = $objs['sub_total_received'] ?? 0;
            $subTotalDue = $objs['sub_total_due'] ?? 0;
            $all_value = [
                'by_cash' => $objs['by_cash'] ?? 0,
                'payment_by_select' => $objs['payment_by_select'] ?? '',
                'payment_date' => $objs['payment_date'] ?? '',
                'settlement_date' => $settlement_date,
                'payment_gateway_txn_id' => $paymentGatewayTxnId,
                'received_amount_details_remarks' => $this->cleanDecimal($objs['received_amount_details_remarks'] ?? ''),
                'fee_commitment_remarks' => $this->cleanDecimal($objs['fee_commitment_remarks'] ?? ''),
                'total_received' => $objs['total_received'] ?? $subTotalReceived,
                'balance_f' => $objs['balance_f'] ?? 0,
                'late_fees_rate_due' => $objs['late_fees_rate_due'] ?? 0,
                'late_fees_rate_received' => $objs['late_fees_rate_received'] ?? 0,
                'late_fees_waive_off_due' => $objs['late_fees_waive_off_due'] ?? 0,
                'old_advance_fees_due' => $objs['old_advance_fees_due'] ?? 0,
                'old_advance_fees_received' => $objs['old_advance_fees_received'] ?? 0,
                'sub_total_due' => $subTotalDue,
                'sub_total_received' => $subTotalReceived,
                'late_fees_on_posting_due' => $objs['late_fees_on_posting_due'] ?? 0,
                'late_fees_on_posting_received' => $objs['late_fees_on_posting_received'] ?? 0,
                'advance_received' => $objs['advance_received'] ?? 0,
                'grand_total_due' => $objs['grand_total_due'] ?? $subTotalDue,
                'grand_total_received' => $objs['grand_total_received'] ?? $subTotalReceived,
                'balance_due' => $objs['balance_due'] ?? 0,
                'late_fees_account' => $objs['late_fees_account'] ?? 0,
                'advance_fees_account' => $objs['advance_fees_account'] ?? 0,
            ];
        }

        // Sum cumulative paid amounts per (head_name, term_str) across all non-deleted challans
        $paid_keys = [];
        $selected_keys = [];
        foreach ($selectedChallans as $selRow) {
            $selJson = json_decode($selRow->str_json ?? '', true);
            if (!is_array($selJson)) {
                continue;
            }
            $selHeads = !empty($selJson['head_name']) ? explode(',', (string) $selJson['head_name']) : [];
            $selTerms = isset($selJson['term_str']) ? explode(',', (string) $selJson['term_str']) : [];
            for ($si = 0; $si < count($selHeads); $si++) {
                $sHead = trim((string) ($selHeads[$si] ?? ''));
                $sTerm = trim((string) ($selTerms[$si] ?? ''));
                if ($sHead !== '') {
                    $selected_keys[strtoupper($sHead) . '-' . $sTerm] = true;
                }
            }
        }

        foreach ($allStudentChallans as $challanRow) {
            $json_str_json = json_decode($challanRow->str_json ?? '', true);
            if (!is_array($json_str_json)) {
                continue;
            }
            if (!empty($json_str_json['discount'])) {
                $discount = $json_str_json['discount'];
            }
            if (isset($json_str_json['advance_received']) && $json_str_json['advance_received'] !== '' && $json_str_json['advance_received'] !== null) {
                $advance_received = $json_str_json['advance_received'];
            }

            $head_names = !empty($json_str_json['head_name']) ? explode(',', (string) $json_str_json['head_name']) : [];
            $head_due_amount = isset($json_str_json['head_due_amount']) ? explode(',', (string) $json_str_json['head_due_amount']) : [];
            $head_rec_ammount = isset($json_str_json['head_rec_ammount']) ? explode(',', (string) $json_str_json['head_rec_ammount']) : [];
            $term_str = isset($json_str_json['term_str']) ? explode(',', (string) $json_str_json['term_str']) : [];
            $head_to_date = isset($json_str_json['head_to_date']) ? explode(',', (string) $json_str_json['head_to_date']) : [];
            $head_due_date = isset($json_str_json['head_due_date']) ? explode(',', (string) $json_str_json['head_due_date']) : [];

            for ($i = 0; $i < count($head_names); $i++) {
                $hName = trim((string) ($head_names[$i] ?? ''));
                $hTerm = trim((string) ($term_str[$i] ?? ''));
                if ($hName === '') {
                    continue;
                }
                $key = strtoupper($hName) . '-' . $hTerm;
                if (!isset($paid_keys[$key])) {
                    $paid_keys[$key] = [
                        'head_name' => $hName,
                        'head_due_amount' => (float) ($head_due_amount[$i] ?? 0),
                        'term_str' => $hTerm,
                        'head_to_date' => $head_to_date[$i] ?? '',
                        'head_due_date' => $head_due_date[$i] ?? '',
                        'head_rec_ammount' => 0.0,
                    ];
                } else {
                    $paid_keys[$key]['head_due_amount'] = max(
                        (float) $paid_keys[$key]['head_due_amount'],
                        (float) ($head_due_amount[$i] ?? 0)
                    );
                }
                $recVal = $head_rec_ammount[$i] ?? '';
                if ($recVal !== '' && $recVal !== null) {
                    $paid_keys[$key]['head_rec_ammount'] += (float) $recVal;
                }
            }
        }

        // Compute legacy tuition percentage discount if any is recorded in challan discount metadata
        $discountPercent = 0.0;
        if (is_array($discount)) {
            foreach ($discount as $discVal) {
                if ($discVal !== null && $discVal !== '' && preg_match('/\d+(?:\.\d+)?/', (string) $discVal, $m)) {
                    $discountPercent += (float) $m[0];
                }
            }
        }

        // Match each row in generate_due_chat_ar to compute true remaining per (head_name, term)
        // and overall student remaining balance (consistent with get_student_fees_struct)
        $totalFeesSum = 0.0;
        $totalPaidSum = 0.0;
        $totalRemainingSum = 0.0;
        $remainingByKey = [];
        $totalByKey = [];
        $metaByKey = [];

        $remainingPaidPool = [];
        foreach ($paid_keys as $k => $pItem) {
            $remainingPaidPool[$k] = (float) $pItem['head_rec_ammount'];
        }

        $matchedKeysInDueChart = [];
        if (is_array($generate_due_chat_ar) && !empty($generate_due_chat_ar['fees'])) {
            $count = count($generate_due_chat_ar['fees']);
            $lastIndexForKey = [];
            for ($i = 0; $i < $count; $i++) {
                $h = strtoupper(trim((string) ($generate_due_chat_ar['account_name'][$i] ?? '')));
                $t = trim((string) ($generate_due_chat_ar['term'][$i] ?? ''));
                $lastIndexForKey[$h . '-' . $t] = $i;
            }

            for ($i = 0; $i < $count; $i++) {
                $head_name = trim((string) ($generate_due_chat_ar['account_name'][$i] ?? ''));
                $term = trim((string) ($generate_due_chat_ar['term'][$i] ?? ''));
                $key = strtoupper($head_name) . '-' . $term;
                $matchedKeysInDueChart[$key] = true;

                $headTotal = (float) ($generate_due_chat_ar['fees'][$i] ?? 0);
                $poolAvailable = $remainingPaidPool[$key] ?? 0.0;
                $headDiscount = 0.0;
                if (strtoupper($head_name) === 'TUITION FEES' && $poolAvailable > 0 && $discountPercent > 0) {
                    $headDiscount = $headTotal * ($discountPercent / 100);
                }
                $netDueForRow = max(0.0, $headTotal - $headDiscount);

                if (($lastIndexForKey[$key] ?? $i) === $i) {
                    $headPaid = $poolAvailable;
                } else {
                    $headPaid = min($poolAvailable, $netDueForRow);
                }
                $remainingPaidPool[$key] = max(0.0, $poolAvailable - $headPaid);

                $headRemaining = max(0.0, round($headTotal - $headPaid - ($headPaid > 0 ? $headDiscount : 0.0), 2));

                $totalFeesSum += $headTotal;
                $totalPaidSum += $headPaid;
                $totalRemainingSum += $headRemaining;

                $remainingByKey[$key] = ($remainingByKey[$key] ?? 0.0) + $headRemaining;
                $totalByKey[$key] = ($totalByKey[$key] ?? 0.0) + $headTotal;
                if (!isset($metaByKey[$key])) {
                    $metaByKey[$key] = [
                        'head_to_date' => $generate_due_chat_ar['fees_date'][$i] ?? '',
                        'head_due_date' => $generate_due_chat_ar['due_date'][$i] ?? '',
                    ];
                }
            }
        }

        // Account for any paid/selected heads absent from generate_due_chat_ar (e.g. removed BUS FEES or LATE FEES)
        foreach ($remainingPaidPool as $key => $unmatchedPaid) {
            $alreadyMatched = isset($matchedKeysInDueChart[$key]);
            if ($alreadyMatched && abs($unmatchedPaid) < 0.001) {
                continue;
            }
            if (!$alreadyMatched && abs($unmatchedPaid) < 0.001 && !isset($selected_keys[$key])) {
                continue;
            }
            $meta = $paid_keys[$key] ?? [];
            $headTotal = max((float) ($meta['head_due_amount'] ?? 0), (float) $unmatchedPaid);
            $headRemaining = max(0.0, round($headTotal - (float) $unmatchedPaid, 2));
            $totalFeesSum += $headTotal;
            $totalPaidSum += (float) $unmatchedPaid;
            $totalRemainingSum += $headRemaining;
            $remainingByKey[$key] = ($remainingByKey[$key] ?? 0.0) + $headRemaining;
            $totalByKey[$key] = ($totalByKey[$key] ?? 0.0) + $headTotal;
        }

        // Build due_chart_data for the selected installment/challan(s) so paid installment details
        // display accurately while head_due_amount & remaining_amount show the current remaining fee
        $selectedInstallmentRows = [];
        foreach ($selectedChallans as $selRow) {
            $selJson = json_decode($selRow->str_json ?? '', true);
            if (!is_array($selJson)) {
                continue;
            }
            $selHeads = !empty($selJson['head_name']) ? explode(',', (string) $selJson['head_name']) : [];
            $selDueAmounts = isset($selJson['head_due_amount']) ? explode(',', (string) $selJson['head_due_amount']) : [];
            $selRecAmounts = isset($selJson['head_rec_ammount']) ? explode(',', (string) $selJson['head_rec_ammount']) : [];
            $selTerms = isset($selJson['term_str']) ? explode(',', (string) $selJson['term_str']) : [];
            $selToDates = isset($selJson['head_to_date']) ? explode(',', (string) $selJson['head_to_date']) : [];
            $selDueDates = isset($selJson['head_due_date']) ? explode(',', (string) $selJson['head_due_date']) : [];

            for ($si = 0; $si < count($selHeads); $si++) {
                $sHead = trim((string) ($selHeads[$si] ?? ''));
                $sTerm = trim((string) ($selTerms[$si] ?? ''));
                if ($sHead === '') {
                    continue;
                }
                $key = strtoupper($sHead) . '-' . $sTerm;
                $recAmt = ($selRecAmounts[$si] ?? '') !== '' ? (float) $selRecAmounts[$si] : 0.0;
                $dueAmt = ($selDueAmounts[$si] ?? '') !== '' ? (float) $selDueAmounts[$si] : 0.0;
                if (!isset($selectedInstallmentRows[$key])) {
                    $selectedInstallmentRows[$key] = [
                        'head_name' => $sHead,
                        'head_due_amount' => $dueAmt,
                        'term_str' => $sTerm,
                        'head_to_date' => trim((string) ($selToDates[$si] ?? ($metaByKey[$key]['head_to_date'] ?? ''))),
                        'head_due_date' => trim((string) ($selDueDates[$si] ?? ($metaByKey[$key]['head_due_date'] ?? ''))),
                        'head_rec_ammount' => 0.0,
                    ];
                } else {
                    $selectedInstallmentRows[$key]['head_due_amount'] = max(
                        (float) $selectedInstallmentRows[$key]['head_due_amount'],
                        $dueAmt
                    );
                }
                $selectedInstallmentRows[$key]['head_rec_ammount'] += $recAmt;
            }
        }

        $hasPositiveInstallmentRow = false;
        foreach ($selectedInstallmentRows as $instRow) {
            if ((float) $instRow['head_rec_ammount'] > 0) {
                $hasPositiveInstallmentRow = true;
                break;
            }
        }

        $new_due_chart = [];
        foreach ($selectedInstallmentRows as $key => $instRow) {
            if ($hasPositiveInstallmentRow && (float) $instRow['head_rec_ammount'] <= 0) {
                continue;
            }
            $cumPaidForKey = (float) ($paid_keys[$key]['head_rec_ammount'] ?? $instRow['head_rec_ammount']);
            $headRemaining = array_key_exists($key, $remainingByKey)
                ? round((float) $remainingByKey[$key], 2)
                : max(0.0, round(max((float) $instRow['head_due_amount'], $cumPaidForKey) - $cumPaidForKey, 2));

            $new_due_chart[] = [
                'head_name' => $instRow['head_name'],
                'head_due_amount' => $headRemaining,
                'head_total_amount' => $totalByKey[$key] ?? (float) $instRow['head_due_amount'],
                'term_str' => $instRow['term_str'],
                'head_to_date' => $instRow['head_to_date'],
                'head_due_date' => $instRow['head_due_date'] !== '' ? $instRow['head_due_date'] : '-',
                'head_rec_ammount' => (float) $instRow['head_rec_ammount'],
                'cumulative_paid' => $cumPaidForKey,
                'remaining_amount' => $headRemaining,
            ];
        }

        $all_value['balance_f'] = $totalRemainingSum;
        $all_value['balance_due'] = $totalRemainingSum;
        $all_value['sub_total_due'] = $totalRemainingSum;
        $all_value['grand_total_due'] = $totalRemainingSum;

        $data2['due_chart_data'] = $new_due_chart;
        $data2['discount'] = $discount;
        $data2['advance_received'] = $advance_received;
        $data2['generate_due_chat'] = $generate_due_chat;
        $data2['all_value'] = $all_value;
        $data2['summary'] = [
            'total_fees' => $totalFeesSum,
            'total_paid' => $totalPaidSum,
            'total_remaining' => $totalRemainingSum,
        ];
        return json_encode($data2);
    }

    public function save_feesreceipt_challan(Request $request){
        $check = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id','=',$request->post('search_student'))->first();

        $discount = [
            'lumpsum_fees' => $request->post('lumpsum_fees'),
            'siblings' => $request->post('siblings'),
            'staff_ward' => $request->post('staff_ward'),
            'lvn' => $request->post('lvn'),
        ];

        // if(empty($check)){
        //     $json = [

        // // 'head_name' => is_array($request->post('head_name1')) ? implode(',', $request->post('head_name1')) : $request->post('head_name1'),

        // 'head_name' => !empty($request->post('head_name1')) ? (is_array($request->post('head_name1')) ? implode(',', $request->post('head_name1')) : $request->post('head_name1')) : '',


        
        // 'head_due_amount' => is_array($request->post('head_due_amount1')) ? implode(',', $request->post('head_due_amount1')) : $request->post('head_due_amount1'),
        // 'head_rec_ammount' => is_array($request->post('head_rec_ammount1')) ? implode(',', $request->post('head_rec_ammount1')) : $request->post('head_rec_ammount1'),
        // // 'head_from_ammount' => is_array($request->post('head_from_ammount')) ? implode(',', $request->post('head_from_ammount')) : $request->post('head_from_ammount'),
        // 'term_str' => is_array($request->post('term_str1')) ? implode(',', $request->post('term_str1')) : $request->post('term_str1'),
        // 'head_to_date' => is_array($request->post('head_to_date1')) ? implode(',', $request->post('head_to_date1')) : $request->post('head_to_date1'),
        // 'head_due_date' => is_array($request->post('head_due_date1')) ? implode(',', $request->post('head_due_date1')) : $request->post('head_due_date1'),
        // 'tuition_amount_' => $request->post('tuition_amount_'),
        // 'name_father' => $request->post('name_father'),

        //         'name_classsection' => $request->post('name_classsection'),
        //         'name_admdt' => $request->post('name_admdt'),
        //         'name_formno' => $request->post('name_formno'),
        //         'name_scholarno' => $request->post('name_scholarno'),
        //         'feestype' => $request->post('feestype'),
        //         'total_dueamount' => $request->post('hidden_total_dueamount'),
        //         'sub_total_due' => $request->post('hidden_sub_total_due'),
        //         'sub_total_received' => $request->post('hidden_sub_total_received'),
        //         'total_received' => $request->post('hidden_total_received'),
        //         'balance_f' => $request->post('hidden_balance_f'),
        //         'grand_total_due' => $request->post('hidden_grand_total_due'),
        //         'grand_total_received' => $request->post('hidden_grand_total_received'),
        //         'balance_due' => $request->post('hidden_balance_due'),
        //         'fee_commitment_remarks' => $request->post('fee_commitment_remarks'),
        //         'received_amount_details_remarks' => $request->post('received_amount_details_remarks'),
        //         'by_cash' => $request->post('by_cash'),
        //         'late_fees_rate' => $request->post('late_fees_rate'),
        //         'late_fees_rate_due' => $request->post('late_fees_rate_due'),
        //         'late_fees_rate_received' => $request->post('late_fees_rate_received'),
        //         'payment_by_select' => $request->post('payment_by_select'),
        //         'late_fees_waive_off_due' => $request->post('late_fees_waive_off_due'),
        //         'late_fees_waive_off_received' => $request->post('late_fees_waive_off_received'),
        //         'from_employee' => $request->post('from_employee'),
        //         'old_advance_fees_due' => $request->post('old_advance_fees_due'),
        //         'old_advance_fees_received' => $request->post('old_advance_fees_received'),
        //         'from_party' => $request->post('from_party'),
        //         'transfer_to_party' => $request->post('transfer_to_party'),
        //         'late_fees_on_posting_due' => $request->post('late_fees_on_posting_due'),
        //         'late_fees_on_posting_received' => $request->post('late_fees_on_posting_received'),
        //         'advance_due' => $request->post('advance_due'),
        //         'advance_received' => $request->post('hidden_advance_received'),
        //         'late_fees_account' => $request->post('late_fees_account'),
        //         'advance_fees_account' => $request->post('advance_fees_account'),
        //         'discount' => $discount,
        //         'payment_date' => $request->post('payment_date'),
        //     ];
        //     $data = [
        //         'student_id' => $request->post('search_student'),
        //         'student_dob' => $request->post('student_dob'),
        //         'recpt_chain' => $request->post('recpt_chain'),
        //         'due_upto' => $request->post('due_upto'),
        //         'name_student' => $request->post('name_student'),
        //         'str_json' => json_encode($json),
        //     ];
        //     $cfs_list = DB::connection('dynamic')->table('feesreceiptchallan')->insert($data);//Feesreceiptchallan::Create($data);
        // }

        $json = [
            // 'head_name' => implode(',', $request->post('head_name')),

            // 'head_name' => is_array($request->post('head_name')) ? implode(',', $request->post('head_name')) : $request->post('head_name'),

            'head_name' => !empty($request->post('head_name')) ? (is_array($request->post('head_name')) ? implode(',', $request->post('head_name')) : $request->post('head_name')) : '',

            'head_due_amount' => implode(',', $request->post('head_due_amount')),
            'head_rec_ammount' => implode(',', $request->post('head_rec_ammount')),
            // 'head_from_ammount' => implode(',', $request->post('head_from_ammount')),
            'term_str' => implode(',',$request->post('term_str')),
            'head_to_date' => implode(',', $request->post('head_to_date')),
            'head_due_date' => implode(',', $request->post('head_due_date')),
            'tuition_amount_' => $request->post('tuition_amount_'),
            'name_father' => $request->post('name_father'),
            'name_classsection' => $request->post('name_classsection'),
            'name_admdt' => $request->post('name_admdt'),
            'name_formno' => $request->post('name_formno'),
            'name_scholarno' => $request->post('name_scholarno'),
            'feestype' => $request->post('feestype'),
            'total_dueamount' => $request->post('hidden_total_dueamount'),
            'sub_total_due' => $request->post('hidden_sub_total_due'),
            'sub_total_received' => $request->post('hidden_sub_total_received'),
            'total_received' => $request->post('hidden_total_received'),
            'balance_f' => $request->post('hidden_balance_f'),
            'grand_total_due' => $request->post('hidden_grand_total_due'),
            'grand_total_received' => $request->post('hidden_grand_total_received'),
            'balance_due' => $request->post('hidden_balance_due'),
            'fee_commitment_remarks' => $request->post('fee_commitment_remarks'),
            'received_amount_details_remarks' => $request->post('received_amount_details_remarks'),
            'by_cash' => $request->post('by_cash'),
            'late_fees_rate' => $request->post('late_fees_rate'),
            'late_fees_rate_due' => $request->post('late_fees_rate_due'),
            'late_fees_rate_received' => $request->post('late_fees_rate_received'),
            'payment_by_select' => $request->post('payment_by_select'),
            'late_fees_waive_off_due' => $request->post('late_fees_waive_off_due'),
            'late_fees_waive_off_received' => $request->post('late_fees_waive_off_received'),
            'from_employee' => $request->post('from_employee'),
            'old_advance_fees_due' => $request->post('old_advance_fees_due'),
            'old_advance_fees_received' => $request->post('old_advance_fees_received'),
            'from_party' => $request->post('from_party'),
            'transfer_to_party' => $request->post('transfer_to_party'),
            'late_fees_on_posting_due' => $request->post('late_fees_on_posting_due'),
            'late_fees_on_posting_received' => $request->post('late_fees_on_posting_received'),
            'advance_due' => $request->post('advance_due'),
            'advance_received' => $request->post('hidden_advance_received'),
            'late_fees_account' => $request->post('late_fees_account'),
            'advance_fees_account' => $request->post('advance_fees_account'),
            'discount' => $discount,
            'payment_date' => $request->post('payment_date'),
        ];
        $data = [
            'student_id' => $request->post('search_student'),
            'student_dob' => $request->post('student_dob'),
            'recpt_chain' => $request->post('recpt_chain'),
            'due_upto' => $request->post('due_upto'),
            'name_student' => $request->post('name_student'),
            'str_json' => json_encode($json),
        ];
        $cfs_list = DB::connection('dynamic')->table('feesreceiptchallan')->insert($data);//Feesreceiptchallan::Create($data);
        // echo '<pre>';
        // print_r($request->post());
        // die();
        return redirect()->back()->with('success','Fees Structure created successfully');
    }

    public function save_feesreceipt_challan_public(Request $request){
        if (!empty($request->session)){
            $db_name = $request->session; 
        } else if (!empty($request->session_name)){
            $db_name = $request->session_name;
        } else if (isset($_COOKIE['selectedYear'])) {
            $db_name = $_COOKIE['selectedYear'];
        } else if (session()->has('db_names')) {
            $db_name = session('db_names');
        } else {
            $db_name = env('DB_DATABASE', '2026_2027');
        }
        $dynamicConnectionName = 'dynamic';
        $dynamicConfig = Config::get("database.connections.{$dynamicConnectionName}");
        if (is_array($dynamicConfig) && ($dynamicConfig['driver'] ?? '') !== 'sqlite') {
            $dynamicConfig['database'] = $db_name;
            Config::set('database.connections.dynamic', $dynamicConfig);
            DB::purge('dynamic');
            DB::reconnect('dynamic');
        }

        $TotelTermAmount = $request->post('TotelTermAmount');
        $student_id = DB::connection('dynamic')->table('student_registration')
            ->where(function($q) {
                $q->where('is_archived', 0)->orWhereNull('is_archived');
            })
            ->where('scholar_no','=',$request->post('student_id'))
            ->first();
        $json_array_student = json_decode($student_id->json_str);
        $data_amount = $request->post('data_amount');
        // print_r($request->post());die();
        $matchedValues1 = array();
        $check = DB::connection('dynamic')->table('feesreceiptchallan')->where('student_id','=',$student_id->id)->first();
        if(!$check){
            $update = DB::connection('dynamic')->table('generate_duechartstatus')->where('student_id','=',$student_id->id)->first();
            $json_arr = json_decode($update->json_str,true);
            $json_data = json_decode($json_arr[0]['json_str']);
            
            foreach ($json_data as $key => $termValue) {
                foreach($termValue as $val){
                    $matchedValues1[$key][] = $val;
                    $matchedValues1['fees_rec'][] = '';
                }
            }
            
            $json = [
                // 'head_name' => implode(',', $matchedValues1['account_name']),

                'head_name' => !empty($matchedValues1['account_name']) ? implode(',', $matchedValues1['account_name']) : '',


                // 'head_name' => is_array($request->post('head_name1')) ? implode(',', $request->post('head_name1')) : $request->post('head_name1'),
                'head_due_amount' => implode(',', $matchedValues1['fees']),
                'head_rec_ammount' => implode(',', $matchedValues1['fees_rec']),
                // // 'head_from_ammount' => implode(',', $request->post('head_from_ammount')),
                'term_str' => implode(',',$matchedValues1['term']),
                'head_to_date' => implode(',', $matchedValues1['fees_date']),
                'head_due_date' => implode(',', $matchedValues1['due_date']),
                'tuition_amount_' => "",
                'name_father' => $json_array_student->fathername,
                'name_classsection' => "",
                'name_admdt' => "",
                'name_formno' => $json_array_student->form_number,
                'name_scholarno' => $json_array_student->scholar_no,
                'feestype' => "",
                'total_dueamount' => $TotelTermAmount,
                'sub_total_due' => $TotelTermAmount,
                'sub_total_received' => "",
                'total_received' => "",
                'balance_f' => "",
                'grand_total_due' => $TotelTermAmount,
                'grand_total_received' => $TotelTermAmount,
                'balance_due' => "",
                'fee_commitment_remarks' => "",
                'received_amount_details_remarks' => "",
                'by_cash' => $TotelTermAmount,
                'late_fees_rate' => "",
                'late_fees_rate_due' => "",
                'late_fees_rate_received' => "",
                'payment_by_select' => "",
                'late_fees_waive_off_due' => "",
                'late_fees_waive_off_received' => "",
                'from_employee' => "",
                'old_advance_fees_due' => "",
                'old_advance_fees_received' => "",
                'from_party' => "",
                'transfer_to_party' => "",
                'late_fees_on_posting_due' => "",
                'late_fees_on_posting_received' => "",
                'advance_due' => "",
                'advance_received' => "",
                'late_fees_account' => "",
                'advance_fees_account' => "",
                'discount' => ""
            ];

            $data = [
                'student_id' => $student_id->id,
                'student_dob' => $student_id->date_of_birth,
                // 'recpt_chain' => $request->post('recpt_chain'),
                // 'due_upto' => $request->post('due_upto'),
                'name_student' => $student_id->student_name,
                'str_json' => json_encode($json),
            ];
            $busInstallmentFee = $request->post('hiddenInput_busInstallmentFee');
            $indexbus = $request->post('hiddenInput_indexbus');

            $cfs_list = DB::connection('dynamic')->table('feesreceiptchallan')->insert($data);//Feesreceiptchallan::Create($data);
        }
        $busInstallmentFee = $request->post('hiddenInput_busInstallmentFee');
        $indexbus = $request->post('hiddenInput_indexbus');
        $bus_data = array();
        $amountbus = 0;
        if (!empty($busInstallmentFee)){
            for ($i = 0; $i < count($busInstallmentFee); $i++) {
                $bus_data[] = array(
                    'busInstallmentFee' => $busInstallmentFee[$i],
                    'indexbus' => $indexbus[$i]
                );
                $amountbus += $busInstallmentFee[$i];
            }
        }

        $busInstallmentFee = $request->post('hiddenInput_busInstallmentFee');
        $indexbus = $request->post('hiddenInput_indexbus');
            
        $g_duechart = DB::connection('dynamic')->table('generate_duechartstatus')->where('student_id','=',$student_id->id)->first();
        $g_json_to_array = json_decode($g_duechart->json_str);
        $g_json_str_arr = json_decode($g_json_to_array[0]->json_str);
        $term = $request->post('hiddentermsArray');

        
        $matchedValues = array();

        foreach ($g_json_str_arr->term as $key => $value) {
            foreach ($term as $termValue) {
                if ($value == $termValue) {
                    if($g_json_str_arr->account_name[$key] == 'BUS FEES'){
                        $matchedValues['fees_date'][] = $g_json_str_arr->fees_date[$key];
                        $matchedValues['account_and_fees'][] = $g_json_str_arr->account_name[$key];
                        $matchedValues['due_date'][] = $g_json_str_arr->due_date[$key];
                        $matchedValues['fees'][] = (!empty($amountbus) ? $amountbus : null);
                        $matchedValues['term'][] = $g_json_str_arr->term[$key];
                    } else {
                        $matchedValues['fees_date'][] = $g_json_str_arr->fees_date[$key];
                        $matchedValues['account_and_fees'][] = $g_json_str_arr->account_name[$key];
                        $matchedValues['due_date'][] = $g_json_str_arr->due_date[$key];
                        $matchedValues['fees'][] = $g_json_str_arr->fees[$key];
                        $matchedValues['term'][] = $g_json_str_arr->term[$key];
                    }
                    // Add values to the arrays under their corresponding keys
                }
            }
        }
        $total = array_sum($matchedValues['fees']);
        $json = [
            // 'head_name' => implode(',', $matchedValues['account_and_fees']),

            'head_name' => !empty($matchedValues['account_and_fees']) ? implode(',', $matchedValues['account_and_fees']) : '',


            'head_due_amount' => implode(',', $matchedValues['fees']),
            'head_rec_ammount' => implode(',', $matchedValues['fees']),
            // // 'head_from_ammount' => implode(',', $request->post('head_from_ammount')),
            'term_str' => implode(',',$matchedValues['term']),
            'head_to_date' => implode(',', $matchedValues['fees_date']),
            'head_due_date' => implode(',', $matchedValues['due_date']),
            'tuition_amount_' => "",
            'name_father' => $json_array_student->fathername,
            'name_classsection' => "",
            'name_admdt' => "",
            'name_formno' => $json_array_student->form_number,
            'name_scholarno' => $json_array_student->scholar_no,
            'feestype' => "",
            'total_dueamount' => $TotelTermAmount,
            'sub_total_due' => $TotelTermAmount,
            'sub_total_received' => "",
            'total_received' => "",
            'balance_f' => "",
            'grand_total_due' => $TotelTermAmount,
            'grand_total_received' => $TotelTermAmount,
            'balance_due' => "",
            'fee_commitment_remarks' => "",
            'received_amount_details_remarks' => "",
            'by_cash' => $TotelTermAmount,
            'late_fees_rate' => "",
            'late_fees_rate_due' => "",
            'late_fees_rate_received' => "",
            'payment_by_select' => "",
            'late_fees_waive_off_due' => "",
            'late_fees_waive_off_received' => "",
            'from_employee' => "",
            'old_advance_fees_due' => "",
            'old_advance_fees_received' => "",
            'from_party' => "",
            'transfer_to_party' => "",
            'late_fees_on_posting_due' => "",
            'late_fees_on_posting_received' => "",
            'advance_due' => "",
            'advance_received' => "",
            'late_fees_account' => "",
            'advance_fees_account' => "",
            'discount' => ""
        ];
        $data = [
            'student_id' => $student_id->id,
            'student_dob' => $student_id->date_of_birth,
            // 'recpt_chain' => $request->post('recpt_chain'),
            // 'due_upto' => $request->post('due_upto'),
            'name_student' => $student_id->student_name,
            'str_json' => json_encode($json),
        ];
        // print_r($data);die();
        $cfs_list = DB::connection('dynamic')->table('feesreceiptchallan')->insert($data);//Feesreceiptchallan::Create($data);
        // echo '<pre>';
        // print_r($request->post());
        // die();
        $data['bus_data'] = $bus_data;
        $data['student_data'] = [
            'student_id' => $student_id->id,
            'student_dob' => $student_id->date_of_birth,
            'name_student' => $student_id->student_name,
            'class_name' => $student_id->class_name,
            'payment_date' => date("d-m-yy"),
            'str_json' => json_encode($json),
        ];
        $data['success'] = ['success'=>'Fees Structure created successfully'];
        return $data;
    }

    public function student_ledger_receipt_challan(Request $request){
        $data = $request->all();
        $data_student_name = Student_registration::select('student_name','id','form_number')->get();
        $course_fees_head_orders_list_arr = Course_fees_head_master::orderBy('order','ASC')->get();
        $late_fees_master = Late_fees_master::where('id',1)->first();
        $lumpsum_fees = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','lumpsum fees deposit')->first();
        $siblings = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','siblings')->first();
        return view('backend.Fees-module.Student_ledger_Fees_receipt_challan',compact('data','data_student_name','course_fees_head_orders_list_arr','late_fees_master','lumpsum_fees','siblings'));
    }
    public function student_view_part(Request $request){
        $data = $request->all();
        $data_student_name = Student_registration::select('student_name','id','form_number')->get();
        $course_fees_head_orders_list_arr = Course_fees_head_master::orderBy('order','ASC')->get();
        $late_fees_master = Late_fees_master::where('id',1)->first();
        $lumpsum_fees = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','lumpsum fees deposit')->first();
        $siblings = DB::connection('dynamic')->table('fees_types_master')->where('fees_type','=','siblings')->first();
        return view('backend.student_panel.view_fees_part',compact('data','data_student_name','course_fees_head_orders_list_arr','late_fees_master','lumpsum_fees','siblings'));
    }



    public function update_checkbox_state(Request $request)
    {
        $scholar_no = $request->post('scholar_no');
        $checkboxName = $request->post('checkboxName');
        $isChecked = $request->post('isChecked') === 'true' ? true : false;
    
        // Update student's checkbox state based on checkboxName
        $student = Student::where('scholar_no', $scholar_no)->first();
        if ($student) {
            $student->$checkboxName = $isChecked;
            $student->save();
        }
    
        // Return success response
        return response()->json(['message' => 'Checkbox state updated successfully']);
    }

    public function fetch_student_data(Request $request)
{
    $scholar_no = $request->post('scholar_no');
    
    // Fetch student data based on scholar_no
    $student = Student::where('scholar_no', $scholar_no)->first();

    // Prepare response data
    $response = [
        'siblings' => $student->siblings ?? false,
        'staff_ward' => $student->staff_ward ?? false,
        'lvn' => $student->lvn ?? false,
        // Add more fields as needed
    ];

    return response()->json($response);
}



// In your controller
public function fetchStudentData(Request $request)
{
    $scholarNo = $request->input('scholar_no');
    $student = DB::connection('dynamic')->table('student_registration')
        ->where(function($q) {
            $q->where('is_archived', 0)->orWhereNull('is_archived');
        })
        ->where('scholar_no', $scholarNo)
        ->first();
    $feesData = DB::connection('dynamic')->table('feesreceiptchallan')->where('scholar_no', $scholarNo)->first();

    if ($student) {
        return response()->json([
            'success' => true,
            'student' => [
                'siblings' => $feesData->is_sibling_applied_for_admission ?? '',
                'lumpsum_fees' => $student->lumpsum_fees,
                'staff_ward' => $student->staff_ward,
                'lvn' => $student->lvn
            ]
        ]);
    } else {
        return response()->json(['success' => false, 'message' => 'Student not found.']);
    }
}

public function updateStudentData(Request $request)
{
    $scholarNo = $request->input('scholar_no');
    $checkboxName = $request->input('checkboxName');
    $isChecked = $request->input('isChecked');

    // Fetch the student
    $student = DB::connection('dynamic')->table('student_registration')
        ->where(function($q) {
            $q->where('is_archived', 0)->orWhereNull('is_archived');
        })
        ->where('scholar_no', $scholarNo)
        ->first();
    if ($checkboxName == 'siblings') {
        $feesData = DB::table('feesreceiptchallan')->where('scholar_no', $scholarNo)->first();
        if(!$feesData){
            return response()->json(['success' => false, 'message' => 'Student not foundin feesreciept.']); 
        }
        DB::table('feesreceiptchallan')->where('scholar_no', $scholarNo)->update(['is_sibling_applied_for_admission' => $isChecked]);
        return response()->json(['success' => false, 'message' => 'Student not found.']);
    }

    if ($student) {
       DB::table('student_registration')->where('scholar_no', $scholarNo)->update([$checkboxName => $isChecked]);
        return response()->json(['success' => true, 'message' => 'Student data updated successfully.']);
    } else {
        return response()->json(['success' => false, 'message' => 'Student not found.']);
    }
}



}
