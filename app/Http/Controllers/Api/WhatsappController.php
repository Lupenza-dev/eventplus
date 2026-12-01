<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWhatsappMessage;
use App\Models\BotLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsappController extends Controller
{
    public function verifyWebhook(Request $request)
    {
        Log::info('verification');
        Log::debug($request->all());
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode && $token) {
            if ($mode === 'subscribe' && $token === 'ChatBot@2027') {
                return response($challenge, 200);
            } else {
                return response('Forbidden', 403);
            }
        }

        return response('Bad Request', 400);
    }

    /**
     * Receive WhatsApp webhook events, ignore anything that is not a new user
     * message, and hand the message to the AI assistant.
     */
    public function processMessage(Request $request): JsonResponse
    {
        $message = $request->input('entry.0.changes.0.value.messages.0');

        if (! is_array($message) || empty($message['id']) || empty($message['from'])) {
            return response()->json(['status' => 'ok']);
        }

        if (BotLog::where('message_id', $message['id'])->exists()) {
            return response()->json(['status' => 'ok']);
        }

        $type = (string) ($message['type'] ?? 'unknown');
        ['body' => $body, 'reply_id' => $replyId] = $this->extractMessageContent($message);

        BotLog::create([
            'phone_number' => (string) $message['from'],
            'message_id' => $message['id'],
            'text' => $replyId !== null ? trim("{$body} [{$replyId}]") : $body,
            'type' => $type,
            'status' => 'CLOSED',
        ]);

        ProcessWhatsappMessage::dispatch((string) $message['from'], $type, $body, $replyId);

        return response()->json(['status' => 'ok']);
    }

    /**
     * Pull the user's text and any tapped option id out of a WhatsApp message.
     *
     * @param  array<string, mixed>  $message
     * @return array{body: string|null, reply_id: string|null}
     */
    private function extractMessageContent(array $message): array
    {
        $type = $message['type'] ?? null;

        if ($type === 'text') {
            return ['body' => data_get($message, 'text.body'), 'reply_id' => null];
        }

        if ($type === 'interactive') {
            $interactiveType = data_get($message, 'interactive.type');
            $reply = (array) data_get($message, "interactive.{$interactiveType}", []);

            return [
                'body' => $reply['title'] ?? null,
                'reply_id' => isset($reply['id']) ? (string) $reply['id'] : null,
            ];
        }

        if ($type === 'button') {
            return [
                'body' => data_get($message, 'button.text'),
                'reply_id' => data_get($message, 'button.payload'),
            ];
        }

        if ($type === 'image') {
            return ['body' => data_get($message, 'image.caption'), 'reply_id' => null];
        }

        return ['body' => null, 'reply_id' => null];
    }
}
