<?php

namespace App\Http\Controllers;

use App\Models\Event;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function index(): Response
    {
        $events = Event::query()
            ->publiclyVisible()
            ->with(['category:id,name', 'tickets'])
            ->orderByRaw('COALESCE(event_date, start_date)')
            ->limit(6)
            ->get()
            ->map(fn (Event $event): array => $event->toPublicCard());

        return Inertia::render('welcome', [
            'events' => $events,
            'whatsappQr' => $this->whatsappQrCode(),
        ])->withViewData(['meta' => [
            'title' => 'EventPlus — Discover Events and Buy Tickets Through WhatsApp',
            'description' => 'Find concerts, conferences, sports and more in Tanzania. Chat with the EventPlus WhatsApp assistant and get your tickets instantly.',
            'image' => null,
        ]]);
    }

    /**
     * SVG QR code that opens a WhatsApp chat with the EventPlus bot, for desktop visitors.
     */
    private function whatsappQrCode(): string
    {
        $number = (string) config('services.whatsapp.public_number');

        return Cache::rememberForever("whatsapp-qr-{$number}", function () use ($number): string {
            $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

            $svg = $writer->writeString('https://wa.me/'.$number.'?text='.rawurlencode('Hi EventPlus'));

            return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg) ?? '');
        });
    }
}
