<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

trait sendWhatsappMessageTrait
{
    /**
     * Send a list message. Each response may carry an optional description.
     *
     * @param  array<int, array{id: int|string, name: string, description?: string|null}>  $responses
     */
    public function interactiveSms(string $phone_number, string $header_text, string $button_label, array $responses)
    {

        $rows = [];
        foreach (array_slice($responses, 0, 10) as $key) {
            $row = [
                'id' => (string) $key['id'],
                'title' => Str::limit($key['name'], 24, ''),
            ];

            if (! empty($key['description'])) {
                $row['description'] = Str::limit($key['description'], 72, '');
            }

            $rows[] = $row;
        }

        $header_text = Str::limit($header_text, 1024, '');
        $button_label = Str::limit($button_label, 20, '');

        $data = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'list',
                'body' => [
                    'text' => $header_text,
                ],
                'action' => [
                    'button' => $button_label,
                    'sections' => [
                        [
                            'title' => $button_label,
                            'rows' => $rows,
                        ],
                    ],
                ],
            ],
        ];

        // $json_data = json_encode($data);
        // return $json_data;
        // Log::debug($data);
        // $this->createBotThread($phone_number,$header_text);
        $response = $this->sendSms($data);

        // return $response;

        // return $json_data;
    }

    public function textSms(string $phone_number, string $message)
    {
        $message = Str::limit($message, 4096, '');
        $data = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $message,
            ],
        ];

        // Log::debug($data);

        //  $json_data = json_encode($data);

        // return $json_data;

        // Log::debug($data);
        // $this->createBotThread($phone_number,$message);
        $response = $this->sendSms($data);

        // return $response;
    }

    public function carouselSms(string $phone_number, array $data, string $body_text = 'Check out our upcoming events!', string $button_title = 'View Details')
    {
        $cards = [];

        foreach ($data as $index => $event) {
            $cards[] = [
                'card_index' => $index,
                'type' => 'cta_url',
                'header' => [
                    'type' => 'image',
                    'image' => [
                        'link' => $event['image_url'],
                    ],
                ],
                'body' => [
                    'text' => $event['header']."\n".$event['event_date']."\n".$event['location'],
                ],
                'action' => [
                    'buttons' => [
                        [
                            'type' => 'quick_reply',
                            'quick_reply' => [
                                'id' => (string) $event['id'],
                                'title' => Str::limit($button_title, 20, ''),
                            ],
                        ],
                    ],
                ],
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'carousel',
                'body' => [
                    'text' => Str::limit($body_text, 1024, ''),
                ],
                'action' => [
                    'cards' => $cards,
                ],
            ],
        ];

        $response = $this->sendSms($payload);
    }

    public function sendSms($data)
    {
        Log::debug('----------------------- send api request-------------------');
        $base_url = config('services.whatsapp.base_url');
        $version = config('services.whatsapp.version');
        $endpoint = config('services.whatsapp.endpoint');
        $phone_id = config('services.whatsapp.phone_id');
        $token = config('services.whatsapp.token');

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'Authorization' => "Bearer $token",
        ])
            ->post("{$base_url}/{$version}/{$phone_id}/{$endpoint}", $data);
        Log::debug('-----------------------response-------------------');
        Log::debug($response);

        // Retrieve the response
        $responseData = $response->json();
        Log::debug($responseData);

        return response()->json(['status' => 'ok'], 200);
        //  return  http_response_code(200);
        // return $responseData;
    }

    public function imageSms(string $phone_number, $event, string $button_title = 'View Details')
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'interactive',

            'interactive' => [
                'type' => 'button',

                'header' => [
                    'type' => 'image',
                    'image' => [
                        'link' => $event['image_url'],
                    ],
                ],

                'body' => [
                    'text' => $event['header']."\n".$event['event_date']."\n".$event['location'],

                ],

                'footer' => [
                    'text' => 'EventPlus',
                ],

                'action' => [
                    'buttons' => [
                        [
                            'type' => 'reply',
                            'reply' => [
                                'id' => (string) $event['id'],
                                'title' => Str::limit($button_title, 20, ''),
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return $this->sendSms($payload);
    }

    /**
     * Send a plain image with an optional caption, e.g. a generated ticket.
     */
    public function mediaImageSms(string $phone_number, string $image_url, ?string $caption = null)
    {
        $image = ['link' => $image_url];

        if ($caption) {
            $image['caption'] = Str::limit($caption, 1024, '');
        }

        return $this->sendSms([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'image',
            'image' => $image,
        ]);
    }

    /**
     * Upload a file to WhatsApp's media store and return its media id.
     *
     * @throws RuntimeException when WhatsApp rejects the upload
     */
    public function uploadWhatsappMedia(string $contents, string $filename, string $mimeType): string
    {
        $base_url = config('services.whatsapp.base_url');
        $version = config('services.whatsapp.version');
        $phone_id = config('services.whatsapp.phone_id');

        $response = Http::withToken((string) config('services.whatsapp.token'))
            ->attach('file', $contents, $filename, ['Content-Type' => $mimeType])
            ->post("{$base_url}/{$version}/{$phone_id}/media", [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);

        $mediaId = $response->json('id');

        if ($response->failed() || ! is_string($mediaId) || $mediaId === '') {
            throw new RuntimeException('WhatsApp media upload failed: '.$response->body());
        }

        return $mediaId;
    }

    /**
     * Send an uploaded file (e.g. a PDF ticket) as a WhatsApp document.
     */
    public function documentSms(string $phone_number, string $media_id, string $filename, ?string $caption = null)
    {
        $document = ['id' => $media_id, 'filename' => $filename];

        if ($caption) {
            $document['caption'] = Str::limit($caption, 1024, '');
        }

        return $this->sendSms([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone_number,
            'type' => 'document',
            'document' => $document,
        ]);
    }

    public function addressMessage($phone_number)
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $phone_number,
            'type' => 'contacts',
            'contacts' => [
                [
                    'addresses' => [
                        [
                            'street' => 'Kinondoni Street',
                            'city' => 'Dar es Salaam',
                            'state' => 'Dar es Salaam',
                            'zip' => '11101',
                            'country' => 'Tanzania',
                            'country_code' => 'TZ',
                            'type' => 'WORK',
                        ],
                    ],

                    'emails' => [
                        [
                            'email' => 'support@eventplus.co.tz',
                            'type' => 'WORK',
                        ],
                    ],

                    'name' => [
                        'formatted_name' => 'EventPlus Support',
                        'first_name' => 'EventPlus',
                        'last_name' => 'Support',
                    ],

                    'org' => [
                        'company' => 'EventPlus',
                        'department' => 'Customer Support',
                        'title' => 'Support Team',
                    ],

                    'phones' => [
                        [
                            'phone' => '+255700000000',
                            'type' => 'WORK',
                        ],
                    ],

                    'urls' => [
                        [
                            'url' => 'https://eventplus.co.tz',
                            'type' => 'WORK',
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->sendSms($payload);

        // return $payload;
    }
}
