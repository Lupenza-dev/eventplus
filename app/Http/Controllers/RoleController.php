<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Roles the application checks by name, so they cannot be renamed or deleted.
     */
    public const array SystemRoles = ['Admin', 'Internal User', 'Vendor', 'App User'];

    /**
     * Display the roles with their permissions.
     */
    public function index(): Response
    {
        return Inertia::render('system-settings/roles', [
            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->with('permissions:id,name')
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $role->permissions->pluck('name')->sort()->values(),
                    'users_count' => $role->users_count,
                    'is_system' => in_array($role->name, self::SystemRoles, true),
                ]),
            'permissions' => Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->pluck('name'),
        ]);
    }

    /**
     * Store a new role and its permissions.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateData($request);

        $role = Role::create(['name' => $validated['name'], 'guard_name' => 'web']);
        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('toast', ['type' => 'success', 'message' => 'Role created.']);
    }

    /**
     * Rename a role and sync its permissions. System roles keep their name.
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $validated = $this->validateData($request, $role);

        if (! $this->isSystemRole($role)) {
            $role->update(['name' => $validated['name']]);
        }

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('toast', ['type' => 'success', 'message' => 'Role updated.']);
    }

    /**
     * Delete a custom role that no user holds.
     */
    public function destroy(Role $role): RedirectResponse
    {
        if ($this->isSystemRole($role)) {
            return back()->with('toast', ['type' => 'error', 'message' => 'System roles cannot be deleted.']);
        }

        if ($role->users()->exists()) {
            return back()->with('toast', ['type' => 'error', 'message' => 'Remove this role from its users before deleting it.']);
        }

        $role->delete();

        return back()->with('toast', ['type' => 'success', 'message' => 'Role deleted.']);
    }

    private function isSystemRole(Role $role): bool
    {
        return in_array($role->name, self::SystemRoles, true);
    }

    /**
     * @return array{name: string, permissions?: list<string>}
     */
    private function validateData(Request $request, ?Role $role = null): array
    {
        $nameRules = $role && $this->isSystemRole($role)
            ? ['nullable']
            : [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role),
            ];

        return $request->validate([
            'name' => $nameRules,
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);
    }
}
