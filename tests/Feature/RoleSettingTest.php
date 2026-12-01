<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function roleAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Admin', 'web'));

    return $user;
}

beforeEach(function () {
    Permission::findOrCreate('view events', 'web');
    Permission::findOrCreate('approve events', 'web');
});

test('non admins cannot manage roles', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Internal User', 'web'));

    $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($user)->post(route('roles.store'), ['name' => 'Hacker'])->assertForbidden();

    expect(Role::where('name', 'Hacker')->exists())->toBeFalse();
});

test('admins can view roles with their permissions and user counts', function () {
    $admin = roleAdmin();
    Role::findOrCreate('Reviewer', 'web')->givePermissionTo('approve events');

    $this->actingAs($admin)
        ->get(route('roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system-settings/roles')
            ->has('roles', 2)
            ->where('roles.0.name', 'Admin')
            ->where('roles.0.is_system', true)
            ->where('roles.0.users_count', 1)
            ->where('roles.1.name', 'Reviewer')
            ->where('roles.1.is_system', false)
            ->where('roles.1.permissions', ['approve events'])
            ->where('permissions', ['approve events', 'view events']));
});

test('admins can create a role with permissions', function () {
    $this->actingAs(roleAdmin())
        ->post(route('roles.store'), [
            'name' => 'Event Reviewer',
            'permissions' => ['approve events', 'view events'],
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');

    $role = Role::findByName('Event Reviewer', 'web');

    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['approve events', 'view events']);
});

test('role names must be unique and permissions must exist', function () {
    $this->actingAs(roleAdmin())
        ->post(route('roles.store'), [
            'name' => 'Admin',
            'permissions' => ['fly to the moon'],
        ])
        ->assertSessionHasErrors(['name', 'permissions.0']);
});

test('admins can rename a custom role and sync its permissions', function () {
    $role = Role::findOrCreate('Reviewer', 'web');
    $role->givePermissionTo('view events');

    $this->actingAs(roleAdmin())
        ->put(route('roles.update', $role), [
            'name' => 'Senior Reviewer',
            'permissions' => ['approve events'],
        ])
        ->assertRedirect();

    $role->refresh();

    expect($role->name)->toBe('Senior Reviewer')
        ->and($role->permissions->pluck('name')->all())->toBe(['approve events']);
});

test('removing all permissions from a role clears them', function () {
    $role = Role::findOrCreate('Reviewer', 'web');
    $role->givePermissionTo('view events');

    $this->actingAs(roleAdmin())
        ->put(route('roles.update', $role), ['name' => 'Reviewer'])
        ->assertRedirect();

    expect($role->fresh()->permissions)->toHaveCount(0);
});

test('system roles keep their name but their permissions can change', function () {
    $vendor = Role::findOrCreate('Vendor', 'web');

    $this->actingAs(roleAdmin())
        ->put(route('roles.update', $vendor), [
            'name' => 'Renamed Vendor',
            'permissions' => ['view events'],
        ])
        ->assertRedirect();

    $vendor->refresh();

    expect($vendor->name)->toBe('Vendor')
        ->and($vendor->permissions->pluck('name')->all())->toBe(['view events']);
});

test('role permissions grant access to users holding the role', function () {
    $role = Role::findOrCreate('Reviewer', 'web');
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs(roleAdmin())
        ->put(route('roles.update', $role), ['name' => 'Reviewer', 'permissions' => ['approve events']]);

    expect($user->fresh()->canApproveEvents())->toBeTrue();
});

test('admins can delete an unused custom role', function () {
    $role = Role::findOrCreate('Temporary', 'web');

    $this->actingAs(roleAdmin())->delete(route('roles.destroy', $role))->assertRedirect();

    expect(Role::where('name', 'Temporary')->exists())->toBeFalse();
});

test('roles that are assigned to users cannot be deleted', function () {
    $role = Role::findOrCreate('Reviewer', 'web');
    User::factory()->create()->assignRole($role);

    $this->actingAs(roleAdmin())->delete(route('roles.destroy', $role))->assertRedirect();

    expect(Role::where('name', 'Reviewer')->exists())->toBeTrue();
});

test('system roles cannot be deleted', function () {
    $role = Role::findOrCreate('App User', 'web');

    $this->actingAs(roleAdmin())->delete(route('roles.destroy', $role))->assertRedirect();

    expect(Role::where('name', 'App User')->exists())->toBeTrue();
});
