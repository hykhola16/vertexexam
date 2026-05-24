<?php

namespace App\Services\Payments;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CashfreeService
{
    protected const API_VERSION = '2023-08-01';

    public function enabled(): bool
    {
        return (bool) config('services.cashfree.enabled');
    }

    public function configured(): bool
    {
        return $this->enabled()
            && filled(config('services.cashfree.app_id'))
            && filled(config('services.cashfree.secret_key'));
    }

    public function checkoutMode(): string
    {
        return $this->isLive() ? 'production' : 'sandbox';
    }

    public function createOrder(PaymentOrder $paymentOrder, User $user, string $returnUrl, string $notifyUrl): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not fully configured yet.');
        }

        $phone = $this->normalizePhone($user->phone, $user->phone_country_code);
        if (! $phone) {
            throw new RuntimeException('Student phone number missing hai. Payment start karne se pehle profile me valid phone number save karein.');
        }

        $payload = [
            'order_id' => $paymentOrder->order_id,
            'order_amount' => (float) $paymentOrder->amount,
            'order_currency' => $paymentOrder->currency,
            'customer_details' => [
                'customer_id' => 'vertex-user-'.$user->id,
                'customer_name' => $user->name ?: 'Vertex Student',
                'customer_email' => $user->email,
                'customer_phone' => $phone,
            ],
            'order_meta' => [
                'return_url' => $returnUrl,
                'notify_url' => $notifyUrl,
            ],
            'order_note' => Str::limit($paymentOrder->purchaseSubjectName().' purchase', 180, ''),
            'order_tags' => [
                'user_id' => (string) $user->id,
                'purchase_type' => (string) $paymentOrder->purchase_type,
                'pricing_plan_id' => (string) $paymentOrder->pricing_plan_id,
                'ai_coin_pack_id' => (string) $paymentOrder->ai_coin_pack_id,
            ],
            'order_expiry_time' => now()->addMinutes(30)->toIso8601String(),
        ];

        $response = Http::withHeaders($this->headers($paymentOrder->order_id))
            ->post($this->baseUrl().'/orders', $payload);

        if ($response->failed()) {
            throw new RuntimeException('Cashfree create order failed: '.$response->body());
        }

        return $response->json();
    }

    public function fetchOrder(string $orderId): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not fully configured yet.');
        }

        $response = Http::withHeaders($this->headers($orderId))
            ->get($this->baseUrl().'/orders/'.$orderId);

        if ($response->failed()) {
            throw new RuntimeException('Cashfree fetch order failed: '.$response->body());
        }

        return $response->json();
    }

    public function verifyWebhookSignature(string $rawBody, ?string $timestamp, ?string $signature): bool
    {
        $secret = (string) (config('services.cashfree.webhook_secret') ?: config('services.cashfree.secret_key'));
        if ($secret === '' || $timestamp === null || $signature === null) {
            return false;
        }

        $computed = base64_encode(hash_hmac('sha256', $timestamp.$rawBody, $secret, true));

        return hash_equals($computed, $signature);
    }

    protected function headers(string $requestId): array
    {
        return [
            'x-api-version' => self::API_VERSION,
            'x-client-id' => (string) config('services.cashfree.app_id'),
            'x-client-secret' => (string) config('services.cashfree.secret_key'),
            'x-request-id' => $requestId,
        ];
    }

    protected function baseUrl(): string
    {
        return $this->isLive()
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    protected function isLive(): bool
    {
        return config('services.cashfree.environment') === 'live';
    }

    protected function normalizePhone(?string $phone, ?string $countryCode = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $countryDigits = preg_replace('/\D+/', '', (string) $countryCode);

        if (! $digits) {
            return null;
        }

        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, -10);
        }

        if ($countryDigits === '91' && strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) >= 10 ? $digits : null;
    }
}
