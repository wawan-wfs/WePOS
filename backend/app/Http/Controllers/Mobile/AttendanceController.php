<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController
{
    public function __construct(private readonly AttendanceService $attendance)
    {
    }

    public function employees(Request $request): JsonResponse
    {
        $actor = $request->user();

        return $this->json([
            'data' => $this->attendance->activeRoster((int) $actor->store_id),
        ]);
    }

    public function pin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'digits:6'],
            'mode' => ['required', 'in:in,out'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        $staff = User::findActiveByPin((int) $actor->store_id, $validated['pin']);

        if (!$staff) {
            return $this->json([
                'message' => 'PIN 6 digit tidak valid untuk karyawan aktif toko ini.',
            ], 422);
        }

        $res = $this->attendance->clockForStaff(
            $staff,
            (int) $actor->store_id,
            $validated['mode'],
            'pin',
            $validated['notes'] ?? null,
            null,
            null,
            'mobile',
        );

        if (!$res['ok']) {
            return $this->json(['message' => $res['message']], $res['status']);
        }

        return $this->json([
            'data' => $this->attendance->serialize($res['attendance'], $staff),
        ], $res['status']);
    }

    public function enrollFace(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['nullable', 'digits:6'],
            'employee_id' => ['nullable', 'integer'],
            'descriptor' => ['required', 'array', 'min:16', 'max:512'],
            'descriptor.*' => ['required', 'numeric'],
            'photo' => ['nullable', 'string', 'max:3000000'],
        ]);

        $actor = $request->user();
        $storeId = (int) $actor->store_id;
        $staff = null;

        if (!empty($validated['employee_id']) && ($actor->can('manage_users') || (int) $validated['employee_id'] === $actor->id)) {
            $staff = User::where('store_id', $storeId)->where('is_active', true)->find((int) $validated['employee_id']);
        } elseif (!empty($validated['pin'])) {
            $staff = User::findActiveByPin($storeId, $validated['pin']);
        }

        if (!$staff) {
            return $this->json([
                'message' => 'Karyawan tidak valid atau PIN 6 digit salah.',
            ], 422);
        }

        $updated = $this->attendance->enrollFace($staff, $validated['descriptor'], $validated['photo'] ?? null);

        return $this->json([
            'data' => [
                'id' => $updated->id,
                'name' => $updated->name,
                'has_face' => $updated->hasFace(),
                'face_photo' => $updated->face_photo,
            ],
        ]);
    }

    public function face(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:in,out'],
            'employee_id' => ['nullable', 'integer'],
            'descriptor' => ['nullable', 'array', 'min:16', 'max:512'],
            'descriptor.*' => ['required', 'numeric'],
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
                return $this->json([
                    'message' => 'Wajah belum dikenali untuk karyawan aktif toko ini.',
                ], 422);
            }
            $staff = $matched['user'];
            $score = $matched['score'];
        } elseif (!empty($validated['employee_id'])) {
            $staff = User::where('store_id', $storeId)->where('is_active', true)->find((int) $validated['employee_id']);
        }

        if (!$staff) {
            return $this->json([
                'message' => 'Karyawan atau data wajah tidak valid.',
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
            'mobile',
        );

        if (!$res['ok']) {
            return $this->json(['message' => $res['message']], $res['status']);
        }

        return $this->json([
            'data' => $this->attendance->serialize($res['attendance'], $staff),
        ], $res['status']);
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store, private');
    }
}
