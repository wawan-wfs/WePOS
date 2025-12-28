<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Display notifications
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $notifications = Notification::where('store_id', $user->store_id)
            ->orderBy('created_at', 'desc')
            ->take(50)
            ->get()
            ->map(fn($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'read' => $n->read,
                'created_at' => $n->created_at->toISOString(),
                'action_url' => $n->action_url,
            ]);

        $unreadCount = Notification::where('store_id', $user->store_id)
            ->unread()
            ->count();

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    /**
     * Mark notification as read
     */
    public function markRead(Request $request, Notification $notification)
    {
        $user = $request->user();

        // Verify ownership
        if ($notification->store_id !== $user->store_id) {
            abort(403);
        }

        $notification->markAsRead();

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    /**
     * Mark all as read
     */
    public function markAllRead(Request $request)
    {
        $user = $request->user();

        Notification::where('store_id', $user->store_id)
            ->unread()
            ->update([
                'read' => true,
                'read_at' => now(),
            ]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /**
     * Delete notification
     */
    public function destroy(Request $request, Notification $notification)
    {
        $user = $request->user();

        // Verify ownership
        if ($notification->store_id !== $user->store_id) {
            abort(403);
        }

        $notification->delete();

        return back()->with('success', 'Notifikasi dihapus.');
    }

    /**
     * Create a notification (helper for internal use)
     */
    public static function create(int $storeId, string $type, string $title, string $message, ?string $actionUrl = null, ?int $userId = null): Notification
    {
        return Notification::create([
            'store_id' => $storeId,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
        ]);
    }
}
