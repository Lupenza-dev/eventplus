<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\TicketPurchase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EventPurchaseController extends Controller
{
    /**
     * Ticket purchases for one event, filtered by an all / paid / pending tab.
     */
    public function index(Request $request, Event $event): Response
    {
        $user = $request->user();

        abort_unless(
            $user->isStaff() || $user->vendors()->whereKey($event->vendor_id)->exists(),
            403,
        );

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'paid', 'pending'])],
        ]);
        $status = $validated['status'] ?? 'all';

        $purchases = fn (): Builder => TicketPurchase::query()->where('event_id', $event->id);
        $paid = fn (): Builder => $purchases()->successfulPayment();
        $pending = fn (): Builder => $purchases()->where('status', 'pending')->where('amount', '>', 0);

        $selected = match ($status) {
            'paid' => $paid(),
            'pending' => $pending(),
            default => $purchases(),
        };

        $paginator = $selected
            ->with(['ticket:id,name', 'paymentPartner:id,name'])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('events/purchases', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'vendor' => $event->vendor?->name,
                'event_date' => ($event->event_date ?? $event->start_date)?->toDateTimeString(),
            ],
            'status' => $status,
            'counts' => [
                'all' => $purchases()->count(),
                'paid' => $paid()->count(),
                'pending' => $pending()->count(),
            ],
            'totals' => [
                'paid_amount' => (float) $paid()->sum('amount'),
                'paid_tickets' => (int) $paid()->sum('quantity'),
                'pending_amount' => (float) $pending()->sum('amount'),
            ],
            'purchases' => $paginator->through(fn (TicketPurchase $purchase): array => [
                'id' => $purchase->id,
                'email' => $purchase->email,
                'phone_number' => $purchase->phone_number,
                'ticket_name' => $purchase->ticket?->name ?? '—',
                'quantity' => $purchase->quantity,
                'amount' => (float) $purchase->amount,
                'status' => $purchase->hasSuccessfulPayment() ? 'paid' : $purchase->status,
                'payment_partner' => $purchase->paymentPartner?->name,
                'checked_in' => $purchase->checked_in,
                'purchased_at' => $purchase->created_at?->toDateTimeString(),
            ]),
        ]);
    }
}
