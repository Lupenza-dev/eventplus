<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EventApprovalController extends Controller
{
    /**
     * List events waiting for approval.
     */
    public function index(): Response
    {
        return Inertia::render('events/approvals', [
            'events' => Event::query()
                ->where('is_approved', Event::APPROVAL_PENDING)
                ->with(['category:id,name', 'vendor:id,name', 'user:id,name'])
                ->withCount('tickets')
                ->oldest()
                ->get()
                ->map(fn (Event $event): array => [
                    'id' => $event->id,
                    'title' => $event->title,
                    'description' => $event->description,
                    'location' => $event->location,
                    'event_date' => $event->event_date?->toDateTimeString(),
                    'start_date' => $event->start_date?->toDateTimeString(),
                    'end_date' => $event->end_date?->toDateTimeString(),
                    'is_paid_event' => $event->is_paid_event,
                    'image_url' => $event->image_url,
                    'category' => $event->category?->name,
                    'vendor' => $event->vendor?->name,
                    'created_by' => $event->user?->name,
                    'tickets_count' => $event->tickets_count,
                    'submitted_at' => $event->created_at?->toDateTimeString(),
                ]),
        ]);
    }

    /**
     * Approve a pending event, with optional remarks.
     */
    public function approve(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->review($request, $event, Event::APPROVAL_APPROVED, $validated['remarks'] ?? null);
    }

    /**
     * Reject a pending event. Remarks are required so the vendor knows why.
     */
    public function reject(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'remarks' => ['required', 'string', 'max:1000'],
        ]);

        return $this->review($request, $event, Event::APPROVAL_REJECTED, $validated['remarks']);
    }

    private function review(Request $request, Event $event, int $status, ?string $remarks): RedirectResponse
    {
        if (! $event->isPendingApproval()) {
            return back()->with('toast', ['type' => 'error', 'message' => 'This event has already been reviewed.']);
        }

        $event->review($status, $request->user(), $remarks);

        $decision = $status === Event::APPROVAL_APPROVED ? 'approved' : 'rejected';

        return back()->with('toast', ['type' => 'success', 'message' => "Event {$decision}."]);
    }
}
