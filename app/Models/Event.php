<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property int $event_category_id
 * @property int $vendor_id
 * @property string $title
 * @property string|null $description
 * @property string|null $location
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property Carbon|null $event_date
 * @property bool $is_active
 * @property int $is_approved
 * @property string|null $approval_remarks
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $image
 * @property bool $is_paid_event
 * @property string $uuid
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'event_category_id',
    'vendor_id',
    'title',
    'description',
    'location',
    'start_date',
    'end_date',
    'event_date',
    'is_active',
    'is_paid_event',
    'image',
    'uuid',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, SoftDeletes;

    public const int APPROVAL_PENDING = 0;

    public const int APPROVAL_APPROVED = 1;

    public const int APPROVAL_REJECTED = 2;

    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->uuid ??= (string) Str::uuid();
        });
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image
            ? Storage::disk('public')->url($this->image)
            : null);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(EventTicket::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(TicketPurchase::class);
    }

    /**
     * Events the public can see and book: active, approved, and not in the past.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('is_approved', self::APPROVAL_APPROVED)
            ->where(function (Builder $query): void {
                $query
                    ->where(fn (Builder $query) => $query->whereNotNull('event_date')->where('event_date', '>=', now()->startOfDay()))
                    ->orWhere(fn (Builder $query) => $query->whereNull('event_date')->where('end_date', '>=', now()->startOfDay()));
            });
    }

    /**
     * The card shape used on the landing and explore pages. Expects tickets and category to be loaded.
     *
     * @return array{id: int, name: string, date: string|null, location: string|null, price: string, category: string|null, image: string|null}
     */
    public function toPublicCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->title,
            'date' => ($this->event_date ?? $this->start_date)?->format('D, M j · g:i A'),
            'location' => $this->location,
            'price' => $this->tickets->isEmpty()
                ? 'Free'
                : 'TZS '.number_format((float) $this->tickets->min('price')),
            'category' => $this->category?->name,
            'image' => $this->image_url,
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPendingApproval(): bool
    {
        return $this->is_approved === self::APPROVAL_PENDING;
    }

    /**
     * Record an approval decision made by a reviewer.
     */
    public function review(int $status, User $reviewer, ?string $remarks = null): void
    {
        $this->forceFill([
            'is_approved' => $status,
            'approval_remarks' => $remarks,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ])->save();
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'event_date' => 'datetime',
            'is_active' => 'boolean',
            'is_paid_event' => 'boolean',
            'is_approved' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }
}
