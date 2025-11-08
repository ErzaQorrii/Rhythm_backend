<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCycleRequest;
use App\Models\Cycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class CycleController extends Controller
{
    /**
     * Display a listing of the user's cycles.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Cycle::where('user_id', $request->user()->id)
            ->withCount('periodLogs')
            ->orderBy('start_date', 'desc');

        // Filter by status if provided
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Filter by year if provided
        if ($request->has('year')) {
            $query->whereYear('start_date', $request->year);
        }

        $cycles = $query->get();

        return response()->json([
            'success' => true,
            'data' => $cycles,
            'count' => $cycles->count(),
        ]);
    }

    /**
     * Display the currently active cycle.
     */
    public function current(Request $request): JsonResponse
    {
        $currentCycle = Cycle::where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->with('periodLogs')
            ->first();

        if (!$currentCycle) {
            return response()->json([
                'success' => false,
                'message' => 'No active cycle found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $currentCycle,
        ]);
    }

    /**
     * Display the specified cycle.
     */
    public function show(Request $request, Cycle $cycle): JsonResponse
    {
        // Ensure the user owns this cycle
        if ($cycle->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $cycle->load('periodLogs'),
        ]);
    }

    /**
     * Update the specified cycle.
     */
    public function update(UpdateCycleRequest $request, Cycle $cycle): JsonResponse
    {
        // Ensure the user owns this cycle
        if ($cycle->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        // Only allow updating notes and end_date
        $cycle->update($request->validated());

        // If end_date is set, calculate cycle_length
        if ($request->has('end_date') && $request->end_date) {
            $startDate = Carbon::parse($cycle->start_date);
            $endDate = Carbon::parse($request->end_date);
            $cycle->update([
                'cycle_length' => $startDate->diffInDays($endDate) + 1,
                'status' => 'completed',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cycle updated successfully.',
            'data' => $cycle->fresh()->load('periodLogs'),
        ]);
    }

    /**
     * Remove the specified cycle.
     */
    public function destroy(Request $request, Cycle $cycle): JsonResponse
    {
        // Ensure the user owns this cycle
        if ($cycle->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        // Delete associated period logs first
        $cycle->periodLogs()->delete();

        // Delete the cycle
        $cycle->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cycle and associated period logs deleted successfully.',
        ]);
    }
}
