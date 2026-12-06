<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Resolves the reporting window from a request (`period` preset or custom `from`/`to`)
 * and the immediately preceding window of equal length (for "vs previous" comparisons).
 */
class Period
{
    public function __construct(
        public readonly string $key,
        public readonly Carbon $start,
        public readonly Carbon $end,
        public readonly Carbon $previousStart,
        public readonly Carbon $previousEnd,
    ) {
    }

    public static function fromRequest(Request $request, string $default = 'today'): self
    {
        $key = (string) $request->get('period', $default);

        if ($request->filled('from') || $request->filled('to')) {
            $start = self::parseDate($request->get('from'), now()->startOfMonth())->startOfDay();
            $end = self::parseDate($request->get('to'), now())->endOfDay();
            if ($end->lt($start)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return self::build('custom', $start, $end);
        }

        [$start, $end] = match ($key) {
            'yesterday' => [today()->subDay(), today()->subDay()->endOfDay()],
            'week' => [now()->startOfWeek(), now()->endOfDay()],
            '7days' => [today()->subDays(6), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfDay()],
            '30days' => [today()->subDays(29), now()->endOfDay()],
            'year' => [now()->startOfYear(), now()->endOfDay()],
            default => [today(), now()->endOfDay()],
        };

        if (!in_array($key, ['today', 'yesterday', 'week', '7days', 'month', '30days', 'year'], true)) {
            $key = 'today';
        }

        return self::build($key, $start->copy()->startOfDay(), $end);
    }

    private static function parseDate(mixed $value, Carbon $fallback): Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return $fallback->copy();
        }

        try {
            return Carbon::parse(trim($value));
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }

    private static function build(string $key, Carbon $start, Carbon $end): self
    {
        $days = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $previousEnd = $start->copy()->subSecond();
        $previousStart = $start->copy()->subDays($days);

        return new self($key, $start, $end, $previousStart, $previousEnd);
    }

    public function days(): int
    {
        return max(1, (int) $this->start->copy()->startOfDay()->diffInDays($this->end->copy()->startOfDay()) + 1);
    }
}
