<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePeriodLogRequest;
use App\Http\Requests\UpdatePeriodLogRequest;
use App\Models\Cycle;
use App\Models\PeriodLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PeriodLogController extends Controller
{
    /**
     * Display a listing of the period logs.
     */
    public function index(Request $request): JsonResponse
    {
        $query = PeriodLog::where('user_id', $request->user()->id)
            ->with('cycle')
            ->orderBy('date', 'desc');

        // Filter by date range if provided
        if ($request->has('start_date')) {
            $query->where('date', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->where('date', '<=', $request->end_date);
        }

        // Filter by month if provided
        if ($request->has('month') && $request->has('year')) {
            $query->whereMonth('date', $request->month)
                  ->whereYear('date', $request->year);
        }

        $periodLogs = $query->get();

        return response()->json([
            'success' => true,
            'data' => $periodLogs,
            'count' => $periodLogs->count(),
        ]);
    }

    /**
     * Store a newly created period log.
     */
    public function store(StorePeriodLogRequest $request): JsonResponse
    {
        $user = $request->user();
        $date = Carbon::parse($request->date);

        // Check if period log already exists for this date
        $existingLog = PeriodLog::where('user_id', $user->id)
            ->whereDate('date', $date->format('Y-m-d'))
            ->first();

        if ($existingLog) {
            return response()->json([
                'success' => false,
                'message' => 'A period log already exists for this date.',
            ], 422);
        }

        try {
            // Find or create an active cycle
            $cycle = $this->findOrCreateCycle($user, $date);

            // Create the period log
            $periodLog = PeriodLog::create([
                'user_id' => $user->id,
                'cycle_id' => $cycle->id,
                'date' => $date,
                'flow_intensity' => $request->flow_intensity,
                'notes' => $request->notes,
            ]);

            // Update cycle period_length if this is part of the cycle
            $this->updateCyclePeriodLength($cycle);

            return response()->json([
                'success' => true,
                'message' => 'Period log created successfully.',
                'data' => $periodLog->load('cycle'),
            ], 201);
        } catch (\Illuminate\Database\QueryException $e) {
            // Catch database constraint violations
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE constraint')) {
                return response()->json([
                    'success' => false,
                    'message' => 'A period log already exists for this date.',
                ], 422);
            }

            // Re-throw other database errors
            throw $e;
        }
    }

    /**
     * Display the specified period log.
     */
    public function show(Request $request, PeriodLog $periodLog): JsonResponse
    {
        // Ensure the user owns this period log
        if ($periodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $periodLog->load('cycle'),
        ]);
    }

    /**
     * Update the specified period log.
     */
    public function update(UpdatePeriodLogRequest $request, PeriodLog $periodLog): JsonResponse
    {
        // Ensure the user owns this period log
        if ($periodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $periodLog->update($request->validated());

        // Update cycle period_length
        if ($periodLog->cycle) {
            $this->updateCyclePeriodLength($periodLog->cycle);
        }

        return response()->json([
            'success' => true,
            'message' => 'Period log updated successfully.',
            'data' => $periodLog->fresh()->load('cycle'),
        ]);
    }

    /**
     * Remove the specified period log.
     */
    public function destroy(Request $request, PeriodLog $periodLog): JsonResponse
    {
        // Ensure the user owns this period log
        if ($periodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $cycle = $periodLog->cycle;
        $periodLog->delete();

        // Update cycle period_length after deletion
        if ($cycle) {
            $this->updateCyclePeriodLength($cycle);
        }

        return response()->json([
            'success' => true,
            'message' => 'Period log deleted successfully.',
        ]);
    }

    /**
     * Find or create an active cycle for the given date.
     */
    private function findOrCreateCycle($user, Carbon $date): Cycle
    {
        // Check if there's an active cycle
        $activeCycle = Cycle::where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        // If active cycle exists and date is within 7 days of start (same period), use it
        if ($activeCycle) {
            $startDate = Carbon::parse($activeCycle->start_date);
            $daysSinceStart = $startDate->diffInDays($date, false);

            // If the new date is within 7 days after the cycle start, it's the same period
            if ($daysSinceStart >= 0 && $daysSinceStart <= 7) {
                return $activeCycle;
            }

            // Otherwise, this is a new cycle - complete the old one
            $endDate = $date->copy()->subDay(); // End is the day before new period starts
            $cycleLength = $startDate->diffInDays($endDate) + 1;

            $activeCycle->update([
                'status' => 'completed',
                'end_date' => $endDate,
                'cycle_length' => $cycleLength,
            ]);
        }

        // Create a new cycle starting on this date
        return Cycle::create([
            'user_id' => $user->id,
            'start_date' => $date,
            'status' => 'active',
        ]);
    }

    /**
     * Update the cycle's period length based on period logs.
     */
    private function updateCyclePeriodLength(Cycle $cycle): void
    {
        $periodLogs = PeriodLog::where('cycle_id', $cycle->id)
            ->orderBy('date')
            ->get();

        if ($periodLogs->count() > 0) {
            $startDate = Carbon::parse($periodLogs->first()->date);
            $endDate = Carbon::parse($periodLogs->last()->date);
            $periodLength = $startDate->diffInDays($endDate) + 1;

            $cycle->update(['period_length' => $periodLength]);
        }
    }
}
