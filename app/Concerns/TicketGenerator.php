<?php

namespace App\Concerns;

use App\Mail\TicketGenerated;
use App\Models\EventTicket;
use App\Models\TicketPurchase;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use GdImage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait TicketGenerator
{
    /**
     * Create a ticket image from the purchase's ticket design, email it to the
     * buyer, and return the relative path where it was stored.
     */
    public function generateTicket(int $ticketPurchaseId): string
    {
        $purchase = TicketPurchase::query()
            ->with('ticket')
            ->find($ticketPurchaseId);

        if (! $purchase instanceof TicketPurchase) {
            throw (new ModelNotFoundException)->setModel(TicketPurchase::class, [$ticketPurchaseId]);
        }

        $ticket = $purchase->ticket;

        if (! $ticket instanceof EventTicket) {
            throw new RuntimeException('The ticket purchase does not have a ticket design.');
        }

        if (! $ticket->design_image || ! Storage::disk('public')->exists($ticket->design_image)) {
            throw new RuntimeException('A ticket design image is required before a ticket can be generated.');
        }

        $payload = rtrim((string) config('app.url'), '/').'/'.$purchase->uuid;
        $image = $this->renderTicketImage($purchase, $payload);

        try {
            $png = $this->encodeImage($image, 'png');
        } finally {
            imagedestroy($image);
        }

        $path = "generated-tickets/{$purchase->uuid}.png";
        Storage::disk('public')->put($path, $png);
        $purchase->forceFill(['ticket_path' => $path])->save();

        Mail::to($purchase->email)->send(new TicketGenerated($purchase));

        return $path;
    }

    /**
     * Create a one-page PDF ticket with the QR code holding the given payload
     * (e.g. the payment reference), store it, and return its relative path.
     */
    public function generateTicketPdf(TicketPurchase $purchase, string $qrPayload): string
    {
        $purchase->loadMissing(['ticket', 'event']);
        $image = $this->renderTicketImage($purchase, $qrPayload);

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            $jpeg = $this->encodeImage($image, 'jpeg');
        } finally {
            imagedestroy($image);
        }

        $path = "generated-tickets/{$purchase->uuid}.pdf";
        Storage::disk('public')->put($path, $this->imagePdf($jpeg, $width, $height));
        $purchase->forceFill(['ticket_path' => $path])->save();

        return $path;
    }

    /**
     * Draw the QR code onto the ticket design at the position saved on the
     * event ticket. Falls back to a plain design when none was uploaded.
     */
    private function renderTicketImage(TicketPurchase $purchase, string $qrPayload): GdImage
    {
        $ticket = $purchase->ticket;

        if (! $ticket instanceof EventTicket) {
            throw new RuntimeException('The ticket purchase does not have a ticket design.');
        }

        $designPath = $ticket->design_image;
        $hasDesign = $designPath && Storage::disk('public')->exists($designPath);

        if ($hasDesign) {
            $design = @imagecreatefromstring(Storage::disk('public')->get($designPath));

            if ($design === false) {
                throw new RuntimeException('The ticket design image could not be read.');
            }

            $canvas = $this->flattenOnWhite($design);
            $box = [
                'x' => (float) $ticket->qr_code_x,
                'y' => (float) $ticket->qr_code_y,
                'width' => (float) $ticket->qr_code_width,
                'height' => (float) $ticket->qr_code_height,
            ];
        } else {
            $canvas = $this->plainTicketCanvas($purchase);
            $box = ['x' => 66, 'y' => 15, 'width' => 30, 'height' => 60];
        }

        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $qrCode = imagecreatefromstring($this->qrCode($qrPayload));

        if ($qrCode === false) {
            imagedestroy($canvas);

            throw new RuntimeException('The QR code could not be created.');
        }

        try {
            $destinationWidth = max(1, (int) round($width * $box['width'] / 100));
            $destinationHeight = max(1, (int) round($height * $box['height'] / 100));

            if (! $hasDesign) {
                $destinationWidth = $destinationHeight = min($destinationWidth, $destinationHeight);
            }

            imagecopyresampled(
                $canvas,
                $qrCode,
                (int) round($width * $box['x'] / 100),
                (int) round($height * $box['y'] / 100),
                0,
                0,
                $destinationWidth,
                $destinationHeight,
                imagesx($qrCode),
                imagesy($qrCode),
            );
        } finally {
            imagedestroy($qrCode);
        }

        return $canvas;
    }

    /**
     * Copy an image onto an opaque white true-colour canvas so it can be saved as JPEG.
     */
    private function flattenOnWhite(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        return $canvas;
    }

    /**
     * A simple ticket layout for ticket types without an uploaded design.
     */
    private function plainTicketCanvas(TicketPurchase $purchase): GdImage
    {
        $canvas = imagecreatetruecolor(1200, 600);
        $white = (int) imagecolorallocate($canvas, 255, 255, 255);
        $brand = (int) imagecolorallocate($canvas, 108, 92, 231);
        $dark = (int) imagecolorallocate($canvas, 30, 30, 30);
        $muted = (int) imagecolorallocate($canvas, 110, 110, 110);

        imagefill($canvas, 0, 0, $white);
        imagefilledrectangle($canvas, 0, 0, 1199, 70, $brand);
        imagestring($canvas, 5, 40, 27, 'EventPlus Ticket', $white);

        $event = $purchase->event;
        $date = $event?->event_date ?? $event?->start_date;
        $lines = [
            [(string) $event?->title, $dark],
            [$date ? $date->format('D, M j, Y g:i A') : '', $muted],
            [(string) $event?->location, $muted],
            ['', $muted],
            ['Ticket: '.$purchase->ticket?->name, $dark],
            ['Quantity: '.$purchase->quantity, $dark],
            ['Amount: TZS '.number_format((float) $purchase->amount), $dark],
        ];

        $y = 120;

        foreach ($lines as [$text, $color]) {
            imagestring($canvas, 5, 40, $y, mb_strimwidth($text, 0, 70, '...'), $color);
            $y += 40;
        }

        imagestring($canvas, 3, 40, 560, 'Show this QR code at the entrance.', $muted);

        return $canvas;
    }

    private function encodeImage(GdImage $image, string $format): string
    {
        ob_start();
        $format === 'jpeg' ? imagejpeg($image, null, 90) : imagepng($image);
        $contents = ob_get_clean();

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('The ticket image could not be saved.');
        }

        return $contents;
    }

    /**
     * Wrap a JPEG in a minimal single-page PDF sized to the image.
     */
    private function imagePdf(string $jpeg, int $width, int $height): string
    {
        $pageWidth = 595.0;
        $pageHeight = round($pageWidth * $height / $width, 2);
        $content = sprintf('q %.2F 0 0 %.2F 0 0 cm /Im0 Do Q', $pageWidth, $pageHeight);

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>', $pageWidth, $pageHeight),
            sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream", $width, $height, strlen($jpeg), $jpeg),
            sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function qrCode(string $payload): string
    {
        return (new Writer(new GDLibRenderer(1200, 4, 'png')))->writeString($payload);
    }
}
