<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\Table;
use App\Models\Notification;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    /**
     * Display reservations calendar
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $date = $request->query('date');
        try {
            $date = $date ? Carbon::parse($date)->format('Y-m-d') : today()->format('Y-m-d');
        } catch (\Throwable) {
            $date = today()->format('Y-m-d');
        }

        $reservations = Reservation::where('store_id', $user->store_id)
            ->whereDate('date', $date)
            ->with('table')
            ->orderBy('time')
            ->get()
            ->map(fn($r) => [
                'id' => $r->id,
                'customer_name' => $r->customer_name,
                'customer_phone' => $r->customer_phone,
                'date' => $r->date->format('Y-m-d'),
                'time' => $r->time->format('H:i'),
                'end_time' => $r->time->copy()->addHours((int) ($r->duration ?: 2))->format('H:i'),
                'duration' => $r->duration,
                'party_size' => $r->party_size,
                'table_id' => $r->table_id,
                'table_name' => $r->table?->name ?? '-',
                'status' => $r->status,
                'notes' => $r->notes,
                'created_at' => $r->created_at->toISOString(),
            ]);

        // Tables for selection
        $tables = Table::where('store_id', $user->store_id)
            ->active()
            ->get(['id', 'name', 'capacity']);

        // Time slots
        $timeSlots = [];
        for ($h = 10; $h <= 21; $h++) {
            $timeSlots[] = sprintf('%02d:00', $h);
            $timeSlots[] = sprintf('%02d:30', $h);
        }

        // Stats (cancelled / no-show bookings do not occupy anything)
        $live = $reservations->whereIn('status', ['pending', 'confirmed', 'completed']);
        $stats = [
            'today' => $live->count(),
            'pending' => $reservations->where('status', 'pending')->count(),
            'confirmed' => $reservations->where('status', 'confirmed')->count(),
            'total_guests' => $live->sum('party_size'),
        ];

        // Booking counts for a 7-day strip centred on the selected date
        $center = Carbon::parse($date);
        $from = $center->copy()->subDays(3)->startOfDay();
        $to = $center->copy()->addDays(3)->startOfDay();
        $counts = Reservation::where('store_id', $user->store_id)
            ->whereDate('date', '>=', $from->format('Y-m-d'))
            ->whereDate('date', '<=', $to->format('Y-m-d'))
            ->whereIn('status', ['pending', 'confirmed'])
            ->get(['date'])
            ->groupBy(fn ($r) => $r->date->format('Y-m-d'))
            ->map->count();

        $strip = collect(range(0, 6))->map(function ($i) use ($from, $counts) {
            $d = $from->copy()->addDays($i);

            return [
                'date' => $d->format('Y-m-d'),
                'day' => $d->locale('id')->translatedFormat('D'),
                'dom' => $d->format('j'),
                'count' => (int) ($counts[$d->format('Y-m-d')] ?? 0),
                'is_today' => $d->isToday(),
            ];
        })->values();

        return Inertia::render('Reservations/Index', [
            'reservations' => $reservations,
            'tables' => $tables,
            'timeSlots' => $timeSlots,
            'selectedDate' => $date,
            'stats' => $stats,
            'strip' => $strip,
        ]);
    }

    /**
     * Store a new reservation
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'integer', 'min:1', 'max:5'],
            'party_size' => ['required', 'integer', 'min:1', 'max:30'],
            'table_id' => ['required', 'exists:restaurant_tables,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        $table = Table::where('store_id', $user->store_id)->find($validated['table_id']);
        if (!$table) {
            return back()->withErrors(['table_id' => 'Meja tidak ditemukan.']);
        }

        if ($validated['party_size'] > $table->capacity) {
            return back()->withErrors(['party_size' => "{$table->name} hanya muat {$table->capacity} orang."]);
        }

        $start = Carbon::parse("{$validated['date']} {$validated['time']}");
        if ($start->isPast()) {
            return back()->withErrors(['time' => 'Waktu reservasi sudah lewat.']);
        }
        $end = $start->copy()->addHours((int) $validated['duration']);

        // Overlap check against live reservations of the same table that day
        $clash = Reservation::where('store_id', $user->store_id)
            ->where('table_id', $table->id)
            ->whereDate('date', $validated['date'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->get()
            ->first(function (Reservation $r) use ($start, $end) {
                $rStart = $r->date->copy()->setTimeFromTimeString($r->time->format('H:i:s'));
                $rEnd = $rStart->copy()->addHours($r->duration ?: 2);

                return $start->lt($rEnd) && $end->gt($rStart);
            });

        if ($clash) {
            return back()->withErrors([
                'table_id' => "{$table->name} sudah dipesan pukul {$clash->time->format('H:i')} oleh {$clash->customer_name}.",
            ]);
        }

        $reservation = Reservation::create([
            'store_id' => $user->store_id,
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'],
            'date' => $validated['date'],
            'time' => $validated['time'].':00',
            'duration' => (int) $validated['duration'],
            'party_size' => (int) $validated['party_size'],
            'table_id' => $table->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLogger::log('reservation', 'created', "Reservasi {$reservation->customer_name} ({$table->name}, {$validated['time']})", $reservation, [], $user);

        Notification::create([
            'store_id' => $user->store_id,
            'type' => 'reservation',
            'title' => 'Reservasi baru',
            'message' => "{$reservation->customer_name} • {$table->name} • {$start->locale('id')->translatedFormat('D, d M')} {$validated['time']} • {$reservation->party_size} orang",
            'action_url' => '/reservations?date='.$validated['date'],
        ]);

        return back()->with('success', 'Reservasi berhasil dibuat.');
    }

    /**
     * Update reservation status
     */
    public function updateStatus(Request $request, Reservation $reservation)
    {
        abort_unless($reservation->store_id === $request->user()->store_id, 403);

        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,cancelled,completed,no_show'],
        ]);

        $reservation->update(['status' => $validated['status']]);

        ActivityLogger::log('reservation', 'status', "Reservasi {$reservation->customer_name} → {$validated['status']}", $reservation, [], $request->user());

        return back()->with('success', 'Status reservasi diperbarui.');
    }

    /**
     * Cancel reservation
     */
    public function cancel(Request $request, Reservation $reservation)
    {
        abort_unless($reservation->store_id === $request->user()->store_id, 403);

        $reservation->cancel();

        ActivityLogger::log('reservation', 'cancelled', "Reservasi {$reservation->customer_name} dibatalkan", $reservation, [], $request->user());

        return back()->with('success', 'Reservasi dibatalkan.');
    }
}
