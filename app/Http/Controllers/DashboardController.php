<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\MoodLog;
use App\Models\PeriodLog;
use App\Models\SymptomLog;
use App\Models\UserSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get complete dashboard overview.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // Get current cycle
        $currentCycle = Cycle::where('user_id', $user->id)
            ->where('status', 'active')
            ->with('periodLogs')
            ->first();

        // Get cycle statistics
        $cycleStats = $this->getCycleStatistics($user->id);

        // Get next period prediction
        $nextPeriod = $this->getNextPeriodPrediction($user->id);

        // Get recent activity (last 7 days)
        $recentActivity = $this->getRecentActivity($user->id);

        // Get mood trends (last 7 days)
        $moodTrends = $this->getMoodTrends($user->id, 7);

        // Get current cycle day
        $cycleDay = $this->getCurrentCycleDay($currentCycle);

        // Get cycle phase
        $cyclePhase = $this->getCyclePhase($cycleDay, $cycleStats['average_cycle_length'] ?? 28);

        // Calculate wellness score
        $wellnessScore = $this->calculateWellnessScore($moodTrends, $recentActivity['symptom_logs']);

        return response()->json([
            'success' => true,
            'data' => [
                'current_cycle' => [
                    'cycle' => $currentCycle,
                    'day' => $cycleDay,
                    'phase' => $cyclePhase,
                ],
                'statistics' => $cycleStats,
                'next_period' => $nextPeriod,
                'recent_activity' => $recentActivity,
                'mood_trends' => $moodTrends,
                'wellness_score' => $wellnessScore,
            ],
        ]);
    }

    /**
     * Get cycle statistics.
     */
    private function getCycleStatistics(int $userId): array
    {
        $completedCycles = Cycle::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('cycle_length')
            ->get();

        if ($completedCycles->isEmpty()) {
            return [
                'average_cycle_length' => null,
                'average_period_length' => null,
                'total_cycles' => 0,
                'regularity' => 'unknown',
            ];
        }

        $cycleLengths = $completedCycles->pluck('cycle_length')->filter();
        $periodLengths = $completedCycles->pluck('period_length')->filter();

        $avgCycleLength = $cycleLengths->avg();
        $stdDev = $this->calculateStdDev($cycleLengths->toArray());

        return [
            'average_cycle_length' => round($avgCycleLength, 1),
            'average_period_length' => round($periodLengths->avg(), 1),
            'shortest_cycle' => $cycleLengths->min(),
            'longest_cycle' => $cycleLengths->max(),
            'total_cycles' => $completedCycles->count(),
            'regularity' => $this->getRegularity($stdDev),
            'variability' => round($stdDev, 2),
        ];
    }

    /**
     * Get next period prediction.
     */
    private function getNextPeriodPrediction(int $userId): array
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

        $settings = UserSettings::where('user_id', $userId)->first();

        $avgCycleLength = 28;
        $avgPeriodLength = 5;

        if ($completedCycles->count() >= 3) {
            $avgCycleLength = round($completedCycles->avg('cycle_length'));
            $avgPeriodLength = round($completedCycles->avg('period_length'));
        } elseif ($settings) {
            $avgCycleLength = $settings->average_cycle_length ?? 28;
            $avgPeriodLength = $settings->average_period_length ?? 5;
        }

        $lastCycle = $activeCycle ?? $completedCycles->first();

        if (!$lastCycle) {
            return [
                'next_period_date' => null,
                'days_until' => null,
                'confidence' => 'no_data',
            ];
        }

        $lastPeriodStart = Carbon::parse($lastCycle->start_date);
        $nextPeriodDate = $lastPeriodStart->copy()->addDays($avgCycleLength);
        $daysUntil = (int) Carbon::now()->diffInDays($nextPeriodDate, false);

        return [
            'next_period_date' => $nextPeriodDate->format('Y-m-d'),
            'days_until' => max(0, $daysUntil),
            'estimated_end_date' => $nextPeriodDate->copy()->addDays($avgPeriodLength - 1)->format('Y-m-d'),
        ];
    }

    /**
     * Get recent activity.
     */
    private function getRecentActivity(int $userId): array
    {
        $startDate = Carbon::now()->subDays(7);

        return [
            'period_logs' => PeriodLog::where('user_id', $userId)
                ->where('date', '>=', $startDate)
                ->orderBy('date', 'desc')
                ->get(),
            'mood_logs' => MoodLog::where('user_id', $userId)
                ->where('date', '>=', $startDate)
                ->orderBy('date', 'desc')
                ->get(),
            'symptom_logs' => SymptomLog::where('user_id', $userId)
                ->where('date', '>=', $startDate)
                ->orderBy('date', 'desc')
                ->get(),
        ];
    }

    /**
     * Get mood trends.
     */
    private function getMoodTrends(int $userId, int $days): array
    {
        $startDate = Carbon::now()->subDays($days);

        $moodLogs = MoodLog::where('user_id', $userId)
            ->where('date', '>=', $startDate)
            ->orderBy('date', 'asc')
            ->get();

        $dailyData = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dateString = $date->format('Y-m-d');

            // Find log by comparing date portion only
            $log = $moodLogs->first(function ($item) use ($dateString) {
                return Carbon::parse($item->date)->format('Y-m-d') === $dateString;
            });

            $dailyData[] = [
                'day' => $date->format('D'),
                'date' => $dateString,
                'mood' => $log?->mood_score ?? 0,
                'energy' => $log?->energy_score ?? 0,
            ];
        }

        return [
            'daily_data' => $dailyData,
            'average_mood' => round($moodLogs->avg('mood_score') ?? 0, 1),
            'average_energy' => round($moodLogs->avg('energy_score') ?? 0, 1),
        ];
    }

    /**
     * Get current cycle day.
     */
    private function getCurrentCycleDay($currentCycle): ?int
    {
        if (!$currentCycle) {
            return null;
        }

        $startDate = Carbon::parse($currentCycle->start_date);
        $now = Carbon::now();

        // Calculate days since start date
        $daysSinceStart = $startDate->diffInDays($now, false);

        // Return cycle day (1-indexed), ensure positive
        return max(1, (int) $daysSinceStart + 1);
    }

    /**
     * Get cycle phase based on day.
     */
    private function getCyclePhase(int $cycleDay = null, int $cycleLength = 28): string
    {
        if (!$cycleDay) {
            return 'unknown';
        }

        if ($cycleDay <= 5) {
            return 'menstrual';
        } elseif ($cycleDay <= 13) {
            return 'follicular';
        } elseif ($cycleDay <= 16) {
            return 'ovulation';
        } else {
            return 'luteal';
        }
    }

    /**
     * Calculate wellness score.
     */
    private function calculateWellnessScore($moodTrends, $symptoms): int
    {
        $avgMood = $moodTrends['average_mood'] ?? 5;
        $avgEnergy = $moodTrends['average_energy'] ?? 5;
        $symptomCount = $symptoms->count();

        // Mood and energy contribute 40% each, symptoms contribute 20%
        $moodScore = ($avgMood / 10) * 40;
        $energyScore = ($avgEnergy / 10) * 40;
        $symptomScore = max(0, 20 - ($symptomCount * 2)); // Subtract 2 points per symptom

        return round($moodScore + $energyScore + $symptomScore);
    }

    /**
     * Calculate standard deviation.
     */
    private function calculateStdDev(array $values): float
    {
        if (empty($values)) {
            return 0;
        }

        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(function($x) use ($mean) {
            return pow($x - $mean, 2);
        }, $values)) / count($values);
        return sqrt($variance);
    }

    /**
     * Get cycle regularity.
     */
    private function getRegularity(float $stdDev): string
    {
        if ($stdDev < 3) return 'very_regular';
        if ($stdDev < 5) return 'regular';
        if ($stdDev < 8) return 'somewhat_irregular';
        return 'irregular';
    }
}
