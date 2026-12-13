<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationRequest;
use App\Models\Donation;
use App\Services\MidtransGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class DonationController extends Controller
{
    public function __construct(private readonly MidtransGateway $midtrans) {}

    public function index(): View
    {
        $donations = Donation::query()->latest('id')->paginate(8);

        return view('welcome', compact('donations'));
    }

    public function create(): View
    {
        return view('donation', ['types' => Donation::TYPES]);
    }

    public function store(StoreDonationRequest $request): JsonResponse
    {
        $donation = Donation::create([
            ...$request->validated(),
            'order_id' => Donation::generateOrderId(),
            'status' => Donation::STATUS_PENDING,
        ]);

        try {
            $snapToken = $this->midtrans->createSnapToken($donation, $donation->order_id);
        } catch (Throwable $exception) {
            report($exception);
            $donation->delete();

            return response()->json([
                'message' => 'Gagal membuat transaksi pembayaran. Silakan coba lagi.',
            ], 502);
        }

        $donation->update(['snap_token' => $snapToken]);

        return response()->json(['snap_token' => $snapToken]);
    }

    public function refreshSnapToken(Donation $donation): JsonResponse
    {
        if (! $donation->isPending()) {
            return response()->json([
                'message' => 'Donasi ini tidak lagi menunggu pembayaran.',
            ], 422);
        }

        $orderId = $donation->order_id ?: Donation::generateOrderId();

        try {
            $snapToken = $this->midtrans->createSnapToken($donation, $orderId);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Gagal membuat ulang token pembayaran. Silakan coba lagi.',
            ], 502);
        }

        $donation->update([
            'order_id' => $orderId,
            'snap_token' => $snapToken,
        ]);

        return response()->json(['snap_token' => $snapToken]);
    }

    public function notification(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if (! $this->midtrans->hasValidSignature($payload)) {
            return response()->json(['message' => 'Signature notifikasi tidak valid.'], 403);
        }

        $donation = Donation::query()
            ->where('order_id', (string) ($payload['order_id'] ?? ''))
            ->first();

        if (! $donation) {
            return response()->json(['message' => 'Donasi tidak ditemukan.'], 404);
        }

        if ((int) $donation->amount !== (int) ($payload['gross_amount'] ?? 0)) {
            return response()->json(['message' => 'Nominal notifikasi tidak cocok.'], 422);
        }

        $status = $this->resolveStatus($payload, $donation->status);

        if ($status !== $donation->status) {
            $donation->markStatus($status);
        }

        return response()->json(['message' => 'OK']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveStatus(array $payload, string $currentStatus): string
    {
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        $resolved = match ($transactionStatus) {
            'capture' => match ($fraudStatus) {
                'challenge' => Donation::STATUS_PENDING,
                'deny' => Donation::STATUS_FAILED,
                default => Donation::STATUS_SUCCESS,
            },
            'settlement' => Donation::STATUS_SUCCESS,
            'pending' => Donation::STATUS_PENDING,
            'deny', 'cancel' => Donation::STATUS_FAILED,
            'expire' => Donation::STATUS_EXPIRED,
            default => $currentStatus,
        };

        // Notifikasi yang datang terlambat tidak boleh menurunkan status yang sudah sukses.
        if ($currentStatus === Donation::STATUS_SUCCESS) {
            return Donation::STATUS_SUCCESS;
        }

        return $resolved;
    }
}
