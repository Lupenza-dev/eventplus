<?php

use App\Models\Event;
use App\Models\EventCategory;
use Inertia\Testing\AssertableInertia as Assert;

function visibleEvent(array $attributes = []): Event
{
    $event = Event::factory()->create([
        'is_active' => true,
        'event_date' => now()->addWeek(),
        'start_date' => null,
        'end_date' => null,
        ...$attributes,
    ]);
    $event->forceFill(['is_approved' => Event::APPROVAL_APPROVED])->save();

    return $event;
}

test('guests can browse all upcoming approved events soonest first', function () {
    visibleEvent(['title' => 'Later Gig', 'event_date' => now()->addWeeks(3)]);
    visibleEvent(['title' => 'Sooner Gig', 'event_date' => now()->addDays(2)]);
    Event::factory()->create(['title' => 'Pending Gig', 'event_date' => now()->addWeek()]);
    visibleEvent(['title' => 'Past Gig', 'event_date' => now()->subWeek()]);

    $this->get(route('explore'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/explore')
            ->has('events.data', 2)
            ->where('events.data.0.name', 'Sooner Gig')
            ->where('events.data.1.name', 'Later Gig'));
});

test('multi day events stay visible until they end', function () {
    visibleEvent([
        'title' => 'Festival Week',
        'event_date' => null,
        'start_date' => now()->subDays(2),
        'end_date' => now()->addDays(2),
    ]);
    visibleEvent([
        'title' => 'Finished Festival',
        'event_date' => null,
        'start_date' => now()->subWeeks(2),
        'end_date' => now()->subWeek(),
    ]);

    $this->get(route('explore'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.name', 'Festival Week'));
});

test('events can be searched by title or location', function () {
    visibleEvent(['title' => 'Jazz Night', 'location' => 'Arusha']);
    visibleEvent(['title' => 'Rock Fest', 'location' => 'Dar es Salaam']);

    $this->get(route('explore', ['search' => 'jazz']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.name', 'Jazz Night')
            ->where('filters.search', 'jazz'));

    $this->get(route('explore', ['search' => 'Dar es']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.name', 'Rock Fest'));
});

test('events can be filtered by category and only categories with events are listed', function () {
    $music = EventCategory::factory()->create(['name' => 'Music']);
    $sports = EventCategory::factory()->create(['name' => 'Sports']);
    EventCategory::factory()->create(['name' => 'Empty']);

    visibleEvent(['title' => 'Jazz Night', 'event_category_id' => $music->id]);
    visibleEvent(['title' => 'Derby', 'event_category_id' => $sports->id]);

    $this->get(route('explore', ['category' => $sports->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.name', 'Derby')
            ->where('filters.category', $sports->id)
            ->where('categories', fn ($categories) => collect($categories)->pluck('name')->sort()->values()->all() === ['Music', 'Sports']));
});

test('the explore page is paginated', function () {
    foreach (range(1, 14) as $day) {
        visibleEvent(['event_date' => now()->addDays($day)]);
    }

    $this->get(route('explore', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 2)
            ->where('events.total', 14)
            ->where('events.current_page', 2));
});

test('the home page shares the whatsapp number, qr code and link preview tags', function () {
    config(['services.whatsapp.public_number' => '255748130185']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('property="og:title"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('contact.whatsapp_number', '255748130185')
            ->where('whatsappQr', fn (string $svg) => str_starts_with($svg, '<svg')));
});

test('event pages include the event poster in link previews', function () {
    $event = visibleEvent(['title' => 'Jazz Night', 'image' => 'events/jazz.png']);

    $this->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Jazz Night — EventPlus">', false)
        ->assertSee('events/jazz.png', false);
});
