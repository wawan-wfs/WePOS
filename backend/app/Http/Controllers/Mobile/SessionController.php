<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\MobileTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

class SessionController
{
    public function store(Request $request, MobileTokens $tokens): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $user = (new Timebox)->call(function () use ($input): ?User {
            $matches = User::with('store')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($input['email']))])
                ->limit(2)->get();
            $candidate = $matches->count() === 1 ? $matches->first() : null;
            $validPassword = $candidate && Hash::check($input['password'], $candidate->password);

            return $validPassword && $candidate->is_active && $candidate->store?->is_active ? $candidate : null;
        }, 250_000);

        if (! $user) {
            return response()->json(['message' => 'Email, kata sandi, atau akun tidak valid.'], 401)
                ->header('Cache-Control', 'no-store, private');
        }

        return response()->json([
            'token' => $tokens->issue($user),
            'token_type' => 'Bearer',
            'expires_in' => MobileTokens::LIFETIME_SECONDS,
            'user' => $this->profile($user),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()))
            ->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, MobileTokens $tokens): Response
    {
        $tokens->revoke($request);

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roles->first()?->name,
            'is_owner' => $user->hasRole('owner'),
            'store_id' => $user->store_id,
            'store_name' => $user->store->name,
            'can_view_reports' => $user->checkPermissionTo('view_reports', 'web'),
            'can_view_inventory' => $user->checkPermissionTo('view_inventory', 'web'),
        ];
    }
}
