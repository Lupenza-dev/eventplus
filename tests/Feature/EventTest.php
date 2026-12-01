<?php

use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

test('guests cannot view events', function () {
    $this->get(route('events.index'))->assertRedirect(route('login'));
});

test('users can view their events', function () {
    $user = User::factory()->create();
    $category = EventCategory::factory()->create();
    $vendor = Vendor::factory()->create();
    $user->vendors()->attach($vendor->id);

    Event::factory()->create([
        'user_id' => $user->id,
        'vendor_id' => $vendor->id,
        'event_category_id' => $category->id,
    ]);

    $response = $this->actingAs($user)->get(route('events.index'));

    $response->assertOk();
});

test('users can create an event', function () {
    $user = User::factory()->create();
    $category = EventCategory::factory()->create();
    $vendor = Vendor::factory()->create();
    $user->vendors()->attach($vendor->id);

    $response = $this->actingAs($user)->post(route('events.store'), [
        'title' => 'Dar Music Festival',
        'event_category_id' => $category->id,
        'location' => 'Uhuru Stadium',
        'start_date' => '2026-09-01 18:00:00',
        'end_date' => '2026-09-01 23:00:00',
        'description' => 'A night of music.',
        'is_paid_event' => true,
    ]);

    $response->assertRedirect();

    $event = Event::where('title', 'Dar Music Festival')->first();
    expect($event)->not->toBeNull();
    expect($event->user_id)->toBe($user->id);
    expect($event->vendor_id)->toBe($vendor->id);
});

test('users can create an event with an image', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $category = EventCategory::factory()->create();
    $vendor = Vendor::factory()->create();
    $user->vendors()->attach($vendor->id);

    $response = $this->actingAs($user)->post(route('events.store'), [
        'title' => 'Photo Event',
        'event_category_id' => $category->id,
        'event_date' => '2026-09-01 18:00:00',
        'image' => UploadedFile::fake()->image('poster.jpg', 600, 400),
    ]);

    $response->assertRedirect();

    $event = Event::where('title', 'Photo Event')->first();
    expect($event->image)->not->toBeNull();
    Storage::disk('public')->assertExists($event->image);
});

test('replacing an event image deletes the old file', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->put(route('events.update', $event), [
        'title' => $event->title,
        'event_category_id' => $event->event_category_id,
        'event_date' => '2026-09-01 18:00:00',
        'image' => UploadedFile::fake()->image('first.jpg'),
    ]);

    $firstPath = $event->fresh()->image;
    Storage::disk('public')->assertExists($firstPath);

    $this->actingAs($user)->put(route('events.update', $event), [
        'title' => $event->title,
        'event_category_id' => $event->event_category_id,
        'event_date' => '2026-09-01 18:00:00',
        'image' => UploadedFile::fake()->image('second.jpg'),
    ]);

    $secondPath = $event->fresh()->image;
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);
});

test('users can update their own event', function () {
    $user = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $user->id]);
    $category = EventCategory::factory()->create();

    $response = $this->actingAs($user)->put(route('events.update', $event), [
        'title' => 'Updated Title',
        'event_category_id' => $category->id,
        'location' => $event->location,
        'event_date' => '2026-09-05 18:00:00',
    ]);

    $response->assertRedirect();
    expect($event->fresh()->title)->toBe('Updated Title');
});

test('users cannot update another user\'s event', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $owner->id]);
    $category = EventCategory::factory()->create();

    $this->actingAs($other)->put(route('events.update', $event), [
        'title' => 'Hijacked',
        'event_category_id' => $category->id,
    ])->assertForbidden();
});

test('users can delete their own event', function () {
    $user = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->delete(route('events.destroy', $event));

    $response->assertRedirect();
    expect($event->fresh()->trashed())->toBeTrue();
});

test('users cannot delete another user\'s event', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($other)->delete(route('events.destroy', $event))
        ->assertForbidden();

    expect($event->fresh()->trashed())->toBeFalse();
});

test('new events are created pending approval', function () {
    $user = User::factory()->create();
    $vendor = Vendor::factory()->create();
    $user->vendors()->attach($vendor->id);

    $this->actingAs($user)->post(route('events.store'), [
        'title' => 'Pending Approval Event',
        'event_category_id' => EventCategory::factory()->create()->id,
        'event_date' => '2026-09-01 18:00:00',
    ])->assertRedirect();

    expect(Event::where('title', 'Pending Approval Event')->sole()->is_approved)->toBe(Event::APPROVAL_PENDING);
});

test('staff must choose a vendor when creating an event', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($role, 'web'));
    $category = EventCategory::factory()->create();

    $this->actingAs($user)->post(route('events.store'), [
        'title' => 'No Vendor Event',
        'event_category_id' => $category->id,
        'event_date' => '2026-09-01 18:00:00',
    ])->assertSessionHasErrors('vendor_id');

    $vendor = Vendor::factory()->create();

    $this->actingAs($user)->post(route('events.store'), [
        'title' => 'Staff Event',
        'event_category_id' => $category->id,
        'vendor_id' => $vendor->id,
        'event_date' => '2026-09-01 18:00:00',
    ])->assertRedirect();

    $event = Event::where('title', 'Staff Event')->sole();

    expect($event->vendor_id)->toBe($vendor->id)
        ->and($event->user_id)->toBe($user->id)
        ->and($event->is_approved)->toBe(Event::APPROVAL_PENDING);
})->with(['Admin', 'Internal User']);

test('staff see every event and the vendor list', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Internal User', 'web'));
    Event::factory()->count(2)->create();

    $this->actingAs($user)
        ->get(route('events.index'))
        ->assertInertia(fn ($page) => $page
            ->has('events', 2)
            ->where('canChooseVendor', true)
            ->has('vendors', 2));
});

test('vendors cannot pick another vendor when creating an event', function () {
    $user = User::factory()->create();
    $vendor = Vendor::factory()->create();
    $otherVendor = Vendor::factory()->create();
    $user->vendors()->attach($vendor->id);

    $this->actingAs($user)->post(route('events.store'), [
        'title' => 'Vendor Event',
        'event_category_id' => EventCategory::factory()->create()->id,
        'vendor_id' => $otherVendor->id,
        'event_date' => '2026-09-01 18:00:00',
    ])->assertRedirect();

    expect(Event::where('title', 'Vendor Event')->sole()->vendor_id)->toBe($vendor->id);
});
