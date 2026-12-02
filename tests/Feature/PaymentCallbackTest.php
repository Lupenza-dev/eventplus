<?php

use App\Concerns\TicketGenerator;
use App\Models\Payment;
use App\Models\TicketPurchase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const PAYMENT_WA_MESSAGES = 'https://graph.test/v99/123/messages';
const PAYMENT_WA_MEDIA = 'https://graph.test/v99/123/media';

beforeEach(function () {
    config([
        'services.payment.callback_token' => null,
        'services.whatsapp.base_url' => 'https://graph.test',
        'services.whatsapp.version' => 'v99',
        'services.whatsapp.phone_id' => '123',
        'services.whatsapp.endpoint' => 'messages',
        'services.whatsapp.token' => 'meta-token',
    ]);

    Storage::fake('public');
    Http::fake([
        PAYMENT_WA_MEDIA => Http::response(['id' => 'media-123']),
        PAYMENT_WA_MESSAGES => Http::response(['messages' => [['id' => 'wamid.sent']]]),
    ]);
});

function pendingPayment(array $purchaseAttributes = []): Payment
{
    $purchase = TicketPurchase::factory()->create([
        'phone_number' => '255712345678',
        'email' => null,
        'quantity' => 2,
        'amount' => '60000.00',
        ...$purchaseAttributes,
    ]);

    return Payment::factory()->for($purchase)->create(['amount' => '60000.00']);
}

/**
 * @return array<string, mixed>
 */
function paymentCallback(Payment $payment, array $overrides = []): array
{
    return [
        'request_reference' => $payment->request_reference,
        'payment_reference' => 'MPESA123456',
        'amount' => 60000,
        'payment_date' => '2026-12-02 10:15:00',
        'status' => 'paid',
        ...$overrides,
    ];
}

test('a payment gets a unique request reference when created', function () {
    $first = Payment::factory()->create();
    $second = Payment::factory()->create();

    expect($first->request_reference)->toStartWith('EP')
        ->and($first->request_reference)->not->toBe($second->request_reference)
        ->and($first->status)->toBe(Payment::STATUS_PENDING);
});

test('a paid callback updates the payment and purchase and sends the pdf ticket on whatsapp', function () {
    $payment = pendingPayment();
    $purchase = $payment->ticketPurchase;
    $design = UploadedFile::fake()->image('design.png', 1000, 500)->store('tickets', 'public');
    $purchase->ticket->update(['design_image' => $design]);

    $this->postJson('/api/payment-callback', paymentCallback($payment))
        ->assertOk()
        ->assertJson(['success' => true, 'message' => 'Payment confirmed.']);

    $payment->refresh();
    $purchase->refresh();

    expect($payment->status)->toBe(Payment::STATUS_PAID)
        ->and($payment->payment_reference)->toBe('MPESA123456')
        ->and($payment->payment_date->toDateTimeString())->toBe('2026-12-02 10:15:00')
        ->and($purchase->status)->toBe('paid')
        ->and($purchase->ticket_path)->toBe("generated-tickets/{$purchase->uuid}.pdf");

    $pdf = Storage::disk('public')->get($purchase->ticket_path);
    expect($pdf)->toStartWith('%PDF-')->toContain('/DCTDecode')->toEndWith("%%EOF\n");

    Http::assertSent(fn (Request $request) => $request->url() === PAYMENT_WA_MEDIA
        && $request->hasHeader('Authorization', 'Bearer meta-token'));

    Http::assertSent(fn (Request $request) => $request->url() === PAYMENT_WA_MESSAGES
        && $request['type'] === 'document'
        && $request['to'] === '255712345678'
        && $request['document']['id'] === 'media-123'
        && str_ends_with($request['document']['filename'], '.pdf')
        && str_contains($request['document']['caption'], 'MPESA123456'));
});

test('a ticket without a design still gets a pdf with a qr code', function () {
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment))->assertOk();

    $path = $payment->ticketPurchase->fresh()->ticket_path;
    expect(Storage::disk('public')->get($path))->toStartWith('%PDF-');
    Http::assertSent(fn (Request $request) => ($request['type'] ?? null) === 'document');
});

test('a repeated callback does not resend the ticket', function () {
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment))->assertOk();
    $this->postJson('/api/payment-callback', paymentCallback($payment))
        ->assertOk()
        ->assertJson(['message' => 'Payment already confirmed.']);

    Http::assertSentCount(2);
});

test('a failed status leaves the payment pending', function () {
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment, ['status' => 'failed']))->assertOk();

    expect($payment->fresh()->status)->toBe(Payment::STATUS_PENDING)
        ->and($payment->ticketPurchase->fresh()->status)->toBe('pending');
    Http::assertNothingSent();
});

test('an underpaid callback is rejected', function () {
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment, ['amount' => 1000]))->assertUnprocessable();

    expect($payment->fresh()->status)->toBe(Payment::STATUS_PENDING);
    Http::assertNothingSent();
});

test('an unknown request reference returns not found', function () {
    $this->postJson('/api/payment-callback', [
        'request_reference' => 'NOPE',
        'payment_reference' => 'X',
        'amount' => 1,
        'status' => 'paid',
    ])->assertNotFound();
});

test('the callback validates its fields', function () {
    $this->postJson('/api/payment-callback', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['request_reference', 'payment_reference', 'amount', 'status']);
});

test('the callback requires the token when one is configured', function () {
    config(['services.payment.callback_token' => 'secret']);
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment))->assertUnauthorized();
    $this->postJson('/api/payment-callback', paymentCallback($payment), ['X-Callback-Token' => 'secret'])->assertOk();
});

test('a whatsapp failure still confirms the payment', function () {
    Http::fake([PAYMENT_WA_MEDIA => Http::response(['error' => 'bad'], 500)]);
    $payment = pendingPayment();

    $this->postJson('/api/payment-callback', paymentCallback($payment))->assertOk();

    expect($payment->fresh()->status)->toBe(Payment::STATUS_PAID);
});

test('the scanner accepts the payment reference from the qr code', function () {
    $payment = pendingPayment(['status' => 'paid']);
    $payment->update(['status' => Payment::STATUS_PAID, 'payment_reference' => 'MPESA999']);

    expect(TicketPurchase::query()->whereTicketCode('MPESA999')->value('id'))->toBe($payment->ticket_purchase_id)
        ->and(TicketPurchase::query()->whereTicketCode('UNKNOWN')->exists())->toBeFalse();
});

test('the generated pdf embeds the ticket image', function () {
    $harness = new class
    {
        use TicketGenerator;
    };
    $purchase = pendingPayment()->ticketPurchase;

    $path = $harness->generateTicketPdf($purchase, 'REF-1');

    expect(Storage::disk('public')->get($path))->toContain('/Subtype /Image');
});
