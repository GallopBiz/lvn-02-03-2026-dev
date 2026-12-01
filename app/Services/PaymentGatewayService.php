<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PaymentGatewayService
{
    protected const RAZORPAY_API_BASE = 'https://api.razorpay.com/v1';

    /**
     * Get decrypted setting value from database or fallback to config.
     */
    public function getSetting(string $gateway, string $keyName, $default = null)
    {
        $connections = ['dynamic', 'mysql'];
        foreach ($connections as $conn) {
            try {
                if (Schema::connection($conn)->hasTable('payment_gateway_settings')) {
                    $record = DB::connection($conn)
                        ->table('payment_gateway_settings')
                        ->where('gateway', $gateway)
                        ->where('key_name', $keyName)
                        ->first();

                    if ($record && $record->key_value !== null && $record->key_value !== '') {
                        if ($record->is_secret) {
                            try {
                                return Crypt::decryptString($record->key_value);
                            } catch (\Throwable $e) {
                                Log::warning("Failed to decrypt {$gateway}.{$keyName} from database ({$conn}). Falling back to config.", [
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        } else {
                            return $record->key_value;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignore connection error and try next
            }
        }

        // Fallback to Laravel configuration (config/services.php)
        $configKey = "services.{$gateway}.{$keyName}";
        if ($gateway === 'razorpay' && $keyName === 'key_id') {
            $configKey = 'services.razorpay.key';
        } elseif ($gateway === 'razorpay' && $keyName === 'key_secret') {
            $configKey = 'services.razorpay.secret';
        } elseif ($gateway === 'razorpay' && $keyName === 'is_enabled') {
            $configKey = 'services.razorpay.enabled';
        }

        return Config::get($configKey, $default);
    }

    /**
     * Store or update setting in database with encryption for secrets.
     */
    public function setSetting(string $gateway, string $keyName, ?string $value, bool $isSecret = true): void
    {
        $storedValue = null;
        if ($value !== null && $value !== '') {
            $storedValue = $isSecret ? Crypt::encryptString($value) : $value;
        }

        $now = now();
        $connections = ['dynamic', 'mysql'];
        foreach ($connections as $conn) {
            try {
                if (Schema::connection($conn)->hasTable('payment_gateway_settings')) {
                    DB::connection($conn)
                        ->table('payment_gateway_settings')
                        ->updateOrInsert(
                            ['gateway' => $gateway, 'key_name' => $keyName],
                            [
                                'key_value' => $storedValue,
                                'is_secret' => $isSecret,
                                'updated_at' => $now,
                                'created_at' => $now,
                            ]
                        );
                }
            } catch (\Throwable $e) {
                Log::debug("PaymentGatewayService: could not save setting to {$conn}", ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Remove a setting from database.
     */
    public function removeSetting(string $gateway, string $keyName): void
    {
        $connections = ['dynamic', 'mysql'];
        foreach ($connections as $conn) {
            try {
                if (Schema::connection($conn)->hasTable('payment_gateway_settings')) {
                    DB::connection($conn)
                        ->table('payment_gateway_settings')
                        ->where('gateway', $gateway)
                        ->where('key_name', $keyName)
                        ->delete();
                }
            } catch (\Throwable $e) {
                // Ignore
            }
        }
    }

    /* -------------------------------------------------------------------------- */
    /* Razorpay Getters & Mode Switching                                          */
    /* -------------------------------------------------------------------------- */

    /**
     * Get current Razorpay mode ('live' or 'test').
     */
    public function getRazorpayMode(): string
    {
        $mode = (string) $this->getSetting('razorpay', 'mode', Config::get('services.razorpay.mode', 'live'));
        return in_array(strtolower($mode), ['test', 'sandbox']) ? 'test' : 'live';
    }

    public function isRazorpayTestMode(): bool
    {
        return $this->getRazorpayMode() === 'test';
    }

    /* Live Credentials Getters */
    public function getLiveKeyId(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'live_key_id',
            $this->getSetting('razorpay', 'key_id', Config::get('services.razorpay.live.key', Config::get('services.razorpay.key', '')))
        );
    }

    public function getLiveKeySecret(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'live_key_secret',
            $this->getSetting('razorpay', 'key_secret', Config::get('services.razorpay.live.secret', Config::get('services.razorpay.secret', '')))
        );
    }

    public function getLiveWebhookSecret(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'live_webhook_secret',
            $this->getSetting('razorpay', 'webhook_secret', Config::get('services.razorpay.live.webhook_secret', Config::get('services.razorpay.webhook_secret', '')))
        );
    }

    /* Test Credentials Getters */
    public function getTestKeyId(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'test_key_id',
            Config::get('services.razorpay.test.key', '')
        );
    }

    public function getTestKeySecret(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'test_key_secret',
            Config::get('services.razorpay.test.secret', '')
        );
    }

    public function getTestWebhookSecret(): string
    {
        return (string) $this->getSetting(
            'razorpay',
            'test_webhook_secret',
            Config::get('services.razorpay.test.webhook_secret', '')
        );
    }

    /* Active Mode Credentials (Dynamically selects Live or Test) */
    public function getRazorpayKeyId(): string
    {
        return $this->isRazorpayTestMode() ? $this->getTestKeyId() : $this->getLiveKeyId();
    }

    public function getRazorpayKeySecret(): string
    {
        return $this->isRazorpayTestMode() ? $this->getTestKeySecret() : $this->getLiveKeySecret();
    }

    public function getRazorpayWebhookSecret(): string
    {
        return $this->isRazorpayTestMode() ? $this->getTestWebhookSecret() : $this->getLiveWebhookSecret();
    }

    public function isRazorpayEnabled(): bool
    {
        $enabled = $this->getSetting('razorpay', 'is_enabled', Config::get('services.razorpay.enabled', true));
        return filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
    }

    /* -------------------------------------------------------------------------- */
    /* Razorpay API Operations (Server-Side)                                     */
    /* -------------------------------------------------------------------------- */

    /**
     * Create a Razorpay Order from Laravel backend.
     *
     * @param float $amountInRupees Amount in INR (will be converted to paise)
     * @param string $receiptId Unique receipt or transaction ID
     * @param array $notes Metadata notes (scholar_no, student_id, etc.)
     * @return array Order data including order_id and amount
     * @throws \RuntimeException
     */
    public function createRazorpayOrder(float $amountInRupees, string $receiptId, array $notes = []): array
    {
        if (!$this->isRazorpayEnabled()) {
            throw new \RuntimeException('Online fee payment via Razorpay is currently disabled by administration.');
        }

        $keyId = $this->getRazorpayKeyId();
        $keySecret = $this->getRazorpayKeySecret();

        if (empty($keyId) || empty($keySecret)) {
            throw new \RuntimeException('Razorpay payment gateway credentials are not configured on the server.');
        }

        $amountInPaise = (int) round($amountInRupees * 100);
        if ($amountInPaise <= 0) {
            throw new \InvalidArgumentException('Order amount must be greater than zero.');
        }

        $payload = [
            'amount' => $amountInPaise,
            'currency' => 'INR',
            'receipt' => substr($receiptId, 0, 40),
            'notes' => array_map(fn($v) => (string) $v, $notes),
            'payment_capture' => 1,
        ];

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(15)
                ->post(self::RAZORPAY_API_BASE . '/orders', $payload);

            if ($response->successful()) {
                $orderData = $response->json();
                return [
                    'success' => true,
                    'order_id' => $orderData['id'],
                    'amount' => $orderData['amount'],
                    'currency' => $orderData['currency'] ?? 'INR',
                    'receipt' => $orderData['receipt'] ?? $receiptId,
                ];
            }

            $errorMsg = $response->json('error.description') ?? $response->body();
            Log::error('Razorpay order creation failed', [
                'status' => $response->status(),
                'error' => $errorMsg,
                'receipt' => $receiptId,
            ]);

            throw new \RuntimeException("Razorpay order creation failed: {$errorMsg}");
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException) {
                throw $e;
            }
            Log::error('Razorpay order creation exception', ['exception' => $e->getMessage()]);
            throw new \RuntimeException("Payment gateway service unavailable: {$e->getMessage()}");
        }
    }

    /**
     * Verify Razorpay Payment Signature using HMAC-SHA256.
     * Formula: hash_hmac('sha256', order_id + "|" + payment_id, secret)
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $keySecret = $this->getRazorpayKeySecret();
        if (empty($keySecret) || empty($orderId) || empty($paymentId) || empty($signature)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', "{$orderId}|{$paymentId}", $keySecret);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Verify Webhook Signature using HMAC-SHA256.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature, ?string $webhookSecret = null): bool
    {
        $secret = $webhookSecret ?: $this->getRazorpayWebhookSecret();
        if (empty($secret) || empty($rawPayload) || empty($signature)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $secret);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Fetch payment details from Razorpay API.
     */
    public function fetchPaymentDetails(string $paymentId): ?array
    {
        $keyId = $this->getRazorpayKeyId();
        $keySecret = $this->getRazorpayKeySecret();

        if (empty($keyId) || empty($keySecret) || empty($paymentId)) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(15)
                ->get(self::RAZORPAY_API_BASE . "/payments/{$paymentId}");

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('Razorpay payment fetch failed', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        } catch (\Throwable $e) {
            Log::error('Razorpay payment fetch exception', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Fetch payment attempts for a Razorpay Order from Razorpay API.
     */
    public function fetchOrderPayments(string $orderId): ?array
    {
        $keyId = $this->getRazorpayKeyId();
        $keySecret = $this->getRazorpayKeySecret();

        if (empty($keyId) || empty($keySecret) || empty($orderId)) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(15)
                ->get(self::RAZORPAY_API_BASE . "/orders/{$orderId}/payments");

            if ($response->successful()) {
                return $response->json('items') ?? [];
            }

            Log::warning('Razorpay order payments fetch failed', [
                'order_id' => $orderId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        } catch (\Throwable $e) {
            Log::error('Razorpay order payments fetch exception', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Capture payment via Razorpay API.
     */
    public function capturePayment(string $paymentId, int $amountInPaise, string $currency = 'INR'): ?array
    {
        $keyId = $this->getRazorpayKeyId();
        $keySecret = $this->getRazorpayKeySecret();

        if (empty($keyId) || empty($keySecret) || empty($paymentId)) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(15)
                ->post(self::RAZORPAY_API_BASE . "/payments/{$paymentId}/capture", [
                    'amount' => $amountInPaise,
                    'currency' => $currency,
                ]);

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('Razorpay payment capture failed', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        } catch (\Throwable $e) {
            Log::error('Razorpay payment capture exception', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /* -------------------------------------------------------------------------- */
    /* UI Security & Masking Helpers                                              */
    /* -------------------------------------------------------------------------- */

    /**
     * Mask a sensitive secret for admin UI display.
     */
    public function maskSecret(?string $secret, int $visibleStart = 0, int $visibleEnd = 4): string
    {
        if (empty($secret)) {
            return '';
        }

        $len = strlen($secret);
        if ($len <= 4) {
            return '••••••••';
        }

        if ($visibleStart > 0 && $visibleEnd > 0 && $len > ($visibleStart + $visibleEnd)) {
            return substr($secret, 0, $visibleStart) . '••••••••' . substr($secret, -$visibleEnd);
        }

        return '••••••••••••••••';
    }
}
