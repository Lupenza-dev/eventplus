<?php

use App\Jobs\ProcessWhatsappMessage;
use App\Models\BotConversation;
use App\Models\BotLog;
use App\Models\Event;
use App\Models\EventTicket;
use App\Models\Payment;
use App\Models\PaymentPartner;
use App\Models\TicketPurchase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const GEMINI_URL = 'https://gemini.test/v1beta/interactions';
const WHATSAPP_URL = 'https://graph.test/v99/123/messages';

beforeEach(function () {
    config([
        'services.gemini.url' => GEMINI_URL,
        'services.gemini.key' => 'test-key',
        'services.gemini.model' => 'gemini-test',
        'services.whatsapp.base_url' => 'https://graph.test',
        'services.whatsapp.version' => 'v99',
        'services.whatsapp.phone_id' => '123',
        'services.whatsapp.endpoint' => 'messages',
        'services.whatsapp.token' => 'meta-token',
    ]);
});

/**
 * @param  array<string, mixed>  $message
 * @return array<string, mixed>
 */
function whatsappWebhook(array $message): array
{
    return ['entry' => [['changes' => [['value' => ['messages' => [array_merge([
        'from' => '255712345678',
        'id' => 'wamid.'.fake()->uuid(),
        'timestamp' => (string) now()->timestamp,
    ], $message)]]]]]]];
}

function bookableEvent(array $attributes = []): Event
{
    $event = Event::factory()->create(['event_date' => now()->addWeek(), 'image' => 'events/poster.png', ...$attributes]);
    $event->forceFill(['is_approved' => 1])->save();

    return $event;
}

/**
 * @param  list<array<string, mixed>>  $steps
 * @return array<string, mixed>
 */
function geminiInteraction(string $id, array $steps): array
{
    return ['id' => $id, 'status' => 'completed', 'steps' => $steps];
}

function geminiText(string $text): array
{
    return ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]];
}

function geminiCall(string $id, string $name, array $arguments): array
{
    return ['type' => 'function_call', 'id' => $id, 'name' => $name, 'arguments' => $arguments];
}

/**
 * @return list<array<string, mixed>>
 */
function sentWhatsappMessages(): array
{
    return Http::recorded()
        ->filter(fn (array $pair): bool => $pair[0]->url() === WHATSAPP_URL)
        ->map(fn (array $pair): array => $pair[0]->data())
        ->values()
        ->all();
}

test('webhook ignores status updates', function () {
    Queue::fake();

    $this->postJson('/api/web-callback', ['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.1', 'status' => 'read']]]]]]]])
        ->assertOk();

    Queue::assertNothingPushed();
});

test('webhook logs the message, dispatches the job, and ignores duplicates', function () {
    Queue::fake();

    $payload = whatsappWebhook(['id' => 'wamid.same', 'type' => 'text', 'text' => ['body' => 'Hello']]);

    $this->postJson('/api/web-callback', $payload)->assertOk();
    $this->postJson('/api/web-callback', $payload)->assertOk();

    expect(BotLog::where('message_id', 'wamid.same')->count())->toBe(1);
    Queue::assertPushed(ProcessWhatsappMessage::class, 1);
    Queue::assertPushed(fn (ProcessWhatsappMessage $job): bool => $job->phoneNumber === '255712345678'
        && $job->messageType === 'text'
        && $job->body === 'Hello'
        && $job->replyId === null);
});

test('webhook extracts list reply ids', function () {
    Queue::fake();

    $this->postJson('/api/web-callback', whatsappWebhook([
        'type' => 'interactive',
        'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'ticket:7', 'title' => 'VIP']],
    ]))->assertOk();

    Queue::assertPushed(fn (ProcessWhatsappMessage $job): bool => $job->body === 'VIP' && $job->replyId === 'ticket:7');
});

test('a text message runs the gemini tool loop and sends the reply', function () {
    bookableEvent(['title' => 'Jazz Night']);
    bookableEvent(['title' => 'Rock Fest']);

    Http::fake([
        GEMINI_URL => Http::sequence()
            ->push(geminiInteraction('int-1', [geminiCall('call-1', 'search_events', ['language' => 'sw', 'message' => 'Matukio haya 👇'])]))
            ->push(geminiInteraction('int-2', [geminiText('Chagua tukio unalopenda 🎉')])),
        WHATSAPP_URL => Http::response(['messages' => [['id' => 'wamid.out']]]),
    ]);

    $this->postJson('/api/web-callback', whatsappWebhook(['type' => 'text', 'text' => ['body' => 'Nataka kuona matukio']]))
        ->assertOk();

    $messages = sentWhatsappMessages();

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['interactive']['type'])->toBe('carousel')
        ->and($messages[0]['interactive']['body']['text'])->toBe('Matukio haya 👇')
        ->and($messages[0]['interactive']['action']['cards'])->toHaveCount(2)
        ->and($messages[0]['interactive']['action']['cards'][0]['action']['buttons'][0]['quick_reply']['id'])->toStartWith('event:')
        ->and($messages[1]['text']['body'])->toBe('Chagua tukio unalopenda 🎉');

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== GEMINI_URL || ($request['previous_interaction_id'] ?? null) !== 'int-1') {
            return false;
        }

        $result = $request['input'][0];

        return $result['type'] === 'function_result'
            && $result['call_id'] === 'call-1'
            && str_contains($result['result'][0]['text'], 'Jazz Night');
    });

    $conversation = BotConversation::where('phone_number', '255712345678')->first();

    expect($conversation->last_interaction_id)->toBe('int-2')
        ->and($conversation->contextValue('language'))->toBe('sw');
});

test('the next message continues the previous gemini interaction', function () {
    BotConversation::factory()->create(['phone_number' => '255712345678', 'last_interaction_id' => 'int-9']);

    Http::fake([
        GEMINI_URL => Http::response(geminiInteraction('int-10', [geminiText('Hi again')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', 'Hello'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === GEMINI_URL
        && $request['previous_interaction_id'] === 'int-9'
        && $request['input'] === 'Hello'
        && $request['model'] === 'gemini-test'
        && is_string($request['system_instruction']));
});

test('an expired conversation starts a new gemini interaction', function () {
    BotConversation::factory()->expired()->create(['phone_number' => '255712345678']);

    Http::fake([
        GEMINI_URL => Http::response(geminiInteraction('int-new', [geminiText('Welcome to EventPlus')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', 'Hello'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === GEMINI_URL
        && ! array_key_exists('previous_interaction_id', $request->data()));
});

test('tapping an event sends its ticket list without calling gemini', function () {
    $event = bookableEvent(['title' => 'Jazz Night']);
    $ticket = EventTicket::factory()->for($event)->create(['name' => 'VIP', 'price' => 50000, 'quantity' => 10]);
    TicketPurchase::factory()->create(['event_id' => $event->id, 'event_ticket_id' => $ticket->id, 'quantity' => 3]);

    Http::fake([WHATSAPP_URL => Http::response([])]);

    (new ProcessWhatsappMessage('255712345678', 'interactive', 'View Details', "event:{$event->id}"))->handle();

    Http::assertNotSent(fn (Request $request): bool => $request->url() === GEMINI_URL);

    $messages = sentWhatsappMessages();
    $row = $messages[0]['interactive']['action']['sections'][0]['rows'][0];

    expect($messages)->toHaveCount(1)
        ->and($row['id'])->toBe("ticket:{$ticket->id}")
        ->and($row['title'])->toBe('VIP')
        ->and($row['description'])->toBe('TZS 50,000 · 7 left');

    $conversation = BotConversation::where('phone_number', '255712345678')->first();

    expect($conversation->contextValue('event_id'))->toBe($event->id)
        ->and($conversation->contextValue('notes'))->toHaveCount(1);
});

test('tapping a ticket asks for the quantity and passes the choice to gemini next', function () {
    $event = bookableEvent(['title' => 'Jazz Night']);
    $ticket = EventTicket::factory()->for($event)->create(['name' => 'VIP', 'price' => 50000, 'quantity' => 10]);
    BotConversation::factory()->create(['phone_number' => '255712345678', 'context' => ['language' => 'sw']]);

    Http::fake([
        GEMINI_URL => Http::response(geminiInteraction('int-1', [geminiText('Sawa')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'interactive', 'VIP', "ticket:{$ticket->id}"))->handle();

    expect(sentWhatsappMessages()[0]['text']['body'])->toContain('Unahitaji tiketi ngapi?');
    Http::assertNotSent(fn (Request $request): bool => $request->url() === GEMINI_URL);

    (new ProcessWhatsappMessage('255712345678', 'text', '2'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === GEMINI_URL
        && str_contains($request['input'], "event_ticket_id {$ticket->id}")
        && str_ends_with($request['input'], '2'));

    expect(BotConversation::first()->contextValue('notes'))->toBe([]);
});

test('create order stores a pending purchase with a server side total', function () {
    $event = bookableEvent();
    $ticket = EventTicket::factory()->for($event)->create(['price' => 25000, 'quantity' => 10]);

    Http::fake([
        GEMINI_URL => Http::sequence()
            ->push(geminiInteraction('int-1', [geminiCall('call-1', 'create_order', ['language' => 'en', 'event_ticket_id' => $ticket->id, 'quantity' => 3])]))
            ->push(geminiInteraction('int-2', [geminiText('Your order is reserved.')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', 'Book 3 tickets'))->handle();

    $purchase = TicketPurchase::sole();

    expect($purchase->quantity)->toBe(3)
        ->and((float) $purchase->amount)->toBe(75000.0)
        ->and($purchase->email)->toBeNull()
        ->and($purchase->status)->toBe('pending')
        ->and($purchase->phone_number)->toBe('255712345678')
        ->and(BotConversation::first()->contextValue('order_id'))->toBe($purchase->id);

    $payment = Payment::sole();

    expect($payment->ticket_purchase_id)->toBe($purchase->id)
        ->and((float) $payment->amount)->toBe(75000.0)
        ->and($payment->status)->toBe(Payment::STATUS_PENDING)
        ->and($payment->request_reference)->not->toBeEmpty();

    Http::assertSent(fn (Request $request): bool => $request->url() === GEMINI_URL
        && ($request['previous_interaction_id'] ?? null) === 'int-1'
        && str_contains($request['input'][0]['result'][0]['text'], 'TZS 75,000')
        && str_contains($request['input'][0]['result'][0]['text'], $payment->request_reference));
});

test('create order refuses more tickets than are left', function () {
    $event = bookableEvent();
    $ticket = EventTicket::factory()->for($event)->create(['price' => 25000, 'quantity' => 2]);

    Http::fake([
        GEMINI_URL => Http::sequence()
            ->push(geminiInteraction('int-1', [geminiCall('call-1', 'create_order', ['language' => 'en', 'event_ticket_id' => $ticket->id, 'quantity' => 5])]))
            ->push(geminiInteraction('int-2', [geminiText('Only 2 left.')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', 'Book 5 tickets'))->handle();

    expect(TicketPurchase::count())->toBe(0);

    Http::assertSent(fn (Request $request): bool => $request->url() === GEMINI_URL
        && ($request['input'][0]['is_error'] ?? false) === true
        && str_contains($request['input'][0]['result'][0]['text'], 'Only 2 tickets'));
});

test('a gemini failure sends the fallback message', function () {
    BotConversation::factory()->create(['phone_number' => '255712345678', 'context' => ['language' => 'sw']]);

    Http::fake([
        GEMINI_URL => Http::response(['error' => 'quota'], 429),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', 'Habari'))->handle();

    expect(sentWhatsappMessages()[0]['text']['body'])->toContain('Samahani, kuna hitilafu');
});

test('the payment method list is sent after the order summary', function () {
    $event = bookableEvent();
    $ticket = EventTicket::factory()->for($event)->create(['price' => 25000, 'quantity' => 10]);
    $mpesa = PaymentPartner::factory()->create(['name' => 'M-Pesa']);
    PaymentPartner::factory()->create(['name' => 'Disabled Pay', 'is_active' => false]);

    Http::fake([
        GEMINI_URL => Http::sequence()
            ->push(geminiInteraction('int-1', [geminiCall('call-1', 'create_order', ['language' => 'en', 'event_ticket_id' => $ticket->id, 'quantity' => 2])]))
            ->push(geminiInteraction('int-2', [geminiText('Order summary: 2 tickets, TZS 50,000. Choose a payment method below.')])),
        WHATSAPP_URL => Http::response([]),
    ]);

    (new ProcessWhatsappMessage('255712345678', 'text', '2'))->handle();

    $purchase = TicketPurchase::sole();
    $messages = sentWhatsappMessages();
    $rows = $messages[1]['interactive']['action']['sections'][0]['rows'];

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['text']['body'])->toContain('Order summary')
        ->and($messages[1]['interactive']['type'])->toBe('list')
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['id'])->toBe("pay:{$purchase->id}:{$mpesa->id}")
        ->and($rows[0]['title'])->toBe('M-Pesa');
});

test('tapping a payment partner saves it on the order and says payment is coming soon', function () {
    $purchase = TicketPurchase::factory()->create(['phone_number' => '255712345678', 'payment_partner_id' => null, 'amount' => 50000]);
    $partner = PaymentPartner::factory()->create(['name' => 'Airtel Money']);

    Http::fake([WHATSAPP_URL => Http::response([])]);

    (new ProcessWhatsappMessage('255712345678', 'interactive', 'Airtel Money', "pay:{$purchase->id}:{$partner->id}"))->handle();

    Http::assertNotSent(fn (Request $request): bool => $request->url() === GEMINI_URL);

    expect($purchase->fresh()->payment_partner_id)->toBe($partner->id)
        ->and($purchase->fresh()->status)->toBe('pending')
        ->and(sentWhatsappMessages()[0]['text']['body'])->toContain('Airtel Money')
        ->and(sentWhatsappMessages()[0]['text']['body'])->toContain('coming soon')
        ->and(BotConversation::first()->contextValue('notes'))->toHaveCount(1);
});

test('a user cannot choose a payment partner for someone else\'s order', function () {
    $purchase = TicketPurchase::factory()->create(['phone_number' => '255799999999', 'payment_partner_id' => null]);
    $partner = PaymentPartner::factory()->create();

    Http::fake([WHATSAPP_URL => Http::response([])]);

    (new ProcessWhatsappMessage('255712345678', 'interactive', $partner->name, "pay:{$purchase->id}:{$partner->id}"))->handle();

    expect($purchase->fresh()->payment_partner_id)->toBeNull()
        ->and(sentWhatsappMessages()[0]['text']['body'])->toContain('no longer available');
});
