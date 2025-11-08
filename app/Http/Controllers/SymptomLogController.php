<?php

namespace App\Http\Controllers;

use App\Models\SymptomLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class SymptomLogController extends Controller
{
    /**
     * Display a listing of the symptom logs.
     */
    public function index(Request $request): JsonResponse
    {
        $query = SymptomLog::where('user_id', $request->user()->id)
            ->orderBy('date', 'desc');

        // Filter by date range if provided
        if ($request->has('start_date')) {
            $query->where('date', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->where('date', '<=', $request->end_date);
        }

        // Filter by symptom type if provided
        if ($request->has('symptom_type')) {
            $query->where('symptom_type', $request->symptom_type);
        }

        // Filter by month if provided
        if ($request->has('month') && $request->has('year')) {
            $query->whereMonth('date', $request->month)
                  ->whereYear('date', $request->year);
        }

        // Add pagination support
        $perPage = $request->input('per_page', 10);
        $symptomLogs = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $symptomLogs->items(),
            'pagination' => [
                'total' => $symptomLogs->total(),
                'per_page' => $symptomLogs->perPage(),
                'current_page' => $symptomLogs->currentPage(),
                'last_page' => $symptomLogs->lastPage(),
                'from' => $symptomLogs->firstItem(),
                'to' => $symptomLogs->lastItem(),
            ],
        ]);
    }

    /**
     * Get all symptom logs with notes (for notes page).
     */
    public function notes(Request $request): JsonResponse
    {
        $query = SymptomLog::where('user_id', $request->user()->id)
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->orderBy('date', 'desc');

        // Add pagination support
        $perPage = $request->input('per_page', 15);
        $symptomLogs = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $symptomLogs->items(),
            'pagination' => [
                'total' => $symptomLogs->total(),
                'per_page' => $symptomLogs->perPage(),
                'current_page' => $symptomLogs->currentPage(),
                'last_page' => $symptomLogs->lastPage(),
                'from' => $symptomLogs->firstItem(),
                'to' => $symptomLogs->lastItem(),
            ],
        ]);
    }

    /**
     * Store a newly created symptom log.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'symptom_type' => 'required|string|max:255',
            'severity' => 'nullable|integer|min:1|max:10',
            'notes' => 'nullable|string',
        ]);

        $symptomLog = SymptomLog::create([
            'user_id' => $request->user()->id,
            'date' => Carbon::parse($validated['date']),
            'symptom_type' => $validated['symptom_type'],
            'severity' => $validated['severity'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Symptom log created successfully.',
            'data' => $symptomLog,
        ], 201);
    }

    /**
     * Display the specified symptom log.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        // Find symptom log scoped to current user
        $symptomLog = SymptomLog::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (!$symptomLog) {
            return response()->json([
                'success' => false,
                'message' => 'Symptom log not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $symptomLog,
        ]);
    }

    /**
     * Update the specified symptom log.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // Find symptom log scoped to current user
        $symptomLog = SymptomLog::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (!$symptomLog) {
            return response()->json([
                'success' => false,
                'message' => 'Symptom log not found.',
            ], 404);
        }

        $validated = $request->validate([
            'date' => 'sometimes|date',
            'symptom_type' => 'sometimes|string|max:255',
            'severity' => 'nullable|integer|min:1|max:10',
            'notes' => 'nullable|string',
        ]);

        $symptomLog->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Symptom log updated successfully.',
            'data' => $symptomLog->fresh(),
        ]);
    }

    /**
     * Remove the specified symptom log.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        // Find symptom log scoped to current user
        $symptomLog = SymptomLog::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (!$symptomLog) {
            return response()->json([
                'success' => false,
                'message' => 'Symptom log not found.',
            ], 404);
        }

        $symptomLog->delete();

        return response()->json([
            'success' => true,
            'message' => 'Symptom log deleted successfully.',
        ]);
    }
}
