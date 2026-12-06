<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /** Types shown in the filter bar (any other type still lists under "Semua"). */
    private const TYPES = ['order', 'product', 'stock', 'inventory', 'shift', 'employee', 'customer', 'discount', 'purchase', 'reservation', 'expense', 'settings', 'backup', 'auth'];

    /**
     * Display the audit trail for the store (newest first, paginated).
     */
    public function index(Request $request): Response
    {
        $storeId = $request->user()->store_id;
        $filter = (string) $request->get('type', '');
        $search = trim((string) $request->get('search', ''));

        $query = ActivityLog::forStore($storeId)->with('user:id,name');

        if ($filter !== '' && in_array($filter, self::TYPES, true)) {
            $query->where('type', $filter);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('subject_name', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString();

        $activities = $paginator->through(fn (ActivityLog $a) => [
            'id' => $a->id,
            'type' => $a->type,
            'action' => $a->action,
            'description' => $a->description,
            'subject_type' => $a->subject_type,
            'subject_id' => $a->subject_id,
            'subject_name' => $a->subject_name,
            'causer_name' => $a->user?->name ?? 'Sistem',
            'causer_id' => $a->user_id,
            'properties' => $a->properties ?? [],
            'created_at' => $a->created_at->toISOString(),
        ]);

        $counts = ActivityLog::forStore($storeId)
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return Inertia::render('ActivityLog/Index', [
            'activities' => $activities,
            'activityTypes' => self::TYPES,
            'typeCounts' => $counts,
            'currentFilter' => $filter,
            'search' => $search,
        ]);
    }
}
