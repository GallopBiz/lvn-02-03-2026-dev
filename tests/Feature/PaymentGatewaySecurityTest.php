<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentGatewaySecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['mysql', 'dynamic'];
    protected array $pgSettingsBackup = [];

    protected function setUp(): void
    {
        $this->afterApplicationCreated(function () {
            $activeDb = '2025_2026';
            Config::set('database.connections.mysql.database', $activeDb);
            Config::set('database.connections.dynamic.database', $activeDb);
            DB::purge('mysql');
            DB::purge('dynamic');

            foreach (['2025_2026', '2026_2027'] as $db) {
                $this->pgSettingsBackup[$db] = DB::table("{$db}.payment_gateway_settings")
                    ->get()
                    ->map(fn($r) => (array) $r)
                    ->all();
            }
        });

        parent::setUp();

        DB::connection('dynamic')->table('payment_gateway_settings')->delete();

        $gatewayService = app(PaymentGatewayService::class);
        $gatewayService->setSetting('razorpay', 'mode', 'live', false);
    }

    protected function tearDown(): void
    {
        foreach (['2025_2026', '2026_2027'] as $db) {
            DB::table("{$db}.feesreceiptchallan")
                ->where('old_fee_rec_no', 'like', 'txn_idemp_%')
                ->orWhere('old_fee_rec_no', 'like', 'txn_wh_%')
                ->orWhere('old_fee_rec_no', 'like', 'txn_rcpt_%')
                ->delete();
            DB::table("{$db}.student_online_fee_payments")
                ->where('transaction_id', 'like', 'txn_wh_%')
                ->orWhere('transaction_id', 'like', 'txn_idemp_%')
                ->orWhere('transaction_id', 'like', 'txn_tamper_%')
                ->orWhere('transaction_id', 'like', 'txn_rcpt_%')
                ->orWhere('order_id', 'order_fake_998877')
                ->orWhere('order_id', 'order_fake_dynamic_8133')
                ->delete();
            DB::table("{$db}.student_registration")
                ->where('scholar_no', 'like', 'SCH_NO_DUE_%')
                ->delete();

            if (isset($this->pgSettingsBackup[$db])) {
                DB::table("{$db}.payment_gateway_settings")->delete();
                if (!empty($this->pgSettingsBackup[$db])) {
                    DB::table("{$db}.payment_gateway_settings")->insert($this->pgSettingsBackup[$db]);
                }
            }
        }

        parent::tearDown();
    }

    /**
     * Test HMAC-SHA256 payment signature verification.
     */
    public function test_payment_signature_verification_validates_correctly()
    {
        $gatewayService = app(PaymentGatewayService::class);
        $secret = 'test_secret_key_12345';
        $gatewayService->setSetting('razorpay', 'key_secret', $secret);

        $orderId = 'order_test_123456';
        $paymentId = 'pay_test_987654';

        // Valid signature
        $validSignature = hash_hmac('sha256', "{$orderId}|{$paymentId}", $secret);
        $this->assertTrue($gatewayService->verifyPaymentSignature($orderId, $paymentId, $validSignature));

        // Tampered payment ID
        $tamperedPaymentId = 'pay_tampered_000000';
        $this->assertFalse($gatewayService->verifyPaymentSignature($orderId, $tamperedPaymentId, $validSignature));

        // Tampered signature
        $tamperedSignature = 'invalid_signature_string';
        $this->assertFalse($gatewayService->verifyPaymentSignature($orderId, $paymentId, $tamperedSignature));
    }

    /**
     * Test HMAC-SHA256 webhook signature verification.
     */
    public function test_webhook_signature_verification_validates_correctly()
    {
        $gatewayService = app(PaymentGatewayService::class);
        $webhookSecret = 'webhook_secret_xyz';
        Config::set('services.razorpay.webhook_secret', $webhookSecret);

        $payload = json_encode(['event' => 'payment.captured', 'payload' => []]);

        // Valid signature
        $validSignature = hash_hmac('sha256', $payload, $webhookSecret);
        $this->assertTrue($gatewayService->verifyWebhookSignature($payload, $validSignature));

        // Tampered payload
        $tamperedPayload = json_encode(['event' => 'payment.failed']);
        $this->assertFalse($gatewayService->verifyWebhookSignature($tamperedPayload, $validSignature));
    }

    /**
     * Test encrypted storage at rest for credentials in payment_gateway_settings table.
     */
    public function test_sensitive_credentials_stored_encrypted_at_rest()
    {
        $gatewayService = app(PaymentGatewayService::class);
        $plainSecret = 'my_super_secret_key_abc123';

        $gatewayService->setSetting('razorpay', 'key_secret', $plainSecret, true);

        // Verify stored in DB as ciphertext, NOT plaintext
        $row = DB::connection('dynamic')
            ->table('payment_gateway_settings')
            ->where('gateway', 'razorpay')
            ->where('key_name', 'key_secret')
            ->first();

        $this->assertNotNull($row);
        $this->assertNotEquals($plainSecret, $row->key_value);
        $this->assertEquals($plainSecret, Crypt::decryptString($row->key_value));

        // Verify getter decrypts it properly
        $retrieved = $gatewayService->getRazorpayKeySecret();
        $this->assertEquals($plainSecret, $retrieved);
    }

    /**
     * Test secret masking helper protects secrets from UI display.
     */
    public function test_mask_secret_helper_masks_correctly()
    {
        $gatewayService = app(PaymentGatewayService::class);

        $secret = '81113lplAmdz5GLlAWnKzirA';
        $masked = $gatewayService->maskSecret($secret);
        $this->assertEquals('••••••••••••••••', $masked);
        $this->assertStringNotContainsString($secret, $masked);

        $this->assertEquals('', $gatewayService->maskSecret(''));
        $this->assertEquals('', $gatewayService->maskSecret(null));
    }

    /**
     * Test admin settings route requires authentication.
     */
    public function test_unauthenticated_user_cannot_access_payment_gateway_settings()
    {
        $response = $this->get(route('payment-gateway-settings'));
        $response->assertRedirect('/login');
    }

    /**
     * Test authorized admin can view settings without secrets exposed.
     */
    public function test_admin_can_view_settings_interface_with_masked_secrets()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $response = $this->get(route('payment-gateway-settings'));
        $response->assertStatus(200);
        $response->assertSee('Payment Gateway Settings');
        $response->assertSee('Razorpay');

        // Verify actual private secrets are not leaked in the HTML response
        $gatewayService = app(PaymentGatewayService::class);
        $secret = $gatewayService->getRazorpayKeySecret();
        if (!empty($secret)) {
            $response->assertDontSee($secret);
        }
    }

    /**
     * Test switching between Live Mode and Test Mode.
     */
    public function test_switching_between_live_and_test_mode()
    {
        $gatewayService = app(PaymentGatewayService::class);

        // Configure Live Credentials
        $gatewayService->setSetting('razorpay', 'live_key_id', 'rzp_live_test_live_key', false);
        $gatewayService->setSetting('razorpay', 'live_key_secret', 'live_secret_val_123', true);

        // Configure Test Credentials
        $gatewayService->setSetting('razorpay', 'test_key_id', 'rzp_test_test_sandbox_key', false);
        $gatewayService->setSetting('razorpay', 'test_key_secret', 'test_secret_val_456', true);

        // 1. Switch to Live Mode
        $gatewayService->setSetting('razorpay', 'mode', 'live', false);
        $this->assertEquals('live', $gatewayService->getRazorpayMode());
        $this->assertFalse($gatewayService->isRazorpayTestMode());
        $this->assertEquals('rzp_live_test_live_key', $gatewayService->getRazorpayKeyId());
        $this->assertEquals('live_secret_val_123', $gatewayService->getRazorpayKeySecret());

        // 2. Switch to Test Mode
        $gatewayService->setSetting('razorpay', 'mode', 'test', false);
        $this->assertEquals('test', $gatewayService->getRazorpayMode());
        $this->assertTrue($gatewayService->isRazorpayTestMode());
        $this->assertEquals('rzp_test_test_sandbox_key', $gatewayService->getRazorpayKeyId());
        $this->assertEquals('test_secret_val_456', $gatewayService->getRazorpayKeySecret());
    }

    /**
     * Test admin can update Razorpay mode and credentials via settings form.
     */
    public function test_admin_can_update_mode_and_credentials_via_settings()
    {
        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user, 'web');

        $payload = [
            'razorpay_mode' => 'test',
            'is_razorpay_enabled' => 1,
            'live_key_id' => 'rzp_live_new_live_id',
            'live_key_secret' => 'new_live_secret_xyz',
            'test_key_id' => 'rzp_test_new_test_id',
            'test_key_secret' => 'new_test_secret_abc',
        ];

        $response = $this->post(route('payment-gateway-settings.razorpay'), $payload);
        $response->assertRedirect(route('payment-gateway-settings'));
        $response->assertSessionHas('success');

        $gatewayService = app(PaymentGatewayService::class);
        $this->assertTrue($gatewayService->isRazorpayTestMode());
        $this->assertEquals('rzp_test_new_test_id', $gatewayService->getRazorpayKeyId());
        $this->assertEquals('new_test_secret_abc', $gatewayService->getRazorpayKeySecret());
    }

    /**
     * Test storeFeesBeforePayment creates order on server-side and returns order_id & key without secrets.
     */
    public function test_store_fees_before_payment_creates_order_securely()
    {
        // Mock Razorpay Order API call
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_fake_998877',
                'entity' => 'order',
                'amount' => 500000,
                'amount_paid' => 0,
                'amount_due' => 500000,
                'currency' => 'INR',
                'receipt' => 'txn_test_123',
                'status' => 'created',
            ], 200),
        ]);

        // Find or create a student
        $student = DB::connection('dynamic')->table('student_registration')->first();
        if (!$student) {
            $studentId = DB::connection('dynamic')->table('student_registration')->insertGetId([
                'student_name' => 'Test Student',
                'scholar_no' => 'SCH_TEST_99',
                'created_at' => now(),
            ]);
        } else {
            $studentId = $student->id;
        }

        $payload = [
            'student_id' => $studentId,
            'fees' => [
                '1st_TUITION FEES' => [
                    'account_name' => 'TUITION FEES',
                    'fee_term' => '1st',
                    'fees' => 5000,
                    'remaining_amount' => 5000,
                    'late_fee' => 0,
                    'discount' => 0,
                ]
            ],
            'lumsum' => 0,
        ];

        $response = $this->postJson(route('store-fees-before-payment'), $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'order_id' => 'order_fake_998877',
            'amount' => 500000,
            'currency' => 'INR',
        ]);

        // Ensure private secret key is NEVER exposed in the JSON response
        $gatewayService = app(PaymentGatewayService::class);
        $secret = $gatewayService->getRazorpayKeySecret();
        if (!empty($secret)) {
            $response->assertJsonMissing(['secret' => $secret]);
        }

        // Verify transaction record was created with order_id
        $txnId = $response->json('transaction_id');
        $record = DB::connection('dynamic')
            ->table('student_online_fee_payments')
            ->where('transaction_id', $txnId)
            ->first();

        $this->assertNotNull($record);
        $this->assertEquals('order_fake_998877', $record->order_id);
        $this->assertEquals('pending', $record->status);
    }

    /**
     * Test paymentSuccess rejects tampered payment signatures.
     */
    public function test_payment_success_rejects_tampered_signature()
    {
        $secret = 'test_secret_for_rejection';
        Config::set('services.razorpay.secret', $secret);

        $student = DB::connection('dynamic')->table('student_registration')->first();
        $studentId = $student ? $student->id : 1;
        $txnId = 'txn_tamper_test_' . uniqid();
        $orderId = 'order_valid_123';

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => $txnId,
            'order_id' => $orderId,
            'student_id' => $studentId,
            'fee_term' => '1st',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 5000,
            'allocated_amount' => 5000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tamperedPayload = [
            'transaction_id' => $txnId,
            'razorpay_payment_id' => 'pay_abc_123',
            'razorpay_order_id' => $orderId,
            'razorpay_signature' => 'totally_fake_and_invalid_signature',
        ];

        $response = $this->postJson(route('payment.success'), $tamperedPayload);
        $response->assertStatus(400);
        $response->assertJson([
            'message' => 'Payment signature verification failed. Untrusted payment.',
        ]);

        // Verify status remains pending and was not marked as paid
        $record = DB::connection('dynamic')
            ->table('student_online_fee_payments')
            ->where('transaction_id', $txnId)
            ->first();
        $this->assertEquals('pending', $record->status);
    }

    /**
     * Test paymentSuccess idempotency: duplicate submissions do not insert duplicate receipts.
     */
    public function test_payment_success_is_idempotent()
    {
        $gatewayService = app(PaymentGatewayService::class);
        $secret = 'test_secret_idempotent';
        $gatewayService->setSetting('razorpay', 'mode', 'live', false);
        $gatewayService->setSetting('razorpay', 'key_secret', $secret);
        $gatewayService->setSetting('razorpay', 'live_key_secret', $secret);

        $student = DB::connection('dynamic')->table('student_registration')->first();
        $studentId = $student ? $student->id : 1;
        $txnId = 'txn_idemp_' . uniqid();
        $orderId = 'order_idemp_111';
        $paymentId = 'pay_idemp_222';

        $validSignature = hash_hmac('sha256', "{$orderId}|{$paymentId}", $secret);

        Http::fake([
            "https://api.razorpay.com/v1/payments/{$paymentId}" => Http::response([
                'id' => $paymentId,
                'entity' => 'payment',
                'amount' => 500000,
                'currency' => 'INR',
                'status' => 'captured',
                'order_id' => $orderId,
            ], 200),
        ]);

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => $txnId,
            'order_id' => $orderId,
            'student_id' => $studentId,
            'fee_term' => '1st',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 5000,
            'allocated_amount' => 5000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'transaction_id' => $txnId,
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => $orderId,
            'razorpay_signature' => $validSignature,
        ];

        // First submission - should succeed
        $response1 = $this->postJson(route('payment.success'), $payload);
        $response1->assertStatus(200);

        // Verify marked as paid
        $recordAfterFirst = DB::connection('dynamic')
            ->table('student_online_fee_payments')
            ->where('transaction_id', $txnId)
            ->first();
        $this->assertEquals('paid', $recordAfterFirst->status);

        // Count receipts in feesreceiptchallan
        $expectedOldFeeRecNo = $txnId . '__' . $paymentId;
        $receiptCount1 = DB::connection('dynamic')
            ->table('feesreceiptchallan')
            ->where('old_fee_rec_no', $expectedOldFeeRecNo)
            ->count();

        // Second submission (e.g. duplicate retry or page refresh)
        $response2 = $this->postJson(route('payment.success'), $payload);
        $response2->assertStatus(200);

        // Verify receipt count has NOT increased
        $receiptCount2 = DB::connection('dynamic')
            ->table('feesreceiptchallan')
            ->where('old_fee_rec_no', $expectedOldFeeRecNo)
            ->count();

        $this->assertEquals($receiptCount1, $receiptCount2);
    }

    /**
     * Test webhook rejects invalid signature and processes valid event.
     */
    public function test_razorpay_webhook_signature_and_processing()
    {
        $gatewayService = app(PaymentGatewayService::class);
        $webhookSecret = 'test_webhook_secret_secure';
        $gatewayService->setSetting('razorpay', 'mode', 'live', false);
        $gatewayService->setSetting('razorpay', 'webhook_secret', $webhookSecret);
        $gatewayService->setSetting('razorpay', 'live_webhook_secret', $webhookSecret);
        Config::set('services.razorpay.webhook_secret', $webhookSecret);

        $payload = [
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_wh_123',
                        'order_id' => 'order_wh_456',
                        'status' => 'captured',
                        'amount' => 500000,
                        'notes' => [
                            'transaction_id' => 'txn_wh_789',
                        ],
                    ],
                ],
            ],
        ];

        $rawBody = json_encode($payload);

        // Missing signature -> 400
        $responseMissing = $this->call('POST', route('razorpay.webhook'), [], [], [], [], $rawBody);
        $responseMissing->assertStatus(400);

        // Invalid signature -> 400
        $responseInvalid = $this->call(
            'POST',
            route('razorpay.webhook'),
            [],
            [],
            [],
            ['HTTP_X-Razorpay-Signature' => 'invalid_sig'],
            $rawBody
        );
        $responseInvalid->assertStatus(400);

        // Insert transaction record to be processed by webhook
        $student = DB::connection('dynamic')->table('student_registration')->first();
        $studentId = $student ? $student->id : 1;

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => 'txn_wh_789',
            'order_id' => 'order_wh_456',
            'student_id' => $studentId,
            'fee_term' => '1st',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 5000,
            'allocated_amount' => 5000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Valid signature -> 200
        $validSignature = hash_hmac('sha256', $rawBody, $webhookSecret);
        $responseValid = $this->call(
            'POST',
            route('razorpay.webhook'),
            [],
            [],
            [],
            ['HTTP_X-Razorpay-Signature' => $validSignature],
            $rawBody
        );
        $responseValid->assertStatus(200);
        $responseValid->assertJson(['status' => 'processed']);

        // Verify status updated to paid and payment_gateway_transaction_id set
        $updatedRecord = DB::connection('dynamic')
            ->table('student_online_fee_payments')
            ->where('transaction_id', 'txn_wh_789')
            ->first();
        $this->assertEquals('paid', $updatedRecord->status);
        $this->assertEquals('pay_wh_123', $updatedRecord->payment_gateway_transaction_id);
    }

    /**
     * Test getFeeStructure handles students with no due chart without throwing Undefined variable $fee.
     */
    public function test_public_page_get_fee_structure_handles_missing_due_chart_gracefully()
    {
        $uniqueScholarNo = uniqid('SCH_NO_DUE_');
        // Insert student without any due chart records
        DB::connection('dynamic')->table('student_registration')->insert([
            'scholar_no' => $uniqueScholarNo,
            'student_name' => 'No Due Chart Student',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post('/public-page', [
            'scholar_id' => $uniqueScholarNo,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('error');
    }

    /**
     * Test getFeeStructure loads valid student with due chart successfully.
     */
    public function test_public_page_get_fee_structure_loads_valid_student()
    {
        $student = DB::connection('dynamic')->table('student_registration')->where('scholar_no', '8133')->first();
        if ($student) {
            $response = $this->post('/public-page', [
                'scholar_id' => '8133',
            ]);
            $response->assertStatus(200);
            $response->assertViewIs('fee_structure.index');
            $response->assertViewHas('activeConn', 'dynamic');
        } else {
            $this->assertTrue(true);
        }
    }

    /**
     * Test storeFeesBeforePayment resolves students from dynamic DB even when default mysql DB is a different session.
     */
    public function test_store_fees_before_payment_finds_dynamic_student_when_default_mysql_differs()
    {
        $dynamicStudent = DB::connection('dynamic')->table('student_registration')->where('scholar_no', '8133')->first();
        if (!$dynamicStudent) {
            $this->markTestSkipped('Scholar 8133 not present in dynamic database.');
        }

        // Simulate production .env where mysql=2026_2027 while PublicController uses dynamic=2025_2026
        Config::set('database.connections.mysql.database', '2026_2027');
        DB::purge('mysql');

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_fake_dynamic_8133',
                'entity' => 'order',
                'amount' => 500000,
                'amount_paid' => 0,
                'amount_due' => 500000,
                'currency' => 'INR',
                'receipt' => 'txn_dyn_8133',
                'status' => 'created',
            ], 200),
        ]);

        try {
            $response = $this->postJson(route('store-fees-before-payment'), [
                'student_id' => $dynamicStudent->id,
                'db_conn' => 'dynamic',
                'fees' => [
                    '1st_TUITION FEES' => [
                        'account_name' => 'TUITION FEES',
                        'fee_term' => '1st',
                        'fees' => 5000,
                        'remaining_amount' => 5000,
                        'late_fee' => 0,
                        'discount' => 0,
                    ],
                ],
                'lumsum' => 0,
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'order_id' => 'order_fake_dynamic_8133',
                    'scholar_no' => '8133',
                ]);

            $txnId = $response->json('transaction_id');
            $record = DB::connection('dynamic')
                ->table('student_online_fee_payments')
                ->where('transaction_id', $txnId)
                ->first();
            $this->assertNotNull($record);
            $this->assertEquals($dynamicStudent->id, $record->student_id);
        } finally {
            Config::set('database.connections.mysql.database', '2025_2026');
            DB::purge('mysql');
        }
    }

    /**
     * Test thank-you receipt renders complete student info and payment date from dynamic DB.
     */
    public function test_thank_you_receipt_displays_student_info_and_payment_date()
    {
        $student = DB::connection('dynamic')->table('student_registration')->where('scholar_no', '8133')->first();
        if (!$student) {
            $this->markTestSkipped('Scholar 8133 not present in dynamic database.');
        }

        $txnId = 'txn_rcpt_' . uniqid();
        $payId = 'pay_rcpt_9911';

        DB::connection('dynamic')->table('student_online_fee_payments')->insert([
            'transaction_id' => $txnId,
            'order_id' => 'order_rcpt_9911',
            'student_id' => $student->id,
            'fee_term' => '4th',
            'fee_account' => 'TUITION FEES',
            'fees_due' => 525,
            'allocated_amount' => 525,
            'remaining_amount' => 0,
            'status' => 'paid',
            'payment_date' => '2026-12-01 11:19:36',
            'payment_gateway_transaction_id' => $payId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $challanId = DB::connection('dynamic')->table('feesreceiptchallan')->insertGetId([
            'student_id' => $student->id,
            'name_student' => $student->student_name,
            'str_json' => json_encode(['challan_id' => $txnId]),
            'old_fee_rec_no' => $txnId . '__' . $payId,
        ]);

        Config::set('database.connections.mysql.database', '2026_2027');
        DB::purge('mysql');

        try {
            $response = $this->get(route('thank-you-page', ['txn_id' => $txnId]));
            $response->assertStatus(200)
                ->assertSee('8133')
                ->assertSee('01 Dec 2026')
                ->assertSee('#' . $challanId)
                ->assertSee($payId)
                ->assertDontSee('N/A');
        } finally {
            Config::set('database.connections.mysql.database', '2025_2026');
            DB::purge('mysql');
        }
    }
}
