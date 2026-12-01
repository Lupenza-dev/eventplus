<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExploreEventController extends Controller
{
    /**
     * Public listing of every upcoming event, with search and category filters.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $categoryId = isset($filters['category']) ? (int) $filters['category'] : null;

        $events = Event::query()
            ->publiclyVisible()
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('event_category_id', $id))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->with(['category:id,name', 'tickets'])
            ->orderByRaw('COALESCE(event_date, start_date)')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Event $event): array => $event->toPublicCard());

        return Inertia::render('events/explore', [
            'events' => $events,
            'categories' => EventCategory::query()
                ->whereHas('events', fn (Builder $query) => $query->publiclyVisible())
                ->orderBy('name')
                ->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'category' => $categoryId,
            ],
        ])->withViewData(['meta' => [
            'title' => 'All events — EventPlus',
            'description' => 'Browse every upcoming event on EventPlus and get your tickets on the web or through WhatsApp.',
            'image' => null,
        ]]);
    }
}
