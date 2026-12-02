<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $request_reference
 * @property int $ticket_purchase_id
 * @property string $amount
 * @property string $status
 * @property Carbon|null $payment_date
 * @property string|null $payment_reference
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['request_reference', 'ticket_purchase_id', 'amount', 'status', 'payment_date', 'payment_reference'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_PAID = 'paid';

    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            $payment->request_reference ??= self::newRequestReference();
        });
    }

    /**
     * Build a unique, human-readable reference to send to the payment provider.
     */
    public static function newRequestReference(): string
    {
        do {
            $reference = 'EP'.now()->format('ymd').Str::upper(Str::random(8));
        } while (self::query()->where('request_reference', $reference)->exists());

        return $reference;
    }

    public function ticketPurchase(): BelongsTo
    {
        return $this->belongsTo(TicketPurchase::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'datetime',
        ];
    }
}
