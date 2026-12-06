<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $unreadNotifications = 0;
        $kitchenQueue = 0;

        if ($user) {
            $unreadNotifications = \App\Models\Notification::where('store_id', $user->store_id)
                ->where('read', false)
                ->count();

            // Sidebar badge: orders waiting for / being prepared by the kitchen
            $kitchenQueue = \App\Models\Order::where('store_id', $user->store_id)
                ->whereIn('status', ['pending', 'processing'])
                ->count();
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar' => $user->avatar,
                    'roles' => $user->roles->map(fn($role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                    ])->values()->toArray(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->toArray(),
                ] : null,
            ],
            'store' => $user?->store ? [
                'id' => $user->store->id,
                'name' => $user->store->name,
                'currency' => $user->store->currency,
                'settings' => $user->store->settings,
            ] : null,
            'stores' => $user
                ? $user->accessibleStores()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->all()
                : [],
            'notifications' => [
                'unreadCount' => $unreadNotifications,
            ],
            'counts' => [
                'kitchen' => $kitchenQueue,
                'notifications' => $unreadNotifications,
            ],
            'flash' => [
                'success' => fn() => $request->session()->get('success'),
                'error' => fn() => $request->session()->get('error'),
                'warning' => fn() => $request->session()->get('warning'),
                'info' => fn() => $request->session()->get('info'),
                'selfOrder' => fn() => $request->session()->get('self_order'),
            ],
            'ziggy' => fn() => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
