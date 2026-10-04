<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes human-readable audit entries shown on the Activity Log page.
 * Never throws: auditing must not break a sale.
 */
class ActivityLogger
{
    public static function log(
        string $type,
        string $action,
        string $description,
        ?Model $subject = null,
        array $properties = [],
        ?User $user = null,
        ?int $storeId = null,
    ): ?ActivityLog {
        try {
            $user ??= Auth::user();
            $storeId ??= $user?->store_id ?? ($subject->store_id ?? null);

            if ($storeId === null) {
                return null;
            }

            return ActivityLog::create([
                'store_id' => $storeId,
                'user_id' => $user?->id,
                'type' => $type,
                'action' => $action,
                'description' => $description,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'subject_name' => $subject ? self::subjectName($subject) : null,
                'properties' => $properties ?: null,
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function subjectName(Model $subject): ?string
    {
        foreach (['order_number', 'po_number', 'name', 'description', 'code', 'title'] as $field) {
            $value = $subject->getAttribute($field);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return $subject->getKey() ? '#'.$subject->getKey() : null;
    }
}
