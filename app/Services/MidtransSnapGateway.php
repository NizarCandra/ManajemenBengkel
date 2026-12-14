<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MidtransSnapGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.client_key'))
            && filled(config('services.midtrans.signature_key'));
    }

    public function isProduction(): bool
    {
        return filter_var(config('services.midtrans.is_production', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function createCheckout(Payment $payment, Invoice $invoice): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Midtrans belum dikonfigurasi.');
        }

        if ($this->isProduction() && ! Str::startsWith((string) config('app.url'), 'https://')) {
            throw new RuntimeException('Pembayaran produksi memerlukan APP_URL HTTPS.');
        }

        $booking = $invoice->booking;
        $customerDetails = [
            'first_name' => substr($booking->customer_display_name, 0, 50),
        ];
        $email = $booking->user?->email ?? $booking->customer_email;
        if (filled($email)) {
            $customerDetails['email'] = $email;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth((string) config('services.midtrans.server_key'), '')
                ->withOptions(['allow_redirects' => false])
                ->timeout(20)
                ->post($this->snapBaseUrl().'/snap/v1/transactions', [
                    'transaction_details' => [
                        'order_id' => $payment->gateway_order_id,
                        'gross_amount' => (int) $payment->amount,
                    ],
                    'customer_details' => $customerDetails,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Tidak dapat terhubung ke Midtrans. Coba kembali beberapa saat lagi.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans gagal membuat checkout (HTTP '.$response->status().').');
        }

        $redirectUrl = $response->json('redirect_url');
        $expectedHost = $this->isProduction() ? 'app.midtrans.com' : 'app.sandbox.midtrans.com';
        $parsedUrl = is_string($redirectUrl) ? parse_url($redirectUrl) : false;
        if (
            ! is_array($parsedUrl)
            || ($parsedUrl['scheme'] ?? null) !== 'https'
            || ($parsedUrl['host'] ?? null) !== $expectedHost
            || ! Str::startsWith($parsedUrl['path'] ?? '', '/snap/v2/vtweb/')
        ) {
            throw new RuntimeException('Midtrans memberikan alamat checkout yang tidak valid.');
        }

        return $redirectUrl;
    }

    public function hasValidNotificationSignature(array $notification): bool
    {
        $signatureKey = config('services.midtrans.signature_key');
        $orderId = $notification['order_id'] ?? null;
        $statusCode = $notification['status_code'] ?? null;
        $grossAmount = $notification['gross_amount'] ?? null;
        $signature = $notification['signature_key'] ?? null;

        if (
            ! filled($signatureKey)
            || ! is_string($orderId)
            || ! is_string($statusCode)
            || ! is_string($grossAmount)
            || ! is_string($signature)
        ) {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$signatureKey);

        return hash_equals($expected, strtolower($signature));
    }

    public function getTransactionStatus(string $orderId): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Midtrans belum dikonfigurasi.');
        }

        try {
            $response = Http::acceptJson()
                ->withBasicAuth((string) config('services.midtrans.server_key'), '')
                ->withOptions(['allow_redirects' => false])
                ->timeout(15)
                ->get($this->apiBaseUrl().'/v2/'.rawurlencode($orderId).'/status');
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Tidak dapat memeriksa status transaksi Midtrans.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans gagal mengonfirmasi status transaksi (HTTP '.$response->status().').');
        }

        $status = $response->json();
        if (! is_array($status)) {
            throw new RuntimeException('Respons status transaksi Midtrans tidak valid.');
        }

        return $status;
    }

    private function snapBaseUrl(): string
    {
        return $this->isProduction()
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    private function apiBaseUrl(): string
    {
        return $this->isProduction()
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }
}
