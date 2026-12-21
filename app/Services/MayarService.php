<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MayarService
{
    public function isConfigured(): bool
    {
        return trim((string) config('services.mayar.api_key', '')) !== '';
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.mayar.sandbox', true);
    }

    public function baseUrl(): string
    {
        $override = trim((string) config('services.mayar.base_url', ''));
        if ($override !== '') {
            return rtrim($override, '/');
        }

        return $this->isSandbox() ? 'https://api.mayar.io' : 'https://api.mayar.id';
    }

    /**
     * Create a Mayar hosted payment link (supports QRIS, VA, and e-wallet).
     *
     * @return array{id: string, transaction_id: string, link: string, expires_at: Carbon, raw: array<string, mixed>}
     */
    public function createPaymentLink(Invoice $invoice, User $payer, string $redirectUrl): array
    {
        $apiKey = trim((string) config('services.mayar.api_key', ''));
        if ($apiKey === '') {
            throw new RuntimeException('MAYAR_API_KEY belum dikonfigurasi.');
        }

        $expiresAt = now()->addHours(24);

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(15)
            ->post($this->baseUrl().'/hl/v1/payment/create', [
                'name' => $payer->name,
                'email' => $payer->email,
                'amount' => (int) $invoice->amount,
                'mobile' => $this->normalizeMobile($payer->phone),
                'redirectUrl' => $redirectUrl,
                'description' => 'Pembayaran Tagihan RumahIjo '.$invoice->number,
                'expiredAt' => $expiresAt->copy()->utc()->toIso8601String(),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal membuat tautan pembayaran Mayar (HTTP '.$response->status().').');
        }

        $payload = $response->json();
        $data = is_array($payload) ? ($payload['data'] ?? null) : null;
        $link = is_array($data) ? trim((string) ($data['link'] ?? '')) : '';
        $id = is_array($data) ? trim((string) ($data['id'] ?? '')) : '';
        $transactionId = is_array($data)
            ? trim((string) ($data['transactionId'] ?? $data['transaction_id'] ?? $id))
            : '';

        if ($link === '' || $transactionId === '') {
            throw new RuntimeException('Respons Mayar tidak memuat tautan atau ID transaksi yang valid.');
        }

        return [
            'id' => $id !== '' ? $id : $transactionId,
            'transaction_id' => $transactionId,
            'link' => $link,
            'expires_at' => $expiresAt,
            'raw' => is_array($payload) ? $payload : [],
        ];
    }

    /**
     * Create a dynamic QRIS image directly via Mayar QR API.
     *
     * @return array{url: string, amount: int}
     */
    public function createDynamicQr(int $amount): array
    {
        $apiKey = trim((string) config('services.mayar.api_key', ''));
        if ($apiKey === '') {
            throw new RuntimeException('MAYAR_API_KEY belum dikonfigurasi.');
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(15)
            ->post($this->baseUrl().'/hl/v1/qrcode/create', [
                'amount' => $amount,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal membuat QRIS dinamis Mayar (HTTP '.$response->status().').');
        }

        $url = trim((string) data_get($response->json(), 'data.url', ''));
        if ($url === '') {
            throw new RuntimeException('Respons QRIS Mayar tidak memuat URL gambar.');
        }

        return [
            'url' => $url,
            'amount' => (int) data_get($response->json(), 'data.amount', $amount),
        ];
    }

    /**
     * Find an active pending Mayar checkout payment for the invoice or create a new one.
     */
    public function initiateInvoiceCheckout(Invoice $invoice, User $payer, string $redirectUrl): Payment
    {
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => 'Payment gateway Mayar belum dikonfigurasi. Isi MAYAR_API_KEY di file .env terlebih dahulu.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $payer, $redirectUrl): Payment {
            $item = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($item->status, ['paid', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'Tagihan ini sudah lunas atau dibatalkan.',
                ]);
            }

            $existingMayar = Payment::query()
                ->where('gateway', 'mayar')
                ->where('status', 'pending')
                ->where(fn ($q) => $q->where('invoice_id', $item->id)->orWhereHas('invoices', fn ($iq) => $iq->whereKey($item->id)))
                ->latest('id')
                ->first();

            if ($existingMayar && $existingMayar->snap_token && ($existingMayar->expires_at === null || $existingMayar->expires_at->isFuture())) {
                return $existingMayar;
            }

            if ($item->hasPendingPayment()) {
                throw ValidationException::withMessages([
                    'payment' => 'Tagihan ini masih memiliki pembayaran yang sedang menunggu verifikasi.',
                ]);
            }

            $result = $this->createPaymentLink($item, $payer, $redirectUrl);

            $payment = Payment::create([
                'invoice_id' => $item->id,
                'gateway' => 'mayar',
                'order_id' => 'MYR-'.Str::uuid(),
                'snap_token' => $result['link'],
                'gross_amount' => (int) $item->amount,
                'payment_type' => 'mayar_qris',
                'transaction_id' => $result['transaction_id'],
                'transaction_status' => 'unpaid',
                'status' => 'pending',
                'expires_at' => $result['expires_at'],
                'submitted_at' => now(),
                'raw_notification' => $result['raw'],
            ]);

            $payment->invoices()->attach($item->id, ['amount' => (int) $item->amount]);

            PortalActivity::audit($payer->id, 'payment.mayar_initiated', 'payment', $payment->id, ['gateway', 'transaction_id', 'status']);

            return $payment;
        });
    }

    /**
     * Verify incoming Mayar webhook token using constant-time comparison.
     */
    public function verifyWebhookToken(Request $request): bool
    {
        $expected = trim((string) config('services.mayar.webhook_token', ''));
        if ($expected === '') {
            return false;
        }

        $candidates = [
            $request->header('x-callback-token'),
            $request->header('x-mayar-token'),
            $request->header('x-webhook-token'),
            $request->bearerToken(),
            $request->input('token'),
            $request->input('callbackToken'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && hash_equals($expected, trim($candidate))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeMobile(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?: '';
        if ($digits === '') {
            return '081234567890';
        }
        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }
}
