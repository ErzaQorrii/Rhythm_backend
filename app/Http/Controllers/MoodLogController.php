<?php

namespace App\Http\Controllers;

use App\Models\MoodLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class MoodLogController extends Controller
{
    /**
     * Display a listing of the mood logs.
     */
    public function index(Request $request): JsonResponse
    {
        $query = MoodLog::where('user_id', $request->user()->id)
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

        $moodLogs = $query->get();

        return response()->json([
            'success' => true,
            'data' => $moodLogs,
            'count' => $moodLogs->count(),
        ]);
    }

    /**
     * Store a newly created mood log or update existing one.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'mood_score' => 'required|integer|min:1|max:10',
            'energy_score' => 'nullable|integer|min:1|max:10',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $date = Carbon::parse($validated['date'])->format('Y-m-d');

        // Check if mood log already exists for this date
        $existingLog = MoodLog::where('user_id', $user->id)
            ->whereDate('date', $date)
            ->first();

        if ($existingLog) {
            // Update existing mood log
            $existingLog->update([
                'mood_score' => $validated['mood_score'],
                'energy_score' => $validated['energy_score'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Mood log updated successfully.',
                'data' => $existingLog->fresh(),
            ]);
        }

        // Create new mood log
        $moodLog = MoodLog::create([
            'user_id' => $user->id,
            'date' => $date,
            'mood_score' => $validated['mood_score'],
            'energy_score' => $validated['energy_score'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Mood log created successfully.',
            'data' => $moodLog,
        ], 201);
    }

    /**
     * Display the specified mood log.
     */
    public function show(Request $request, MoodLog $moodLog): JsonResponse
    {
        // Ensure the user owns this mood log
        if ($moodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $moodLog,
        ]);
    }

    /**
     * Update the specified mood log.
     */
    public function update(Request $request, MoodLog $moodLog): JsonResponse
    {
        // Ensure the user owns this mood log
        if ($moodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $validated = $request->validate([
            'date' => 'sometimes|date',
            'mood_score' => 'sometimes|integer|min:1|max:10',
            'energy_score' => 'nullable|integer|min:1|max:10',
            'notes' => 'nullable|string',
        ]);

        $moodLog->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Mood log updated successfully.',
            'data' => $moodLog->fresh(),
        ]);
    }

    /**
     * Remove the specified mood log.
     */
    public function destroy(Request $request, MoodLog $moodLog): JsonResponse
    {
        // Ensure the user owns this mood log
        if ($moodLog->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access.',
            ], 403);
        }

        $moodLog->delete();

        return response()->json([
            'success' => true,
            'message' => 'Mood log deleted successfully.',
        ]);
    }
}
