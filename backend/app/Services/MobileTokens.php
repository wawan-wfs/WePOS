<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MobileTokens
{
    public const LIFETIME_SECONDS = 43200;

    public function issue(User $user): string
    {
        $plain = bin2hex(random_bytes(32));

        DB::table('mobile_tokens')->insert([
            'user_id' => $user->id,
            'store_id' => $user->store_id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addSeconds(self::LIFETIME_SECONDS),
            'created_at' => now(),
        ]);

        return $plain;
    }

    public function resolve(Request $request): ?User
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || ! preg_match('/\A[a-f0-9]{64}\z/', $plain)) {
            return null;
        }

        $token = DB::table('mobile_tokens')
            ->where('token_hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();

        if (! $token) {
            return null;
        }

        $user = User::with('store')->find($token->user_id);
        if (! $user?->is_active || ! $user->store?->is_active || (int) $user->store_id !== (int) $token->store_id) {
            return null;
        }

        $request->attributes->set('wepos.mobile_token_id', $token->id);

        return $user;
    }

    public function revoke(Request $request): void
    {
        DB::table('mobile_tokens')
            ->where('id', $request->attributes->get('wepos.mobile_token_id'))
            ->where('user_id', $request->user()->id)
            ->delete();
    }
}
