<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\ServerScopePolicy;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Display a listing of roles (permissions are grouped into modules by the page itself)
     */
    public function index(Request $request): Response
    {
        $roles = Role::where('guard_name', 'web')
            ->with('permissions:id,name')
            ->withCount(['users'=>fn($q)=>$q->where('store_id',$request->user()->store_id)])
            ->orderByRaw("CASE name WHEN 'owner' THEN 0 WHEN 'manager' THEN 1 WHEN 'cashier' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get()
            ->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'system' => in_array($role->name, ['owner', 'manager', 'cashier'], true),
                'users_count' => $role->users_count,
                'permissions' => $role->permissions->pluck('name')->values(),
            ]);

        return Inertia::render('Roles/Index', [
            'roles' => $roles,
            'permissions' => Permission::where('guard_name', 'web')->orderBy('id')->pluck('name')->values(),
            'intent' => $request->boolean('new') ? 'new' : null,
            'editId' => $request->integer('edit') ?: null,
            'canManageGlobalRoles'=>ServerScopePolicy::allowed($request->user()),
            'canGrantPrivileged' => $request->user()->hasRole('owner'),
        ]);
    }

    /**
     * Roles are created in a modal on the list; keep the old URL working.
     */
    public function create()
    {
        return redirect()->route('roles.index', ['new' => 1]);
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request)
    {
        ServerScopePolicy::require($request->user());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name'],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        if ($error = $this->guardPrivilegedPermissions($request, $validated['permissions'] ?? [])) {
            return back()->withErrors(['permissions' => $error]);
        }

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
     * Roles are edited in a modal on the list; keep the old URL working.
     */
    public function edit(Role $role)
    {
        return redirect()->route('roles.index', ['edit' => $role->id]);
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, Role $role)
    {
        ServerScopePolicy::require($request->user());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name,' . $role->id],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        // Prevent editing system roles
        if (in_array($role->name, ['owner'])) {
            return back()->with('error', 'Peran sistem tidak dapat diedit.');
        }

        // Code looks roles up by name, so built-in roles keep theirs (their permissions may still change)
        if (in_array($role->name, ['manager', 'cashier']) && strtolower($validated['name']) !== $role->name) {
            return back()->withErrors(['name' => 'Nama peran bawaan tidak dapat diubah.']);
        }

        if ($error = $this->guardPrivilegedPermissions($request, $validated['permissions'] ?? [])) {
            return back()->withErrors(['permissions' => $error]);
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
        ServerScopePolicy::require($request->user());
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

    /** Only an owner may hand out the permissions that manage people and roles. */
    private function guardPrivilegedPermissions(Request $request, array $permissions): ?string
    {
        $privileged = array_intersect($permissions, ['manage_users', 'manage_roles', 'approve_supplier_returns']);

        return $privileged && !$request->user()->hasRole('owner')
            ? 'Hanya pemilik yang dapat memberikan izin kelola karyawan / peran.'
            : null;
    }
}
