<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\Table;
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
        $date = $request->get('date', today()->format('Y-m-d'));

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

        // Stats
        $stats = [
            'today' => $reservations->count(),
            'pending' => $reservations->where('status', 'pending')->count(),
            'confirmed' => $reservations->where('status', 'confirmed')->count(),
            'total_guests' => $reservations->sum('party_size'),
        ];

        return Inertia::render('Reservations/Index', [
            'reservations' => $reservations,
            'tables' => $tables,
            'timeSlots' => $timeSlots,
            'selectedDate' => $date,
            'stats' => $stats,
        ]);
    }

    /**
     * Store a new reservation
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_phone' => ['required', 'string', 'max:20'],
                'date' => ['required', 'date'],
                'time' => ['required', 'string'],
                'duration' => ['required', 'integer', 'min:1', 'max:5'],
                'party_size' => ['required', 'integer', 'min:1', 'max:20'],
                'table_id' => ['required', 'exists:restaurant_tables,id'],
                'notes' => ['nullable', 'string', 'max:500'],
            ]);

            $user = $request->user();

            // Ensure time is in correct format (H:i:s)
            $time = $validated['time'];
            if (strlen($time) === 5) {
                $time = $time . ':00';
            }

            Reservation::create([
                'store_id' => $user->store_id,
                'customer_name' => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'],
                'date' => $validated['date'],
                'time' => $time,
                'duration' => (int) $validated['duration'],
                'party_size' => (int) $validated['party_size'],
                'table_id' => $validated['table_id'],
                'notes' => $validated['notes'] ?? null,
            ]);

            return back()->with('success', 'Reservasi berhasil dibuat.');
        } catch (\Exception $e) {
            \Log::error('Reservation creation error: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Gagal membuat reservasi: ' . $e->getMessage()]);
        }
    }

    /**
     * Update reservation status
     */
    public function updateStatus(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,cancelled,completed,no_show'],
        ]);

        $reservation->update(['status' => $validated['status']]);

        return back()->with('success', 'Status reservasi diperbarui.');
    }

    /**
     * Cancel reservation
     */
    public function cancel(Reservation $reservation)
    {
        $reservation->cancel();

        return back()->with('success', 'Reservasi dibatalkan.');
    }
}
