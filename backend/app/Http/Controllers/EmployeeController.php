<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class EmployeeController extends Controller
{
    /**
     * Display a listing of employees
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = User::where('store_id', $user->store_id)
            ->with('roles');

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter by role
        if ($role = $request->get('role')) {
            $query->whereHas('roles', fn($q) => $q->where('name', $role));
        }

        // Filter by status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->get('is_active') === 'true');
        }

        $employees = $query->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $roles = Role::where('guard_name', 'web')->get(['id', 'name']);

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'roles' => $roles,
            'filters' => [
                'search' => $request->get('search', ''),
                'role' => $request->get('role', ''),
                'is_active' => $request->get('is_active', ''),
            ],
        ]);
    }

    /**
     * Show the form for creating a new employee
     */
    public function create(Request $request): Response
    {
        $roles = Role::where('guard_name', 'web')->get(['id', 'name']);

        return Inertia::render('Employees/Create', [
            'roles' => $roles,
        ]);
    }

    /**
     * Store a newly created employee
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
            'role' => ['required', 'string', 'exists:roles,name'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $user = $request->user();

        $employee = User::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $employee->assignRole($validated['role']);

        return redirect()->route('employees.index')
            ->with('success', 'Karyawan berhasil ditambahkan.');
    }

    /**
     * Show the form for editing an employee
     */
    public function edit(Request $request, User $employee): Response
    {
        $user = $request->user();

        if ($employee->store_id !== $user->store_id) {
            abort(403);
        }

        $employee->load('roles');
        $roles = Role::where('guard_name', 'web')->get(['id', 'name']);

        return Inertia::render('Employees/Edit', [
            'employee' => $employee,
            'roles' => $roles,
        ]);
    }

    /**
     * Update the specified employee
     */
    public function update(Request $request, User $employee)
    {
        $user = $request->user();

        if ($employee->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $employee->id],
            'password' => ['nullable', Password::defaults()],
            'role' => ['required', 'string', 'exists:roles,name'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $employee->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        if (!empty($validated['password'])) {
            $employee->update(['password' => Hash::make($validated['password'])]);
        }

        $employee->syncRoles([$validated['role']]);

        return redirect()->route('employees.index')
            ->with('success', 'Karyawan berhasil diperbarui.');
    }

    /**
     * Remove the specified employee
     */
    public function destroy(Request $request, User $employee)
    {
        $user = $request->user();

        if ($employee->store_id !== $user->store_id) {
            abort(403);
        }

        // Prevent deleting self
        if ($employee->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $employee->delete();

        return redirect()->route('employees.index')
            ->with('success', 'Karyawan berhasil dihapus.');
    }

    /**
     * Toggle employee active status
     */
    public function toggleStatus(Request $request, User $employee)
    {
        $user = $request->user();

        if ($employee->store_id !== $user->store_id) {
            abort(403);
        }

        $employee->update(['is_active' => !$employee->is_active]);

        return back()->with('success', 'Status karyawan berhasil diubah.');
    }
}
