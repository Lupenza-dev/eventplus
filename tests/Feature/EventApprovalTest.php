<?php

use App\Models\Event;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function approver(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('approve events', 'web'));

    return $user;
}

test('users without the permission cannot open event approvals', function () {
    Permission::findOrCreate('approve events', 'web');

    $this->actingAs(User::factory()->create())
        ->get(route('event-approvals.index'))
        ->assertForbidden();
});

test('admins can open event approvals without the permission', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Admin', 'web'));

    $this->actingAs($admin)->get(route('event-approvals.index'))->assertOk();
});

test('approvers see only pending events', function () {
    $pending = Event::factory()->create(['title' => 'Pending Gig']);
    Event::factory()->create()->forceFill(['is_approved' => Event::APPROVAL_APPROVED])->save();
    Event::factory()->create()->forceFill(['is_approved' => Event::APPROVAL_REJECTED])->save();

    $this->actingAs(approver())
        ->get(route('event-approvals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('events/approvals')
            ->has('events', 1)
            ->where('events.0.id', $pending->id)
            ->where('events.0.title', 'Pending Gig'));
});

test('an approver can approve an event with optional remarks', function () {
    $event = Event::factory()->create();
    $approver = approver();

    $this->actingAs($approver)
        ->patch(route('event-approvals.approve', $event), ['remarks' => 'Looks good'])
        ->assertRedirect();

    $event->refresh();

    expect($event->is_approved)->toBe(Event::APPROVAL_APPROVED)
        ->and($event->approval_remarks)->toBe('Looks good')
        ->and($event->reviewed_by)->toBe($approver->id)
        ->and($event->reviewed_at)->not->toBeNull();
});

test('rejecting an event requires remarks', function () {
    $event = Event::factory()->create();

    $this->actingAs(approver())
        ->patch(route('event-approvals.reject', $event), ['remarks' => ''])
        ->assertSessionHasErrors('remarks');

    expect($event->fresh()->is_approved)->toBe(Event::APPROVAL_PENDING);
});

test('an approver can reject an event with remarks', function () {
    $event = Event::factory()->create();

    $this->actingAs(approver())
        ->patch(route('event-approvals.reject', $event), ['remarks' => 'Missing venue details'])
        ->assertRedirect();

    $event->refresh();

    expect($event->is_approved)->toBe(Event::APPROVAL_REJECTED)
        ->and($event->approval_remarks)->toBe('Missing venue details');
});

test('an already reviewed event cannot be reviewed again', function () {
    $event = Event::factory()->create();
    $event->forceFill(['is_approved' => Event::APPROVAL_APPROVED])->save();

    $this->actingAs(approver())
        ->patch(route('event-approvals.reject', $event), ['remarks' => 'Changed my mind'])
        ->assertRedirect();

    expect($event->fresh()->is_approved)->toBe(Event::APPROVAL_APPROVED);
});

test('users without the permission cannot approve events', function () {
    Permission::findOrCreate('approve events', 'web');
    $event = Event::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('event-approvals.approve', $event))
        ->assertForbidden();

    expect($event->fresh()->is_approved)->toBe(Event::APPROVAL_PENDING);
});
