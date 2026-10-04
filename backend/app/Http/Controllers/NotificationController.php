<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Display notifications (filterable by type / unread, paginated)
     */
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;
        $type = (string) $request->query('type', '');
        $unreadOnly = $request->boolean('unread');

        $notifications = Notification::where('store_id', $storeId)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($unreadOnly, fn ($q) => $q->where('read', false))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString()
            ->through(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'read' => (bool) $n->read,
                'created_at' => $n->created_at->toISOString(),
                'action_url' => $n->action_url,
            ]);

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
            'unreadCount' => Notification::where('store_id', $storeId)->unread()->count(),
            'typeCounts' => Notification::where('store_id', $storeId)->selectRaw('type, COUNT(*) as c')->groupBy('type')->pluck('c', 'type'),
            'readCount' => Notification::where('store_id', $storeId)->where('read', true)->count(),
            'filters' => ['type' => $type, 'unread' => $unreadOnly ? '1' : ''],
        ]);
    }

    /**
     * Delete everything that has already been read
     */
    public function clearRead(Request $request)
    {
        $deleted = Notification::where('store_id', $request->user()->store_id)->where('read', true)->delete();

        return back()->with('success', $deleted ? "{$deleted} notifikasi dibersihkan." : 'Tidak ada notifikasi yang sudah dibaca.');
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
