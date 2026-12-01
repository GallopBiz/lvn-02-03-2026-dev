<?php

namespace App\Http\Controllers;
  
use Illuminate\Http\Request;
use App\Services\PaymentGatewayService;
use Illuminate\Support\Facades\Session;
use Exception;
  
class RazorpayPaymentController extends Controller
{
    /**
     * Write code on Method
     *
     * @return response()
     */
    public function index()
    {        
        unset($_SESSION['success']);
        return view('razorpayView');
    }
  
    /**
     * Write code on Method
     *
     * @return response()
     */
    public function store(Request $request, PaymentGatewayService $gatewayService)
    {
        $input = $request->all();
  
        $paymentId = $input['razorpay_payment_id'] ?? null;
        $payment = $paymentId ? $gatewayService->fetchPaymentDetails($paymentId) : null;

        $data = [
            'headname' => $input['headname'] ?? '',
            'headfees' => $input['headfees'] ?? 0,
            'hidden_total_dueamount' => $input['hidden_total_dueamount'] ?? 0,
            'termSelect_select' => $input['termSelect_select'] ?? '',
            'term_str' => $input['term_str'] ?? '',
            'head_to_date' => $input['head_to_date'] ?? '',
            'head_due_date' => $input['head_due_date'] ?? '',
            'student_dob' => $input['student_dob'] ?? '',
            'scholar_no' => $input['scholar_no'] ?? '',
            'student_name' => $input['name_student'] ?? '',
            'class_name' => $input['class_name'] ?? '',
        ];

        if (!empty($paymentId) && $payment) {
            try {
                $amount = $payment['amount'] ?? 0;
                $gatewayService->capturePayment($paymentId, (int) $amount);
            } catch (Exception $e) {
                Session::put('error', $e->getMessage());
                return redirect()->back();
            }
        }
          
        return redirect()->route('fees_payments_success', ['id' => $input['student_id'] ?? 0, 'data' => $data])
            ->with('success', 'Payment successful.');
    }
}

