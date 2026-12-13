<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransGateway
{
    public function __construct()
    {
        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = (bool) config('services.midtrans.is_sanitized');
        Config::$is3ds = (bool) config('services.midtrans.is_3ds');
    }

    /**
     * Create a Midtrans Snap token for the given donation.
     */
    public function createSnapToken(Donation $donation, string $orderId): string
    {
        return Snap::getSnapToken($this->snapPayload($donation, $orderId));
    }

    /**
     * Verify the signature key included in a Midtrans notification.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hasValidSignature(array $payload): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($serverKey === '' || $signature === '') {
            return false;
        }

        $expected = hash('sha512',
            (string) ($payload['order_id'] ?? '').
            (string) ($payload['status_code'] ?? '').
            (string) ($payload['gross_amount'] ?? '').
            $serverKey
        );

        return hash_equals($expected, $signature);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapPayload(Donation $donation, string $orderId): array
    {
        [$firstName, $lastName] = $this->splitName($donation->donor_name);

        return [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $donation->amount,
            ],
            'customer_details' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $donation->donor_email,
            ],
            'item_details' => [
                [
                    'id' => $donation->donation_type,
                    'price' => (int) $donation->amount,
                    'quantity' => 1,
                    'name' => $donation->typeLabel(),
                ],
            ],
        ];
    }

    /**
     * Split the donor name into first and last name, capped at 30 characters
     * because BCA Virtual Account rejects longer customer names.
     *
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        $firstName = Str::limit($parts[0] ?? '', 30, '');
        $lastName = Str::limit($parts[1] ?? '', 30, '');

        return [$firstName, $lastName];
    }
}
