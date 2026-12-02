<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendPurchasedTicket;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentCallbackController extends Controller
{
    /**
     * Statuses from the payment provider that mean the money was received.
     *
     * @var list<string>
     */
    private const array SuccessStatuses = ['paid', 'success', 'successful', 'completed'];

    /**
     * Confirm a payment, mark the ticket purchase as paid, and send the PDF ticket on WhatsApp.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $expectedToken = (string) config('services.payment.callback_token');

        if ($expectedToken !== '' && ! hash_equals($expectedToken, (string) $request->header('X-Callback-Token'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $data = $request->validate([
            'request_reference' => ['required', 'string', 'max:255'],
            'payment_reference' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'payment_date' => ['nullable', 'date'],
            'status' => ['required', 'string', 'max:50'],
        ]);

        if (! in_array(strtolower($data['status']), self::SuccessStatuses, true)) {
            return response()->json(['success' => true, 'message' => 'Payment not successful; nothing was changed.']);
        }

        $result = DB::transaction(function () use ($data): array {
            $payment = Payment::query()
                ->where('request_reference', $data['request_reference'])
                ->lockForUpdate()
                ->first();

            if (! $payment instanceof Payment) {
                return ['status' => 404, 'message' => 'Payment not found.'];
            }

            if ($payment->isPaid()) {
                return ['status' => 200, 'message' => 'Payment already confirmed.', 'payment' => $payment];
            }

            if (round((float) $data['amount'], 2) < round((float) $payment->amount, 2)) {
                return ['status' => 422, 'message' => 'Amount paid is less than the amount due.'];
            }

            $payment->update([
                'status' => Payment::STATUS_PAID,
                'payment_reference' => $data['payment_reference'],
                'payment_date' => $data['payment_date'] ?? now(),
            ]);

            $payment->ticketPurchase()->update(['status' => 'paid']);

            return ['status' => 200, 'message' => 'Payment confirmed.', 'payment' => $payment];
        });

        $payment = $result['payment'] ?? null;

        if ($payment instanceof Payment && $payment->ticketPurchase?->ticket_path === null) {
            try {
                SendPurchasedTicket::dispatch($payment);
            } catch (Throwable $exception) {
                Log::error('Ticket delivery failed', [
                    'request_reference' => $payment->request_reference,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json([
            'success' => $result['status'] === 200,
            'message' => $result['message'],
        ], $result['status']);
    }
}
