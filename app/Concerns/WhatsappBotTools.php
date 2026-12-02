<?php

namespace App\Concerns;

use App\Models\BotConversation;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventTicket;
use App\Models\Payment;
use App\Models\PaymentPartner;
use App\Models\TicketPurchase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Function tools the Gemini WhatsApp assistant can call.
 *
 * Data tools return JSON for the model to talk about. Action tools send a rich
 * WhatsApp message themselves and return a short summary for the model.
 */
trait WhatsappBotTools
{
    use sendWhatsappMessageTrait;

    protected ?BotConversation $botConversation = null;

    /**
     * Order whose payment options should be sent after the assistant's reply.
     */
    protected ?int $paymentOptionsOrderId = null;

    /**
     * Gemini function declarations.
     *
     * @return list<array<string, mixed>>
     */
    protected function botToolDefinitions(): array
    {
        $language = [
            'type' => 'string',
            'description' => 'ISO 639-1 code of the language the user is writing in, e.g. "en" or "sw".',
        ];

        $message = [
            'type' => 'string',
            'description' => 'Short text in the user\'s language shown above the list or cards (max 200 characters).',
        ];

        return [
            [
                'type' => 'function',
                'name' => 'list_categories',
                'description' => 'Send the user a tappable list of event categories. Use when the user wants to browse events by type.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['language' => $language, 'message' => $message],
                    'required' => ['language', 'message'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'search_events',
                'description' => 'Find upcoming active events and send them to the user as image cards. Use when the user asks to find, browse, or search events, optionally by name, place, or category.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'language' => $language,
                        'message' => $message,
                        'query' => ['type' => 'string', 'description' => 'Optional words to match in the event title or location.'],
                        'category_id' => ['type' => 'integer', 'description' => 'Optional event category ID.'],
                    ],
                    'required' => ['language', 'message'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'get_event_details',
                'description' => 'Get full details of one event (description, date, location, ticket prices).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'language' => $language,
                        'event_id' => ['type' => 'integer', 'description' => 'The event ID.'],
                    ],
                    'required' => ['language', 'event_id'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'show_event_tickets',
                'description' => 'Send the user a tappable list of ticket types for an event with prices and availability.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'language' => $language,
                        'message' => $message,
                        'event_id' => ['type' => 'integer', 'description' => 'The event ID.'],
                    ],
                    'required' => ['language', 'message', 'event_id'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'create_order',
                'description' => 'Reserve tickets for the user as a pending order. Only call once the user has chosen a ticket type and a quantity. The total price is calculated by the system.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'language' => $language,
                        'event_ticket_id' => ['type' => 'integer', 'description' => 'The ticket type ID the user chose.'],
                        'quantity' => ['type' => 'integer', 'description' => 'Number of tickets, at least 1.'],
                    ],
                    'required' => ['language', 'event_ticket_id', 'quantity'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'my_tickets',
                'description' => 'Send the user their purchased tickets. Use when the user asks for their tickets or bookings.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['language' => $language],
                    'required' => ['language'],
                ],
            ],
            [
                'type' => 'function',
                'name' => 'contact_support',
                'description' => 'Send the user the EventPlus support contact card.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['language' => $language],
                    'required' => ['language'],
                ],
            ],
        ];
    }

    /**
     * Run a tool by name with the model's arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function executeBotTool(string $name, array $arguments = []): array
    {
        if (! empty($arguments['language']) && is_string($arguments['language'])) {
            $this->botConversation?->putContext('language', Str::lower(Str::limit($arguments['language'], 5, '')));
        }

        return match ($name) {
            'list_categories' => $this->toolListCategories($arguments['message'] ?? null),
            'search_events' => $this->toolSearchEvents(
                $arguments['message'] ?? null,
                $arguments['query'] ?? null,
                isset($arguments['category_id']) ? (int) $arguments['category_id'] : null,
            ),
            'get_event_details' => $this->toolGetEventDetails((int) ($arguments['event_id'] ?? 0)),
            'show_event_tickets' => $this->toolShowEventTickets((int) ($arguments['event_id'] ?? 0), $arguments['message'] ?? null),
            'create_order' => $this->toolCreateOrder((int) ($arguments['event_ticket_id'] ?? 0), (int) ($arguments['quantity'] ?? 0)),
            'my_tickets' => $this->toolMyTickets(),
            'contact_support' => $this->toolContactSupport(),
            default => ['error' => "Unknown tool: {$name}"],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolListCategories(?string $message = null): array
    {
        $categories = EventCategory::query()->orderBy('name')->limit(10)->get(['id', 'name']);

        if ($categories->isEmpty()) {
            return ['sent' => false, 'categories' => []];
        }

        $this->interactiveSms(
            $this->botPhoneNumber(),
            $message ?: $this->botText('choose_category'),
            $this->botText('categories_button'),
            $categories->map(fn (EventCategory $category): array => [
                'id' => "category:{$category->id}",
                'name' => $category->name,
            ])->all(),
        );

        return [
            'sent' => true,
            'note' => 'A tappable category list was sent to the user. Do not repeat it.',
            'categories' => $categories->map->only(['id', 'name'])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolSearchEvents(?string $message = null, ?string $query = null, ?int $categoryId = null): array
    {
        $events = $this->bookableEventsQuery()
            ->when($categoryId, fn (Builder $builder, int $id) => $builder->where('event_category_id', $id))
            ->when($query, function (Builder $builder, string $search): void {
                $builder->where(function (Builder $builder) use ($search): void {
                    $builder->where('title', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->with(['tickets', 'category:id,name'])
            ->orderBy('event_date')
            ->limit(10)
            ->get();

        if ($events->isEmpty()) {
            return ['sent' => false, 'found' => 0, 'note' => 'No matching events. Tell the user and suggest browsing categories.'];
        }

        $this->sendEventCards($events, $message);

        return [
            'sent' => true,
            'found' => $events->count(),
            'note' => 'Event cards were sent to the user with a "view details" button each. Do not repeat the list.',
            'events' => $events->map(fn (Event $event): array => $this->eventSummary($event))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolGetEventDetails(int $eventId): array
    {
        $event = $this->bookableEventsQuery()->with(['tickets', 'category:id,name'])->find($eventId);

        if (! $event instanceof Event) {
            return ['error' => 'Event not found or no longer available.'];
        }

        $this->botConversation?->putContext('event_id', $event->id);

        return [
            ...$this->eventSummary($event),
            'description' => Str::limit((string) $event->description, 800),
            'tickets' => $event->tickets->map(fn (EventTicket $ticket): array => [
                'id' => $ticket->id,
                'name' => $ticket->name,
                'price' => (float) $ticket->price,
                'available' => $this->remainingTickets($ticket),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolShowEventTickets(int $eventId, ?string $message = null): array
    {
        $event = $this->bookableEventsQuery()->with('tickets')->find($eventId);

        if (! $event instanceof Event) {
            return ['error' => 'Event not found or no longer available.'];
        }

        if ($event->tickets->isEmpty()) {
            return ['sent' => false, 'note' => 'This event has no tickets on sale.'];
        }

        $this->botConversation?->putContext('event_id', $event->id);

        $this->interactiveSms(
            $this->botPhoneNumber(),
            $message ?: $this->botText('tickets_header', ['event' => $event->title]),
            $this->botText('tickets_button'),
            $event->tickets->map(function (EventTicket $ticket): array {
                $remaining = $this->remainingTickets($ticket);

                return [
                    'id' => "ticket:{$ticket->id}",
                    'name' => $ticket->name,
                    'description' => $this->formatPrice((float) $ticket->price).' · '.($remaining > 0
                        ? $this->botText('tickets_left', ['count' => $remaining])
                        : $this->botText('sold_out')),
                ];
            })->all(),
        );

        return [
            'sent' => true,
            'note' => 'A tappable ticket list was sent. Wait for the user to pick a ticket and say how many.',
            'event' => $event->title,
            'tickets' => $event->tickets->map(fn (EventTicket $ticket): array => [
                'id' => $ticket->id,
                'name' => $ticket->name,
                'price' => (float) $ticket->price,
                'available' => $this->remainingTickets($ticket),
            ])->all(),
        ];
    }

    /**
     * Create a pending purchase. The amount is always computed here, never by the model.
     *
     * @return array<string, mixed>
     */
    protected function toolCreateOrder(int $eventTicketId, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 20) {
            return ['error' => 'Quantity must be between 1 and 20.'];
        }

        return DB::transaction(function () use ($eventTicketId, $quantity): array {
            $ticket = EventTicket::query()->lockForUpdate()->find($eventTicketId);

            if (! $ticket instanceof EventTicket) {
                return ['error' => 'Ticket type not found.'];
            }

            $event = $this->bookableEventsQuery()->find($ticket->event_id);

            if (! $event instanceof Event) {
                return ['error' => 'This event is no longer available.'];
            }

            $remaining = $this->remainingTickets($ticket);

            if ($quantity > $remaining) {
                return ['error' => "Only {$remaining} tickets of this type are left.", 'available' => $remaining];
            }

            $total = round((float) $ticket->price * $quantity, 2);

            $purchase = TicketPurchase::create([
                'event_id' => $event->id,
                'event_ticket_id' => $ticket->id,
                'email' => null,
                'phone_number' => $this->botPhoneNumber(),
                'quantity' => $quantity,
                'amount' => $total,
                'status' => 'pending',
            ]);

            $payment = $purchase->payments()->create([
                'amount' => $total,
                'status' => Payment::STATUS_PENDING,
            ]);

            $this->botConversation?->putContext('order_id', $purchase->id);
            $this->botConversation?->putContext('event_ticket_id', $ticket->id);
            $this->paymentOptionsOrderId = $purchase->id;

            return [
                'order_id' => $purchase->id,
                'payment_reference' => $payment->request_reference,
                'status' => 'pending',
                'event' => $event->title,
                'event_date' => $event->event_date?->format('D, M j · g:i A'),
                'ticket' => $ticket->name,
                'quantity' => $quantity,
                'unit_price' => $this->formatPrice((float) $ticket->price),
                'total' => $this->formatPrice($total),
                'note' => 'Order reserved as pending. Reply with a short order summary (event, ticket, quantity, total). A list of payment methods is sent automatically right after your reply, so end by asking the user to choose a payment method below.',
            ];
        });
    }

    /**
     * Send the payment method list for an order created during this message, if any.
     */
    protected function sendQueuedPaymentOptions(): void
    {
        if ($this->paymentOptionsOrderId === null) {
            return;
        }

        $orderId = $this->paymentOptionsOrderId;
        $this->paymentOptionsOrderId = null;

        $partners = PaymentPartner::query()->where('is_active', true)->orderBy('name')->limit(10)->get(['id', 'name']);

        if ($partners->isEmpty()) {
            return;
        }

        $this->interactiveSms(
            $this->botPhoneNumber(),
            $this->botText('choose_payment'),
            $this->botText('payment_button'),
            $partners->map(fn (PaymentPartner $partner): array => [
                'id' => "pay:{$orderId}:{$partner->id}",
                'name' => $partner->name,
            ])->all(),
        );
    }

    /**
     * Record the chosen payment partner on the user's pending order.
     * Online payment is not live yet, so the user is told it is coming soon.
     */
    protected function choosePaymentPartner(int $orderId, int $partnerId): void
    {
        $purchase = TicketPurchase::query()
            ->with('event:id,title')
            ->whereKey($orderId)
            ->where('phone_number', 'like', '%'.$this->phoneSuffix($this->botPhoneNumber()))
            ->where('status', 'pending')
            ->first();

        $partner = PaymentPartner::query()->where('is_active', true)->find($partnerId);

        if (! $purchase instanceof TicketPurchase || ! $partner instanceof PaymentPartner) {
            $this->textSms($this->botPhoneNumber(), $this->botText('not_available'));

            return;
        }

        $purchase->update(['payment_partner_id' => $partner->id]);

        $this->textSms($this->botPhoneNumber(), $this->botText('payment_coming_soon', [
            'partner' => $partner->name,
            'order' => $purchase->id,
            'total' => $this->formatPrice((float) $purchase->amount),
        ]));

        $this->botConversation?->addNote("The user chose to pay order #{$purchase->id} ({$purchase->event?->title}, total {$this->formatPrice((float) $purchase->amount)}) with {$partner->name} and was told online payment is coming soon and the order stays reserved.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolMyTickets(): array
    {
        $purchases = TicketPurchase::query()
            ->with(['event:id,title,event_date', 'ticket:id,name'])
            ->where('phone_number', 'like', '%'.$this->phoneSuffix($this->botPhoneNumber()))
            ->whereNot('status', 'cancelled')
            ->latest()
            ->limit(10)
            ->get();

        if ($purchases->isEmpty()) {
            return ['sent' => false, 'tickets' => [], 'note' => 'The user has no tickets yet.'];
        }

        $sentImages = 0;

        foreach ($purchases as $purchase) {
            if ($purchase->hasSuccessfulPayment() && $purchase->ticket_path) {
                $this->mediaImageSms(
                    $this->botPhoneNumber(),
                    Storage::disk('public')->url($purchase->ticket_path),
                    "{$purchase->event?->title} · {$purchase->ticket?->name} x{$purchase->quantity}",
                );
                $sentImages++;
            }
        }

        return [
            'sent' => $sentImages > 0,
            'ticket_images_sent' => $sentImages,
            'tickets' => $purchases->map(fn (TicketPurchase $purchase): array => [
                'order_id' => $purchase->id,
                'event' => $purchase->event?->title,
                'event_date' => $purchase->event?->event_date?->format('D, M j · g:i A'),
                'ticket' => $purchase->ticket?->name,
                'quantity' => $purchase->quantity,
                'total' => $this->formatPrice((float) $purchase->amount),
                'status' => $purchase->hasSuccessfulPayment() ? 'paid' : $purchase->status,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolContactSupport(): array
    {
        $this->addressMessage($this->botPhoneNumber());

        return ['sent' => true, 'note' => 'The support contact card was sent.'];
    }

    /**
     * Events that can currently be booked.
     *
     * @return Builder<Event>
     */
    protected function bookableEventsQuery(): Builder
    {
        return Event::query()->publiclyVisible();
    }

    /**
     * Send events as a carousel (2+ with images), a single image card, or a list.
     *
     * @param  Collection<int, Event>  $events
     */
    protected function sendEventCards(Collection $events, ?string $message = null): void
    {
        $body = $message ?: $this->botText('events_body');
        $button = $this->botText('view_details');

        $cards = $events->map(fn (Event $event): array => [
            'id' => "event:{$event->id}",
            'header' => Str::limit($event->title, 60),
            'event_date' => $event->event_date?->format('D, M j · g:i A') ?? '',
            'location' => (string) $event->location,
            'image_url' => $event->image_url,
        ]);

        $allHaveImages = $cards->every(fn (array $card): bool => filled($card['image_url']));

        if ($cards->count() === 1 && $allHaveImages) {
            $this->imageSms($this->botPhoneNumber(), $cards->first(), $button);

            return;
        }

        if ($cards->count() > 1 && $allHaveImages) {
            $this->carouselSms($this->botPhoneNumber(), $cards->values()->all(), $body, $button);

            return;
        }

        $this->interactiveSms(
            $this->botPhoneNumber(),
            $body,
            $this->botText('events_button'),
            $events->map(fn (Event $event): array => [
                'id' => "event:{$event->id}",
                'name' => $event->title,
                'description' => trim(($event->event_date?->format('M j') ?? '').' '.$event->location),
            ])->all(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function eventSummary(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->title,
            'date' => $event->event_date?->format('D, M j · g:i A'),
            'location' => $event->location,
            'category' => $event->category?->name,
            'from_price' => $event->tickets->isEmpty()
                ? null
                : $this->formatPrice((float) $event->tickets->min('price')),
        ];
    }

    /**
     * Tickets still available: stock minus every non-cancelled purchase.
     */
    protected function remainingTickets(EventTicket $ticket): int
    {
        $taken = (int) TicketPurchase::query()
            ->where('event_ticket_id', $ticket->id)
            ->whereNot('status', 'cancelled')
            ->sum('quantity');

        return max(0, $ticket->quantity - $taken);
    }

    protected function formatPrice(float $amount): string
    {
        return $amount <= 0 ? 'Free' : 'TZS '.number_format($amount);
    }

    protected function botPhoneNumber(): string
    {
        return (string) $this->botConversation?->phone_number;
    }

    /**
     * The last 9 digits, so 2557XXXXXXXX matches 07XXXXXXXX and +2557XXXXXXXX.
     */
    protected function phoneSuffix(string $phoneNumber): string
    {
        return substr(preg_replace('/\D/', '', $phoneNumber) ?? '', -9);
    }

    /**
     * Fixed bot texts used when Gemini is not involved, in the user's last known language.
     *
     * @param  array<string, string|int>  $replace
     */
    protected function botText(string $key, array $replace = []): string
    {
        $texts = [
            'en' => [
                'view_details' => 'View Details',
                'events_body' => 'Here are the events I found 👇',
                'events_button' => 'Events',
                'choose_category' => 'Choose an event category 👇',
                'categories_button' => 'Categories',
                'tickets_header' => '🎟️ Tickets for *:event*. Choose a ticket type 👇',
                'tickets_button' => 'Choose Ticket',
                'tickets_left' => ':count left',
                'sold_out' => 'Sold out',
                'ask_quantity' => 'You selected *:ticket* (:price) for *:event*. How many tickets would you like?',
                'not_available' => 'Sorry, that option is no longer available. Tell me what you are looking for and I will help.',
                'no_events' => 'Sorry, there are no upcoming events in that category right now.',
                'choose_payment' => '💳 Choose how you would like to pay 👇',
                'payment_button' => 'Payment Methods',
                'payment_coming_soon' => 'Thank you! You chose *:partner* for order #:order (:total). ⏳ Online payment is coming soon. Your order stays reserved and we will notify you as soon as you can pay.',
                'error' => 'Sorry, something went wrong on our side. Please try again in a moment.',
            ],
            'sw' => [
                'view_details' => 'Angalia',
                'events_body' => 'Haya ndiyo matukio niliyoyapata 👇',
                'events_button' => 'Matukio',
                'choose_category' => 'Chagua aina ya tukio 👇',
                'categories_button' => 'Aina za Matukio',
                'tickets_header' => '🎟️ Tiketi za *:event*. Chagua aina ya tiketi 👇',
                'tickets_button' => 'Chagua Tiketi',
                'tickets_left' => 'Zimebaki :count',
                'sold_out' => 'Zimeisha',
                'ask_quantity' => 'Umechagua *:ticket* (:price) kwa *:event*. Unahitaji tiketi ngapi?',
                'not_available' => 'Samahani, chaguo hilo halipatikani tena. Niambie unachotafuta nikusaidie.',
                'no_events' => 'Samahani, hakuna matukio yajayo kwenye aina hiyo kwa sasa.',
                'choose_payment' => '💳 Chagua njia ya kulipia 👇',
                'payment_button' => 'Njia za Malipo',
                'payment_coming_soon' => 'Asante! Umechagua *:partner* kwa oda #:order (:total). ⏳ Malipo ya mtandaoni yanakuja hivi karibuni. Oda yako imehifadhiwa na tutakujulisha mara tu utakapoweza kulipa.',
                'error' => 'Samahani, kuna hitilafu upande wetu. Tafadhali jaribu tena baada ya muda mfupi.',
            ],
        ];

        $language = $this->botConversation?->contextValue('language', 'en') ?? 'en';
        $text = $texts[$language][$key] ?? $texts['en'][$key];

        foreach ($replace as $placeholder => $value) {
            $text = str_replace(":{$placeholder}", (string) $value, $text);
        }

        return $text;
    }
}
