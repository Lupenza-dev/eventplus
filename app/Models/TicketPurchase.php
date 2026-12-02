<?php

namespace App\Models;

use Database\Factories\TicketPurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $event_id
 * @property int $event_ticket_id
 * @property int|null $payment_partner_id
 * @property string|null $email
 * @property string $phone_number
 * @property int $quantity
 * @property string $amount
 * @property string $status
 * @property string $uuid
 * @property string|null $ticket_path
 * @property bool $checked_in
 * @property Carbon|null $checked_in_at
 * @property int|null $checked_in_by
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['event_id', 'event_ticket_id', 'payment_partner_id', 'email', 'phone_number', 'quantity', 'amount', 'status', 'uuid', 'ticket_path', 'checked_in', 'checked_in_at', 'checked_in_by'])]
class TicketPurchase extends Model
{
    /** @use HasFactory<TicketPurchaseFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (TicketPurchase $purchase) {
            $purchase->uuid ??= (string) Str::uuid();
        });
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(EventTicket::class, 'event_ticket_id');
    }

    public function paymentPartner(): BelongsTo
    {
        return $this->belongsTo(PaymentPartner::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function hasSuccessfulPayment(): bool
    {
        return (float) $this->amount === 0.0
            || in_array($this->status, ['paid', 'completed', 'successful'], true);
    }

    /**
     * Limit a query to free tickets and purchases with a confirmed payment.
     *
     * @param  Builder<TicketPurchase>  $query
     * @return Builder<TicketPurchase>
     */
    public function scopeSuccessfulPayment(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('amount', 0)
                ->orWhereIn('status', ['paid', 'completed', 'successful']);
        });
    }

    /**
     * Find a purchase by the code in its QR: the purchase uuid or a confirmed payment reference.
     *
     * @param  Builder<TicketPurchase>  $query
     * @return Builder<TicketPurchase>
     */
    public function scopeWhereTicketCode(Builder $query, string $code): Builder
    {
        return $query->where(function (Builder $query) use ($code): void {
            $query->where('uuid', $code)
                ->orWhereHas('payments', fn (Builder $payments) => $payments
                    ->where('payment_reference', $code)
                    ->where('status', Payment::STATUS_PAID));
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'quantity' => 'integer',
            'checked_in' => 'boolean',
            'checked_in_at' => 'datetime',
        ];
    }
}
