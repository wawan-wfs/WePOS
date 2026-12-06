<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\Period;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $storeId = (int) $user->store_id;
        $period = Period::fromRequest($request, 'month');

        $records = StaffAttendance::where('store_id', $storeId)
            ->with('user:id,name')
            ->latest('clock_in_at')
            ->limit(60)
            ->get()
            ->map(function ($a) {
                /** @var StaffAttendance $a */
                return [
                    'id' => $a->id,
                    'user_id' => $a->user_id,
                    'user_name' => $a->user?->name ?? '—',
                    'clock_in_at' => $a->clock_in_at?->toIso8601String(),
                    'clock_out_at' => $a->clock_out_at?->toIso8601String(),
                    'duration_minutes' => $a->durationMinutes(),
                    'method' => $a->method,
                    'match_score' => $a->match_score !== null ? (float) $a->match_score : null,
                    'photo_path' => $a->photo_path,
                    'notes' => $a->notes,
                ];
            });

        $salesByUser = Order::where('store_id', $storeId)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->select('user_id', DB::raw('COUNT(*) as orders_count'), DB::raw('COALESCE(SUM(total), 0) as net_sales'))
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $commissions = User::where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'commission_rate', 'pin_hash', 'face_descriptor'])
            ->map(function ($u) use ($salesByUser) {
                /** @var User $u */
                $row = $salesByUser->get($u->id);
                $netSales = (float) ($row->net_sales ?? 0);
                $rate = (float) ($u->commission_rate ?? 0);

                return [
                    'user_id' => $u->id,
                    'name' => $u->name,
                    'has_pin' => $u->hasPin(),
                    'has_face' => $u->hasFace(),
                    'orders_count' => (int) ($row->orders_count ?? 0),
                    'net_sales' => $netSales,
                    'commission_rate' => $rate,
                    'commission_earned' => round($netSales * ($rate / 100)),
                ];
            })
            ->values();

        return Inertia::render('Attendance/Index', [
            'records' => $records,
            'commissions' => $commissions,
            'period' => $period->key,
            'range' => [
                'from' => $period->start->toDateString(),
                'to' => $period->end->toDateString(),
            ],
        ]);
    }

    public function kiosk(Request $request): Response
    {
        $user = $request->user();
        $storeId = (int) $user->store_id;

        $recent = StaffAttendance::where('store_id', $storeId)
            ->with('user:id,name')
            ->latest('clock_in_at')
            ->limit(12)
            ->get()
            ->map(function ($a) {
                /** @var StaffAttendance $a */
                return [
                    'id' => $a->id,
                    'user_id' => $a->user_id,
                    'user_name' => $a->user?->name ?? '—',
                    'clock_in_at' => $a->clock_in_at?->toIso8601String(),
                    'clock_out_at' => $a->clock_out_at?->toIso8601String(),
                    'duration_minutes' => $a->durationMinutes(),
                    'method' => $a->method,
                    'match_score' => $a->match_score !== null ? (float) $a->match_score : null,
                    'photo_path' => $a->photo_path,
                    'notes' => $a->notes,
                ];
            });

        return Inertia::render('Attendance/Kiosk', [
            'staffList' => $this->attendance->activeRoster($storeId),
            'recentRecords' => $recent,
            'canManageUsers' => $user->can('manage_users'),
        ]);
    }

    public function clock(Request $request)
    {
        $validated = $request->validate([
            'pin' => ['required', 'digits:6'],
            'mode' => ['required', 'in:in,out'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        $staff = User::findActiveByPin((int) $actor->store_id, $validated['pin']);

        if (!$staff) {
            $msg = 'PIN 6 digit tidak dikenali untuk karyawan aktif di outlet ini.';
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->withErrors(['pin' => $msg]);
        }

        $res = $this->attendance->clockForStaff(
            $staff,
            (int) $actor->store_id,
            $validated['mode'],
            'pin',
            $validated['notes'] ?? null,
        );

        if (!$res['ok']) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $res['message']], $res['status'])
                : back()->with('error', $res['message']);
        }

        return $request->wantsJson()
            ? response()->json([
                'success' => true,
                'message' => $res['message'],
                'attendance' => $this->attendance->serialize($res['attendance'], $staff),
            ], $res['status'])
            : back()->with('success', $res['message']);
    }

    public function enrollFace(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['nullable', 'digits:6'],
            'user_id' => ['nullable', 'integer'],
            'descriptor' => ['required', 'array', 'min:16', 'max:512'],
            'descriptor.*' => ['required', 'numeric'],
            'photo' => ['nullable', 'string', 'max:3000000'],
        ]);

        $actor = $request->user();
        $storeId = (int) $actor->store_id;
        $staff = null;

        if (!empty($validated['user_id']) && $actor->can('manage_users')) {
            $staff = User::where('store_id', $storeId)->where('is_active', true)->find((int) $validated['user_id']);
        } elseif (!empty($validated['pin'])) {
            $staff = User::findActiveByPin($storeId, $validated['pin']);
        }

        if (!$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Karyawan tidak ditemukan atau PIN 6 digit tidak valid.',
            ], 422);
        }

        $updated = $this->attendance->enrollFace($staff, $validated['descriptor'], $validated['photo'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Wajah {$updated->name} berhasil didaftarkan untuk Face Recognition.",
            'staff' => [
                'id' => $updated->id,
                'name' => $updated->name,
                'has_face' => $updated->hasFace(),
                'face_photo' => $updated->face_photo,
            ],
        ]);
    }

    public function clockFace(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:in,out'],
            'descriptor' => ['nullable', 'array', 'min:16', 'max:512'],
            'descriptor.*' => ['required', 'numeric'],
            'employee_id' => ['nullable', 'integer'],
            'match_score' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'photo' => ['nullable', 'string', 'max:3000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        $storeId = (int) $actor->store_id;
        $staff = null;
        $score = isset($validated['match_score']) ? (float) $validated['match_score'] : null;

        if (!empty($validated['descriptor'])) {
            $matched = User::findActiveByFace($storeId, $validated['descriptor']);
            if (!$matched) {
                return response()->json([
                    'success' => false,
                    'message' => 'Wajah belum dikenali. Pastikan pencahayaan cukup atau daftarkan wajah terlebih dahulu.',
                ], 422);
            }
            $staff = $matched['user'];
            $score = $matched['score'];
        } elseif (!empty($validated['employee_id'])) {
            $staff = User::where('store_id', $storeId)->where('is_active', true)->find((int) $validated['employee_id']);
            if (!$staff) {
                return response()->json([
                    'success' => false,
                    'message' => 'Karyawan tidak ditemukan atau nonaktif di outlet ini.',
                ], 422);
            }
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Kirimkan data wajah (descriptor) atau pilih karyawan.',
            ], 422);
        }

        $res = $this->attendance->clockForStaff(
            $staff,
            $storeId,
            $validated['mode'],
            'face',
            $validated['notes'] ?? null,
            $validated['photo'] ?? null,
            $score,
            'kiosk',
        );

        if (!$res['ok']) {
            return response()->json(['success' => false, 'message' => $res['message']], $res['status']);
        }

        return response()->json([
            'success' => true,
            'message' => $res['message'],
            'staff' => [
                'id' => $staff->id,
                'name' => $staff->name,
            ],
            'match_score' => $score,
            'attendance' => $this->attendance->serialize($res['attendance'], $staff),
        ], $res['status']);
    }
}
