<?php

namespace App\Models;

use Database\Factories\BotConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp user's AI conversation session.
 *
 * @property int $id
 * @property string $phone_number
 * @property string|null $last_interaction_id
 * @property array{language?: string, event_id?: int, event_ticket_id?: int, order_id?: int, notes?: list<string>}|null $context
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['phone_number', 'last_interaction_id', 'context', 'last_activity_at'])]
class BotConversation extends Model
{
    /** @use HasFactory<BotConversationFactory> */
    use HasFactory;

    /**
     * Minutes of inactivity after which the conversation starts fresh.
     */
    public const int SESSION_TIMEOUT_MINUTES = 30;

    public function isExpired(): bool
    {
        return $this->last_activity_at === null
            || $this->last_activity_at->lt(now()->subMinutes(self::SESSION_TIMEOUT_MINUTES));
    }

    /**
     * Forget the previous Gemini interaction and selections so the next message starts a new session.
     */
    public function resetSession(): void
    {
        $this->last_interaction_id = null;
        $this->context = ['language' => $this->contextValue('language', 'en')];
    }

    public function contextValue(string $key, mixed $default = null): mixed
    {
        return ($this->context ?? [])[$key] ?? $default;
    }

    public function putContext(string $key, mixed $value): void
    {
        $context = $this->context ?? [];
        $context[$key] = $value;
        $this->context = $context;
    }

    public function addNote(string $note): void
    {
        $notes = $this->contextValue('notes', []);
        $notes[] = $note;
        $this->putContext('notes', $notes);
    }

    /**
     * Return the pending notes for Gemini and clear them.
     *
     * @return list<string>
     */
    public function pullNotes(): array
    {
        $notes = $this->contextValue('notes', []);
        $this->putContext('notes', []);

        return $notes;
    }

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'last_activity_at' => 'datetime',
        ];
    }
}
