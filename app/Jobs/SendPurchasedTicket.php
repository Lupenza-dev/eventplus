<?php

namespace App\Jobs;

use App\Concerns\sendWhatsappMessageTrait;
use App\Concerns\TicketGenerator;
use App\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SendPurchasedTicket implements ShouldQueue
{
    use Queueable, sendWhatsappMessageTrait, TicketGenerator;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(public Payment $payment) {}

    /**
     * Generate the PDF ticket for a paid order and send it to the buyer on WhatsApp.
     */
    public function handle(): void
    {
        $purchase = $this->payment->ticketPurchase()->with(['event', 'ticket'])->firstOrFail();
        $qrPayload = $this->payment->payment_reference ?: $this->payment->request_reference;

        $path = $this->generateTicketPdf($purchase, $qrPayload);
        $filename = Str::slug($purchase->event->title ?: 'eventplus').'-ticket.pdf';

        $mediaId = $this->uploadWhatsappMedia(
            (string) Storage::disk('public')->get($path),
            $filename,
            'application/pdf',
        );

        $caption = implode("\n", array_filter([
            '🎉 Payment received! Here is your ticket.',
            "*{$purchase->event->title}*",
            $purchase->ticket?->name.' × '.$purchase->quantity,
            "Ref: {$qrPayload}",
            'Show the QR code at the entrance.',
        ]));

        $this->documentSms($purchase->phone_number, $mediaId, $filename, $caption);
    }
}
