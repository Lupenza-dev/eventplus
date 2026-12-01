<?php

use App\Models\Event;
use App\Models\EventTicket;
use App\Models\TicketPurchase;
use App\Models\User;
use App\Models\Vendor;
use Spatie\Permission\Models\Role;

function staffUser(string $role = 'Internal User'): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($role, 'web'));

    return $user;
}

/**
 * One paid, one completed, two pending, one free and one cancelled purchase.
 */
function eventWithPurchases(): Event
{
    $event = Event::factory()->create();
    $purchase = fn (array $attributes) => TicketPurchase::factory()->create([
        'event_id' => $event->id,
        'event_ticket_id' => EventTicket::factory()->for($event)->create()->id,
        ...$attributes,
    ]);

    $purchase(['status' => 'paid', 'amount' => 20000, 'quantity' => 2]);
    $purchase(['status' => 'completed', 'amount' => 10000, 'quantity' => 1]);
    $purchase(['status' => 'pending', 'amount' => 5000]);
    $purchase(['status' => 'pending', 'amount' => 7000]);
    $purchase(['status' => 'pending', 'amount' => 0]);
    $purchase(['status' => 'cancelled', 'amount' => 3000]);

    TicketPurchase::factory()->create(['status' => 'paid']);

    return $event;
}

test('staff see all purchases for an event with tab counts', function () {
    $event = eventWithPurchases();

    $this->actingAs(staffUser())
        ->get(route('events.purchases.index', $event))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('events/purchases')
            ->where('status', 'all')
            ->where('counts', ['all' => 6, 'paid' => 3, 'pending' => 2])
            ->where('totals.paid_amount', 30000)
            ->where('totals.pending_amount', 12000)
            ->has('purchases.data', 6));
});

test('the paid tab lists paid and free purchases', function () {
    $event = eventWithPurchases();

    $this->actingAs(staffUser('Admin'))
        ->get(route('events.purchases.index', [$event, 'status' => 'paid']))
        ->assertInertia(fn ($page) => $page
            ->where('status', 'paid')
            ->has('purchases.data', 3)
            ->where('purchases.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['status'] === 'paid')));
});

test('the pending tab lists unpaid purchases only', function () {
    $event = eventWithPurchases();

    $this->actingAs(staffUser())
        ->get(route('events.purchases.index', [$event, 'status' => 'pending']))
        ->assertInertia(fn ($page) => $page
            ->where('status', 'pending')
            ->has('purchases.data', 2)
            ->where('purchases.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['status'] === 'pending')));
});

test('an invalid tab is rejected', function () {
    $event = Event::factory()->create();

    $this->actingAs(staffUser())
        ->get(route('events.purchases.index', [$event, 'status' => 'refunded']))
        ->assertSessionHasErrors('status');
});

test('vendors can view purchases for their own events only', function () {
    $vendor = Vendor::factory()->create();
    $user = User::factory()->create();
    $user->vendors()->attach($vendor->id);

    $ownEvent = Event::factory()->create(['vendor_id' => $vendor->id]);
    $otherEvent = Event::factory()->create();

    $this->actingAs($user)->get(route('events.purchases.index', $ownEvent))->assertOk();
    $this->actingAs($user)->get(route('events.purchases.index', $otherEvent))->assertForbidden();
});
