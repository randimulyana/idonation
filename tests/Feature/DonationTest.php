<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Services\MidtransGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class DonationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => 'test-server-key']);
    }

    public function test_homepage_lists_donations(): void
    {
        Donation::factory()->create(['donor_name' => 'Budi Santoso']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Donasi Terbaru');
    }

    public function test_donation_form_can_be_rendered(): void
    {
        $this->get('/donation')
            ->assertOk()
            ->assertSee('Formulir Donasi')
            ->assertSee('Kemanusiaan');
    }

    public function test_store_requires_valid_data(): void
    {
        $this->postJson('/api/donation', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'donor_name',
                'donor_email',
                'donation_type',
                'amount',
            ]);
    }

    public function test_store_rejects_invalid_amount_and_type(): void
    {
        $this->postJson('/api/donation', [
            'donor_name' => 'Siti Aminah',
            'donor_email' => 'siti@example.com',
            'donation_type' => 'tidak_ada',
            'amount' => 500,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['donation_type', 'amount']);
    }

    public function test_store_creates_donation_and_returns_snap_token(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andReturn('snap-token-123');
        });

        $this->postJson('/api/donation', [
            'donor_name' => 'Siti Aminah',
            'donor_email' => 'siti@example.com',
            'donation_type' => 'kemanusiaan',
            'amount' => 50000,
            'note' => 'Semoga bermanfaat',
        ])
            ->assertOk()
            ->assertJson(['snap_token' => 'snap-token-123']);

        $this->assertDatabaseHas('donations', [
            'donor_email' => 'siti@example.com',
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
            'snap_token' => 'snap-token-123',
        ]);

        $this->assertStringStartsWith('DON-', Donation::first()->order_id);
    }

    public function test_store_removes_donation_when_gateway_fails(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andThrow(new RuntimeException('Midtrans is down'));
        });

        $this->postJson('/api/donation', [
            'donor_name' => 'Siti Aminah',
            'donor_email' => 'siti@example.com',
            'donation_type' => 'kemanusiaan',
            'amount' => 50000,
        ])
            ->assertStatus(502)
            ->assertJson(['message' => 'Gagal membuat transaksi pembayaran. Silakan coba lagi.']);

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_refresh_snap_token_updates_pending_donation(): void
    {
        $donation = Donation::factory()->create([
            'status' => Donation::STATUS_PENDING,
            'snap_token' => 'old-token',
        ]);

        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andReturn('new-token');
        });

        $this->postJson("/api/donation/{$donation->id}/snap-token")
            ->assertOk()
            ->assertJson(['snap_token' => 'new-token']);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'order_id' => $donation->order_id,
            'snap_token' => 'new-token',
        ]);
    }

    public function test_refresh_snap_token_rejects_non_pending_donation(): void
    {
        $donation = Donation::factory()->create([
            'status' => Donation::STATUS_SUCCESS,
            'snap_token' => 'old-token',
        ]);

        $this->postJson("/api/donation/{$donation->id}/snap-token")
            ->assertStatus(422)
            ->assertJson(['message' => 'Donasi ini tidak lagi menunggu pembayaran.']);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'snap_token' => 'old-token',
        ]);
    }

    public function test_notification_rejects_invalid_signature(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ]);

        $payload = $this->signedPayload($donation->order_id, '50000.00');
        $payload['signature_key'] = 'invalid-signature';

        $this->postJson('/api/midtrans/notification', $payload)
            ->assertForbidden();

        $this->assertSame(Donation::STATUS_PENDING, $donation->fresh()->status);
    }

    public function test_notification_marks_settlement_as_success(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->postJson('/api/midtrans/notification', $this->signedPayload(
            $donation->order_id,
            '50000.00',
            ['transaction_status' => 'settlement'],
        ))->assertOk();

        $this->assertSame(Donation::STATUS_SUCCESS, $donation->fresh()->status);
    }

    public function test_notification_marks_deny_as_failed(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->postJson('/api/midtrans/notification', $this->signedPayload(
            $donation->order_id,
            '50000.00',
            ['transaction_status' => 'deny'],
        ))->assertOk();

        $this->assertSame(Donation::STATUS_FAILED, $donation->fresh()->status);
    }

    public function test_notification_keeps_challenged_capture_pending(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->postJson('/api/midtrans/notification', $this->signedPayload(
            $donation->order_id,
            '50000.00',
            ['transaction_status' => 'capture', 'fraud_status' => 'challenge'],
        ))->assertOk();

        $this->assertSame(Donation::STATUS_PENDING, $donation->fresh()->status);
    }

    public function test_notification_does_not_downgrade_successful_donation(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_SUCCESS,
        ]);

        $this->postJson('/api/midtrans/notification', $this->signedPayload(
            $donation->order_id,
            '50000.00',
            ['transaction_status' => 'pending'],
        ))->assertOk();

        $this->assertSame(Donation::STATUS_SUCCESS, $donation->fresh()->status);
    }

    public function test_notification_rejects_amount_mismatch(): void
    {
        $donation = Donation::factory()->create([
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->postJson('/api/midtrans/notification', $this->signedPayload(
            $donation->order_id,
            '99999.00',
        ))->assertStatus(422);

        $this->assertSame(Donation::STATUS_PENDING, $donation->fresh()->status);
    }

    public function test_notification_returns_not_found_for_unknown_order(): void
    {
        $this->postJson('/api/midtrans/notification', $this->signedPayload('999999', '50000.00'))
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function signedPayload(string $orderId, string $grossAmount, array $overrides = []): array
    {
        $payload = array_merge([
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'tx-123',
            'payment_type' => 'bank_transfer',
        ], $overrides);

        $payload['signature_key'] = hash('sha512',
            $payload['order_id'].
            $payload['status_code'].
            $payload['gross_amount'].
            config('services.midtrans.server_key')
        );

        return $payload;
    }
}
