<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Display a listing of roles
     */
    public function index(Request $request): Response
    {
        $roles = Role::where('guard_name', 'web')
            ->withCount('users', 'permissions')
            ->get()
            ->map(fn($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'users_count' => $role->users_count,
                'permissions_count' => $role->permissions_count,
                'permissions' => $role->permissions->pluck('name'),
            ]);

        $permissions = Permission::where('guard_name', 'web')
            ->get()
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0];
            });

        return Inertia::render('Roles/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Show the form for creating a new role
     */
    public function create(Request $request): Response
    {
        $permissions = Permission::where('guard_name', 'web')
            ->get()
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0];
            });

        return Inertia::render('Roles/Create', [
            'permissions' => $permissions,
        ]);
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name'],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        $role = Role::create([
            'name' => strtolower($validated['name']),
            'guard_name' => 'web',
        ]);

        if (!empty($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }

        return redirect()->route('roles.index')
            ->with('success', 'Peran berhasil ditambahkan.');
    }

    /**
     * Show the form for editing a role
     */
    public function edit(Request $request, Role $role): Response
    {
        $role->load('permissions');

        $permissions = Permission::where('guard_name', 'web')
            ->get()
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0];
            });

        return Inertia::render('Roles/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ],
            'permissions' => $permissions,
        ]);
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, Role $role)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name,' . $role->id],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        // Prevent editing system roles
        if (in_array($role->name, ['owner'])) {
            return back()->with('error', 'Peran sistem tidak dapat diedit.');
        }

        $role->update([
            'name' => strtolower($validated['name']),
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);

        return redirect()->route('roles.index')
            ->with('success', 'Peran berhasil diperbarui.');
    }

    /**
     * Remove the specified role
     */
    public function destroy(Request $request, Role $role)
    {
        // Prevent deleting system roles
        if (in_array($role->name, ['owner', 'manager', 'cashier'])) {
            return back()->with('error', 'Peran sistem tidak dapat dihapus.');
        }

        // Check if role has users
        if ($role->users()->count() > 0) {
            return back()->with('error', 'Peran masih digunakan oleh pengguna.');
        }

        $role->delete();

        return redirect()->route('roles.index')
            ->with('success', 'Peran berhasil dihapus.');
    }
}
