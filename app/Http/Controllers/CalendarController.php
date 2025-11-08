<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\PeriodLog;
use App\Models\MoodLog;
use App\Models\SymptomLog;
use App\Models\UserSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class CalendarController extends Controller
{
    /**
     * Get calendar data for a specific month.
     */
    public function month(Request $request): JsonResponse
    {
        $user = $request->user();
        $month = $request->get('month', Carbon::now()->month);
        $year = $request->get('year', Carbon::now()->year);

        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();

        // Get all period logs for the month
        $periodLogs = PeriodLog::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        // Get mood logs for the month
        $moodLogs = MoodLog::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        // Get symptom logs for the month
        $symptomLogs = SymptomLog::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        // Get predicted periods
        $predictions = $this->getPredictedDates($user->id, $startDate, $endDate);

        // Build day-by-day data
        $calendarData = [];
        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {
            $dateStr = $currentDate->format('Y-m-d');

            // Find logs by comparing date portion only
            $periodLog = $periodLogs->first(function ($item) use ($dateStr) {
                return Carbon::parse($item->date)->format('Y-m-d') === $dateStr;
            });

            $moodLog = $moodLogs->first(function ($item) use ($dateStr) {
                return Carbon::parse($item->date)->format('Y-m-d') === $dateStr;
            });

            $daySymptoms = $symptomLogs->filter(function ($item) use ($dateStr) {
                return Carbon::parse($item->date)->format('Y-m-d') === $dateStr;
            });

            $dayData = [
                'date' => $dateStr,
                'day' => $currentDate->day,
                'is_today' => $currentDate->isToday(),
                'has_period' => $periodLog !== null,
                'is_predicted_period' => in_array($dateStr, $predictions),
                'flow_intensity' => $periodLog?->flow_intensity,
                'mood_score' => $moodLog?->mood_score,
                'energy_score' => $moodLog?->energy_score,
                'symptoms' => $daySymptoms->pluck('symptom_type')->toArray(),
                'symptom_count' => $daySymptoms->count(),
            ];

            $calendarData[] = $dayData;
            $currentDate->addDay();
        }

        // Extract simplified arrays for frontend
        $periodDays = collect($calendarData)
            ->where('has_period', true)
            ->pluck('date')
            ->toArray();

        $predictedDays = collect($calendarData)
            ->where('is_predicted_period', true)
            ->pluck('date')
            ->toArray();

        return response()->json([
            'success' => true,
            'data' => [
                'month' => $month,
                'year' => $year,
                'days' => $calendarData,
                'period_days' => $periodDays,
                'predicted_days' => $predictedDays,
                'summary' => [
                    'total_period_days' => $periodLogs->count(),
                    'total_moods_logged' => $moodLogs->count(),
                    'total_symptoms_logged' => $symptomLogs->count(),
                ],
            ],
        ]);
    }

    /**
     * Get day details.
     */
    public function day(Request $request, string $date): JsonResponse
    {
        $user = $request->user();

        try {
            $targetDate = Carbon::parse($date);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid date format',
            ], 400);
        }

        $periodLog = PeriodLog::where('user_id', $user->id)
            ->whereDate('date', $targetDate->format('Y-m-d'))
            ->with('cycle')
            ->first();

        $moodLog = MoodLog::where('user_id', $user->id)
            ->whereDate('date', $targetDate->format('Y-m-d'))
            ->first();

        $symptomLogs = SymptomLog::where('user_id', $user->id)
            ->whereDate('date', $targetDate->format('Y-m-d'))
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'date' => $targetDate->format('Y-m-d'),
                'period_log' => $periodLog,
                'mood_log' => $moodLog,
                'symptom_logs' => $symptomLogs,
            ],
        ]);
    }

    /**
     * Get predicted period dates for date range.
     */
    private function getPredictedDates(int $userId, Carbon $startDate, Carbon $endDate): array
    {
        $completedCycles = Cycle::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('cycle_length')
            ->orderBy('start_date', 'desc')
            ->take(6)
            ->get();

        $activeCycle = Cycle::where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        $avgCycleLength = 28;
        $avgPeriodLength = 5;

        // Use actual cycle data if available
        if ($completedCycles->count() >= 1) {
            $avgCycleLength = round($completedCycles->avg('cycle_length'));
            $avgPeriodLength = round($completedCycles->avg('period_length')) ?: 5;
        } else {
            // Fallback to user settings
            $settings = UserSettings::where('user_id', $userId)->first();
            if ($settings) {
                $avgCycleLength = $settings->average_cycle_length ?? 28;
                $avgPeriodLength = $settings->average_period_length ?? 5;
            }
        }

        // Need at least one cycle or active cycle to predict
        $lastCycle = $activeCycle ?? $completedCycles->first();
        if (!$lastCycle) {
            return [];
        }

        $lastPeriodStart = Carbon::parse($lastCycle->start_date);
        $predictedDates = [];
        $nextPeriodStart = $lastPeriodStart->copy()->addDays($avgCycleLength);

        // Generate predictions until we pass the end date
        while ($nextPeriodStart <= $endDate->copy()->addDays(60)) {
            // Add each day of the predicted period
            for ($i = 0; $i < $avgPeriodLength; $i++) {
                $predictedDate = $nextPeriodStart->copy()->addDays($i);
                if ($predictedDate >= $startDate && $predictedDate <= $endDate) {
                    $predictedDates[] = $predictedDate->format('Y-m-d');
                }
            }
            $nextPeriodStart->addDays($avgCycleLength);
        }

        return $predictedDates;
    }
}
