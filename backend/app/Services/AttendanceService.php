<?php

namespace App\Services;

use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shared attendance, PIN/face verification, selfie proof storage, and enrollment workflows
 * used by both Web Kiosk and Mobile API v1 controllers.
 */
class AttendanceService
{
    /**
     * Record clock-in or clock-out for a resolved staff user.
     *
     * @return array{ok: true, status: int, message: string, attendance: StaffAttendance}|array{ok: false, status: int, message: string}
     */
    public function clockForStaff(User $staff, int $storeId, string $mode, string $method, ?string $notes = null, ?string $photoData = null, ?float $matchScore = null, string $sourceLabel = ''): array
    {
        $suffix = $sourceLabel !== '' ? " ({$sourceLabel})" : '';

        if ($mode === 'in') {
            $alreadyOpen = StaffAttendance::where('store_id', $storeId)
                ->where('user_id', $staff->id)
                ->whereNull('clock_out_at')
                ->exists();

            if ($alreadyOpen) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => "{$staff->name} sudah clock-in dan belum clock-out.",
                ];
            }

            $photoPath = $this->storeSelfie($photoData, 'attendance', "att_{$staff->id}");

            $attendance = StaffAttendance::create([
                'store_id' => $storeId,
                'user_id' => $staff->id,
                'clock_in_at' => now(),
                'method' => $method,
                'notes' => $notes,
                'photo_path' => $photoPath,
                'match_score' => $matchScore,
            ]);

            ActivityLogger::log('attendance', 'clock_in', "{$staff->name} absen masuk{$suffix}", $attendance, [
                'method' => $method,
                'match_score' => $matchScore,
            ], $staff);

            return [
                'ok' => true,
                'status' => 201,
                'message' => "{$staff->name} berhasil absen masuk.",
                'attendance' => $attendance,
            ];
        }

        $open = StaffAttendance::where('store_id', $storeId)
            ->where('user_id', $staff->id)
            ->whereNull('clock_out_at')
            ->latest('clock_in_at')
            ->first();

        if (!$open) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => "{$staff->name} belum absen masuk hari ini.",
            ];
        }

        $photoPath = $this->storeSelfie($photoData, 'attendance', "att_out_{$staff->id}") ?? $open->photo_path;

        $open->update([
            'clock_out_at' => now(),
            'notes' => $notes ?? $open->notes,
            'photo_path' => $photoPath,
            'match_score' => $matchScore ?? $open->match_score,
        ]);

        ActivityLogger::log('attendance', 'clock_out', "{$staff->name} absen keluar{$suffix}", $open, [
            'method' => $method,
            'duration_minutes' => $open->durationMinutes(),
            'match_score' => $matchScore,
        ], $staff);

        return [
            'ok' => true,
            'status' => 200,
            'message' => "{$staff->name} berhasil absen keluar.",
            'attendance' => $open->fresh(),
        ];
    }

    /**
     * Save face recognition descriptor + optional reference portrait for a staff member.
     *
     * @param  array<int, float|int>  $descriptor
     */
    public function enrollFace(User $staff, array $descriptor, ?string $photoData = null): User
    {
        $vector = array_map(static fn ($v) => round((float) $v, 6), array_values($descriptor));
        $photoPath = $this->storeSelfie($photoData, 'faces', "face_{$staff->id}");

        $staff->fill([
            'face_descriptor' => $vector,
            'face_photo' => $photoPath ?? $staff->face_photo,
        ])->save();

        ActivityLogger::log('attendance', 'face_enrolled', "Mendaftarkan wajah {$staff->name}", $staff, [], $staff);

        return $staff->fresh();
    }

    /**
     * Decode a base64 image data URL and persist it on the public disk.
     */
    public function storeSelfie(?string $dataUrl, string $directory, string $prefix): ?string
    {
        if (!is_string($dataUrl) || trim($dataUrl) === '') {
            return null;
        }

        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/i', trim($dataUrl), $matches)) {
            return null;
        }

        $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > 2 * 1024 * 1024) {
            return null;
        }

        $filename = trim($directory, '/').'/'.$prefix.'_'.now()->format('YmdHis').'_'.Str::random(5).'.'.$ext;
        Storage::disk('public')->put($filename, $binary);

        return $filename;
    }

    /**
     * Serialize an attendance record consistently across Web, Kiosk, and Mobile API.
     *
     * @return array<string, mixed>
     */
    public function serialize(StaffAttendance $a, User $staff): array
    {
        return [
            'id' => $a->id,
            'user_id' => $a->user_id,
            'user_name' => $staff->name,
            'clock_in_at' => $a->clock_in_at?->toIso8601String(),
            'clock_out_at' => $a->clock_out_at?->toIso8601String(),
            'duration_minutes' => $a->durationMinutes(),
            'method' => $a->method,
            'match_score' => $a->match_score !== null ? (float) $a->match_score : null,
            'photo_path' => $a->photo_path,
            'notes' => $a->notes,
        ];
    }

    /**
     * Active store staff roster with PIN/face enrollment and current shift-in status.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function activeRoster(int $storeId)
    {
        $openUserIds = StaffAttendance::where('store_id', $storeId)
            ->whereNull('clock_out_at')
            ->pluck('user_id')
            ->flip();

        return User::where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'pin_hash', 'face_descriptor', 'face_photo'])
            ->map(function ($u) use ($openUserIds) {
                /** @var User $u */
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'has_pin' => $u->hasPin(),
                    'has_face' => $u->hasFace(),
                    'face_photo' => $u->face_photo,
                    'is_clocked_in' => $openUserIds->has($u->id),
                ];
            })
            ->values();
    }
}
