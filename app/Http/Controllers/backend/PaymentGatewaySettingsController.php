<?php

namespace App\Http\Controllers\backend;

use App\Http\Controllers\Controller;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentGatewaySettingsController extends Controller
{
    protected PaymentGatewayService $gatewayService;

    public function __construct(PaymentGatewayService $gatewayService)
    {
        $this->gatewayService = $gatewayService;

        // Ensure dynamic connection uses selected year/session
        if (isset($_COOKIE['selectedYear'])) {
            $dbName = $_COOKIE['selectedYear'];
            $dynamicConfig = Config::get('database.connections.dynamic');
            $dynamicConfig['database'] = $dbName;
            Config::set('database.connections.dynamic', $dynamicConfig);
            DB::reconnect('dynamic');
        }
    }

    /**
     * Display the payment gateway settings management page.
     */
    public function index()
    {
        $activeMode = $this->gatewayService->getRazorpayMode();
        $isTestMode = $this->gatewayService->isRazorpayTestMode();
        $isRazorpayEnabled = $this->gatewayService->isRazorpayEnabled();

        // Active key ID being used right now by the application
        $activeKeyId = $this->gatewayService->getRazorpayKeyId();

        // Live credentials
        $liveKeyId = $this->gatewayService->getLiveKeyId();
        $liveSecret = $this->gatewayService->getLiveKeySecret();
        $liveWebhook = $this->gatewayService->getLiveWebhookSecret();

        // Test credentials
        $testKeyId = $this->gatewayService->getTestKeyId();
        $testSecret = $this->gatewayService->getTestKeySecret();
        $testWebhook = $this->gatewayService->getTestWebhookSecret();

        // Webhook URL to display for administrator setup in Razorpay Dashboard
        $webhookUrl = url('/razorpay/webhook');

        return view('backend.settings.payment_gateway', [
            'activeMode' => $activeMode,
            'isTestMode' => $isTestMode,
            'isRazorpayEnabled' => $isRazorpayEnabled,
            'activeKeyId' => $activeKeyId,

            // Live
            'liveKeyId' => $liveKeyId,
            'hasLiveSecret' => !empty($liveSecret),
            'hasLiveWebhookSecret' => !empty($liveWebhook),

            // Test
            'testKeyId' => $testKeyId,
            'hasTestSecret' => !empty($testSecret),
            'hasTestWebhookSecret' => !empty($testWebhook),

            'webhookUrl' => $webhookUrl,
        ]);
    }

    /**
     * Update Razorpay settings securely.
     */
    public function updateRazorpay(Request $request)
    {
        $validated = $request->validate([
            'razorpay_mode' => 'required|in:live,test',
            'is_razorpay_enabled' => 'nullable|in:0,1',

            // Live Credentials
            'live_key_id' => 'nullable|string|max:100',
            'live_key_secret' => 'nullable|string|max:255',
            'live_webhook_secret' => 'nullable|string|max:255',
            'clear_live_secret' => 'nullable|in:1',
            'clear_live_webhook_secret' => 'nullable|in:1',

            // Test Credentials
            'test_key_id' => 'nullable|string|max:100',
            'test_key_secret' => 'nullable|string|max:255',
            'test_webhook_secret' => 'nullable|string|max:255',
            'clear_test_secret' => 'nullable|in:1',
            'clear_test_webhook_secret' => 'nullable|in:1',
        ]);

        try {
            // Update Mode (live or test)
            $mode = $validated['razorpay_mode'];
            $this->gatewayService->setSetting('razorpay', 'mode', $mode, false);

            // Update Master Enabled Flag
            $isEnabled = $request->has('is_razorpay_enabled') && $request->input('is_razorpay_enabled') == 1 ? '1' : '0';
            $this->gatewayService->setSetting('razorpay', 'is_enabled', $isEnabled, false);

            // --- Update Live Credentials ---
            if ($request->has('live_key_id')) {
                $this->gatewayService->setSetting('razorpay', 'live_key_id', trim($request->input('live_key_id')), false);
                $this->gatewayService->setSetting('razorpay', 'key_id', trim($request->input('live_key_id')), false);
            }

            if (!empty($validated['clear_live_secret'])) {
                $this->gatewayService->removeSetting('razorpay', 'live_key_secret');
                $this->gatewayService->removeSetting('razorpay', 'key_secret');
            } elseif (!empty($validated['live_key_secret'])) {
                $this->gatewayService->setSetting('razorpay', 'live_key_secret', trim($validated['live_key_secret']), true);
                $this->gatewayService->setSetting('razorpay', 'key_secret', trim($validated['live_key_secret']), true);
            }

            if (!empty($validated['clear_live_webhook_secret'])) {
                $this->gatewayService->removeSetting('razorpay', 'live_webhook_secret');
                $this->gatewayService->removeSetting('razorpay', 'webhook_secret');
            } elseif (!empty($validated['live_webhook_secret'])) {
                $this->gatewayService->setSetting('razorpay', 'live_webhook_secret', trim($validated['live_webhook_secret']), true);
                $this->gatewayService->setSetting('razorpay', 'webhook_secret', trim($validated['live_webhook_secret']), true);
            }

            // --- Update Test Credentials ---
            if ($request->has('test_key_id')) {
                $this->gatewayService->setSetting('razorpay', 'test_key_id', trim($request->input('test_key_id')), false);
            }

            if (!empty($validated['clear_test_secret'])) {
                $this->gatewayService->removeSetting('razorpay', 'test_key_secret');
            } elseif (!empty($validated['test_key_secret'])) {
                $this->gatewayService->setSetting('razorpay', 'test_key_secret', trim($validated['test_key_secret']), true);
            }

            if (!empty($validated['clear_test_webhook_secret'])) {
                $this->gatewayService->removeSetting('razorpay', 'test_webhook_secret');
            } elseif (!empty($validated['test_webhook_secret'])) {
                $this->gatewayService->setSetting('razorpay', 'test_webhook_secret', trim($validated['test_webhook_secret']), true);
            }

            $modeLabel = ($mode === 'test') ? 'TEST / SANDBOX MODE' : 'LIVE / PRODUCTION MODE';
            return redirect()->route('payment-gateway-settings')
                ->with('success', "Razorpay settings updated successfully. Switched to {$modeLabel}.");
        } catch (\Throwable $e) {
            Log::error('Error saving Razorpay settings', ['error' => $e->getMessage()]);
            return redirect()->route('payment-gateway-settings')
                ->with('error', 'Failed to save Razorpay settings: ' . $e->getMessage());
        }
    }
}
