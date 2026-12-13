<?php

namespace App\Models;

use Database\Factories\DonationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Donation extends Model
{
    /** @use HasFactory<DonationFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    /**
     * @var array<string, string>
     */
    public const TYPES = [
        'medis_kesehatan' => 'Medis & Kesehatan',
        'kemanusiaan' => 'Kemanusiaan',
        'bencana_alam' => 'Bencana Alam',
        'rumah_ibadah' => 'Rumah Ibadah',
        'beasiswa_pendidikan' => 'Beasiswa & Pendidikan',
        'sarana_infrastruktur' => 'Sarana & Infrastruktur',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'donor_name',
        'donor_email',
        'donation_type',
        'amount',
        'note',
        'status',
        'snap_token',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public static function generateOrderId(): string
    {
        return 'DON-'.Str::ulid();
    }

    public function markStatus(string $status): void
    {
        $this->update(['status' => $status]);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->donation_type] ?? Str::headline((string) $this->donation_type);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'Sukses',
            self::STATUS_PENDING => 'Menunggu Pembayaran',
            self::STATUS_FAILED => 'Gagal',
            self::STATUS_EXPIRED => 'Kedaluwarsa',
            default => Str::headline((string) $this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'bg-success',
            self::STATUS_PENDING => 'bg-warning text-dark',
            self::STATUS_FAILED => 'bg-danger',
            self::STATUS_EXPIRED => 'bg-secondary',
            default => 'bg-light text-dark',
        };
    }
}
