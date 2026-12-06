<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter by role
        if ($role = $request->input('role')) {
            $query->whereHas('roles', fn($q) => $q->where('name', $role));
        }

        // Filter by status
        if (in_array($request->input('is_active'), ['true', 'false'], true)) {
            $query->where('is_active', $request->input('is_active') === 'true');
        }

        $employees = $query->orderBy('name')
            ->paginate(20)
            ->through(function (User $emp) {
                $arr = $emp->toArray();
                $arr['has_pin'] = $emp->hasPin();
                return $arr;
            })
            ->withQueryString();

        $roles = Role::where('guard_name', 'web')->get(['id', 'name']);

        $all = fn () => User::where('store_id', $user->store_id);
        $stats = [
            'total' => $all()->count(),
            'active' => $all()->where('is_active', true)->count(),
            'inactive' => $all()->where('is_active', false)->count(),
            'by_role' => Role::where('guard_name', 'web')->withCount(['users' => fn ($q) => $q->where('store_id', $user->store_id)])->get()->pluck('users_count', 'name'),
        ];

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'roles' => $roles,
            'stats' => $stats,
            'intent' => $request->boolean('new') ? 'new' : null,
            'editId' => $request->integer('edit') ?: null,
            'canAssignOwner' => $user->hasRole('owner'),
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $request->input('role', ''),
                'is_active' => $request->input('is_active', ''),
            ],
        ]);
    }

    /**
     * Creating happens in a modal on the list; keep the old URL working.
     */
    public function create()
    {
        return redirect()->route('employees.index', ['new' => 1]);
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
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        $user = $request->user();

        if ($validated['role'] === 'owner' && !$user->hasRole('owner')) {
            return back()->withErrors(['role' => 'Hanya pemilik yang dapat membuat akun pemilik.']);
        }

        $employee = User::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'commission_rate' => $validated['commission_rate'] ?? 0,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $employee->assignRole($validated['role']);

        return redirect()->route('employees.index')
            ->with('success', 'Karyawan berhasil ditambahkan.');
    }

    /**
     * Editing happens in a modal on the list; keep the old URL working.
     */
    public function edit(Request $request, User $employee)
    {
        abort_unless($employee->store_id === $request->user()->store_id, 403);

        return redirect()->route('employees.index', ['edit' => $employee->id]);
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
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        if ($error = $this->guardOwnerChanges($user, $employee, $validated['role'], $validated['is_active'] ?? true)) {
            return back()->with('error', $error);
        }

        $employee->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'commission_rate' => $validated['commission_rate'] ?? $employee->commission_rate ?? 0,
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

        if ($employee->hasRole('owner') && !$user->hasRole('owner')) {
            return back()->with('error', 'Hanya pemilik yang dapat menghapus akun pemilik.');
        }

        if ($employee->hasRole('owner') && $this->isLastActiveOwner($employee)) {
            return back()->with('error', 'Tidak bisa menghapus pemilik terakhir yang aktif.');
        }

        DB::transaction(function () use ($employee) {
            $employee->update(['is_active' => false]);
            DB::table('mobile_tokens')->where('user_id', $employee->id)->delete();
            $employee->delete();
        });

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

        if ($employee->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        if ($employee->hasRole('owner') && $employee->is_active) {
            if (!$user->hasRole('owner')) {
                return back()->with('error', 'Hanya pemilik yang dapat menonaktifkan akun pemilik.');
            }
            if ($this->isLastActiveOwner($employee)) {
                return back()->with('error', 'Tidak bisa menonaktifkan pemilik terakhir yang aktif.');
            }
        }

        $employee->update(['is_active' => !$employee->is_active]);

        if (!$employee->is_active) {
            DB::table('mobile_tokens')->where('user_id', $employee->id)->delete();
        }

        return back()->with('success', $employee->is_active ? 'Karyawan diaktifkan.' : 'Karyawan dinonaktifkan.');
    }

    /**
     * Set or clear a 6-digit supervisor PIN for an employee.
     */
    public function setPin(Request $request, User $employee)
    {
        $user = $request->user();
        abort_unless($employee->store_id === $user->store_id, 403);

        if ($employee->hasRole('owner') && !$user->hasRole('owner')) {
            return back()->with('error', 'Hanya pemilik yang dapat mengubah PIN akun pemilik.');
        }

        $validated = $request->validate([
            'pin' => ['nullable', 'digits:6'],
        ]);

        $pin = $validated['pin'] ?? null;
        $employee->update([
            'pin_hash' => $pin ? Hash::make($pin) : null,
        ]);

        ActivityLogger::log('employee', 'pin_updated', $pin ? "Mengatur PIN supervisor {$employee->name}" : "Menghapus PIN supervisor {$employee->name}", $employee, [], $user);

        return back()->with('success', $pin ? "PIN supervisor {$employee->name} berhasil disimpan." : "PIN supervisor {$employee->name} dihapus.");
    }

    /**
     * Owner accounts are protected: only an owner may promote to / edit / demote one, you cannot
     * demote or deactivate yourself, and the store must always keep one active owner.
     */
    private function guardOwnerChanges(User $actor, User $target, string $newRole, bool $willBeActive): ?string
    {
        $targetIsOwner = $target->hasRole('owner');
        $actorIsOwner = $actor->hasRole('owner');

        if (($targetIsOwner || $newRole === 'owner') && !$actorIsOwner) {
            return 'Hanya pemilik yang dapat mengubah atau membuat akun pemilik.';
        }

        if ($target->id === $actor->id) {
            if ($newRole !== $actor->roles->first()?->name) {
                return 'Anda tidak dapat mengubah peran akun sendiri.';
            }
            if (!$willBeActive) {
                return 'Anda tidak dapat menonaktifkan akun sendiri.';
            }
        }

        if ($targetIsOwner && ($newRole !== 'owner' || !$willBeActive) && $this->isLastActiveOwner($target)) {
            return 'Toko harus memiliki minimal satu pemilik aktif.';
        }

        return null;
    }

    private function isLastActiveOwner(User $owner): bool
    {
        return User::where('store_id', $owner->store_id)
            ->where('is_active', true)
            ->where('id', '!=', $owner->id)
            ->role('owner')
            ->doesntExist();
    }
}
