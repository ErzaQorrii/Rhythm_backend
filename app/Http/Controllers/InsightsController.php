<?php

namespace App\Http\Controllers;

use App\Models\SymptomLog;
use App\Models\MoodLog;
use App\Models\PeriodLog;
use App\Models\Cycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class InsightsController extends Controller
{
    /**
     * Get comprehensive insights data
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $insights = [
            'cycle_overview' => $this->getCycleOverview($userId),
            'symptom_intelligence' => $this->getSymptomIntelligence($userId),
            'mood_analytics' => $this->getMoodAnalytics($userId),
            'health_trends' => $this->getHealthTrends($userId),
            'prediction_insights' => $this->getPredictionInsights($userId),
            'monthly_comparison' => $this->getMonthlyComparison($userId),
        ];

        return response()->json([
            'success' => true,
            'data' => $insights,
        ]);
    }

    private function getCycleOverview($userId)
    {
        $cycles = Cycle::where('user_id', $userId)
            ->orderBy('start_date', 'desc')
            ->limit(12)
            ->get();

        if ($cycles->isEmpty()) {
            return [
                'average_cycle_length' => 0,
                'average_period_length' => 0,
                'regularity_score' => 0,
                'total_cycles' => 0,
                'trend' => 'insufficient_data',
            ];
        }

        $cycleLengths = $cycles->pluck('length')->filter()->values();
        $avgCycleLength = $cycleLengths->avg();

        // Calculate regularity (lower variation = higher score)
        $variance = $cycleLengths->count() > 1 ?
            $cycleLengths->map(fn($l) => pow($l - $avgCycleLength, 2))->avg() : 0;
        $stdDev = sqrt($variance);
        $regularityScore = max(0, min(100, 100 - ($stdDev * 10)));

        // Determine trend
        $recentCycles = $cycles->take(3)->pluck('length')->filter()->avg();
        $olderCycles = $cycles->skip(3)->take(3)->pluck('length')->filter()->avg();

        $trend = 'stable';
        if ($recentCycles && $olderCycles) {
            if (abs($recentCycles - $olderCycles) < 2) {
                $trend = 'stable';
            } elseif ($recentCycles > $olderCycles) {
                $trend = 'lengthening';
            } else {
                $trend = 'shortening';
            }
        }

        return [
            'average_cycle_length' => round($avgCycleLength, 1),
            'average_period_length' => round($cycles->avg('period_length') ?? 0, 1),
            'regularity_score' => round($regularityScore, 1),
            'total_cycles' => $cycles->count(),
            'trend' => $trend,
            'longest_cycle' => $cycleLengths->max(),
            'shortest_cycle' => $cycleLengths->min(),
        ];
    }

    private function getSymptomIntelligence($userId)
    {
        $symptoms = SymptomLog::where('user_id', $userId)
            ->where('date', '>=', Carbon::now()->subMonths(3))
            ->get();

        if ($symptoms->isEmpty()) {
            return [
                'most_common' => [],
                'severity_distribution' => [],
                'by_cycle_phase' => [],
                'total_logged' => 0,
            ];
        }

        // Most common symptoms
        $mostCommon = $symptoms->groupBy('symptom_type')
            ->map(fn($group) => [
                'symptom' => $group->first()->symptom_type,
                'count' => $group->count(),
                'percentage' => round(($group->count() / $symptoms->count()) * 100, 1),
                'avg_severity' => round($group->avg('severity'), 1),
            ])
            ->sortByDesc('count')
            ->take(5)
            ->values();

        // Severity distribution
        $severityDistribution = $symptoms->groupBy('severity')
            ->map(fn($group, $severity) => [
                'severity' => (int)$severity,
                'count' => $group->count(),
                'percentage' => round(($group->count() / $symptoms->count()) * 100, 1),
            ])
            ->sortBy('severity')
            ->values();

        return [
            'most_common' => $mostCommon,
            'severity_distribution' => $severityDistribution,
            'total_logged' => $symptoms->count(),
            'unique_symptoms' => $symptoms->pluck('symptom_type')->unique()->count(),
        ];
    }

    private function getMoodAnalytics($userId)
    {
        $moods = MoodLog::where('user_id', $userId)
            ->where('date', '>=', Carbon::now()->subDays(30))
            ->orderBy('date', 'asc')
            ->get();

        if ($moods->isEmpty()) {
            return [
                'daily_trends' => [],
                'average_mood' => 0,
                'average_energy' => 0,
                'best_day' => null,
                'worst_day' => null,
            ];
        }

        $dailyTrends = $moods->map(fn($mood) => [
            'date' => $mood->date,
            'mood' => $mood->mood_score,
            'energy' => $mood->energy_score,
        ]);

        $bestDay = $moods->sortByDesc('mood_score')->first();
        $worstDay = $moods->sortBy('mood_score')->first();

        return [
            'daily_trends' => $dailyTrends,
            'average_mood' => round($moods->avg('mood_score'), 1),
            'average_energy' => round($moods->avg('energy_score'), 1),
            'best_day' => [
                'date' => $bestDay->date,
                'mood' => $bestDay->mood_score,
                'energy' => $bestDay->energy_score,
            ],
            'worst_day' => [
                'date' => $worstDay->date,
                'mood' => $worstDay->mood_score,
                'energy' => $worstDay->energy_score,
            ],
        ];
    }

    private function getHealthTrends($userId)
    {
        // Calculate wellness score over last 3 months
        $months = [];

        for ($i = 0; $i < 3; $i++) {
            $startDate = Carbon::now()->subMonths($i)->startOfMonth();
            $endDate = Carbon::now()->subMonths($i)->endOfMonth();

            $symptoms = SymptomLog::where('user_id', $userId)
                ->whereBetween('date', [$startDate, $endDate])
                ->count();

            $moods = MoodLog::where('user_id', $userId)
                ->whereBetween('date', [$startDate, $endDate])
                ->avg('mood_score');

            // Calculate wellness score (higher mood, fewer symptoms = better)
            $wellnessScore = 0;
            if ($moods) {
                $wellnessScore = ($moods * 10) - ($symptoms * 2);
                $wellnessScore = max(0, min(100, $wellnessScore));
            }

            $months[] = [
                'month' => $startDate->format('M Y'),
                'wellness_score' => round($wellnessScore, 1),
                'mood_avg' => round($moods ?? 0, 1),
                'symptoms_count' => $symptoms,
            ];
        }

        return [
            'monthly_wellness' => array_reverse($months),
            'trend' => $this->calculateTrend(array_column($months, 'wellness_score')),
        ];
    }

    private function getPredictionInsights($userId)
    {
        $cycles = Cycle::where('user_id', $userId)
            ->orderBy('start_date', 'desc')
            ->limit(6)
            ->get();

        if ($cycles->count() < 3) {
            return [
                'accuracy_rate' => 0,
                'next_period_confidence' => 'low',
                'message' => 'Need more data for accurate predictions',
            ];
        }

        // Calculate prediction accuracy (simplified)
        $avgLength = $cycles->avg('length');
        $variation = $cycles->pluck('length')->map(fn($l) => abs($l - $avgLength))->avg();

        $accuracyRate = max(0, min(100, 100 - ($variation * 5)));

        $confidence = 'high';
        if ($accuracyRate < 70) $confidence = 'medium';
        if ($accuracyRate < 50) $confidence = 'low';

        return [
            'accuracy_rate' => round($accuracyRate, 1),
            'next_period_confidence' => $confidence,
            'avg_cycle_length' => round($avgLength, 1),
            'variation_days' => round($variation, 1),
        ];
    }

    private function getMonthlyComparison($userId)
    {
        $thisMonth = [
            'start' => Carbon::now()->startOfMonth(),
            'end' => Carbon::now()->endOfMonth(),
        ];

        $lastMonth = [
            'start' => Carbon::now()->subMonth()->startOfMonth(),
            'end' => Carbon::now()->subMonth()->endOfMonth(),
        ];

        $thisMonthData = $this->getMonthData($userId, $thisMonth['start'], $thisMonth['end']);
        $lastMonthData = $this->getMonthData($userId, $lastMonth['start'], $lastMonth['end']);

        return [
            'this_month' => $thisMonthData,
            'last_month' => $lastMonthData,
            'changes' => [
                'symptoms' => $thisMonthData['symptoms'] - $lastMonthData['symptoms'],
                'mood' => round($thisMonthData['avg_mood'] - $lastMonthData['avg_mood'], 1),
                'energy' => round($thisMonthData['avg_energy'] - $lastMonthData['avg_energy'], 1),
            ],
        ];
    }

    private function getMonthData($userId, $start, $end)
    {
        $symptoms = SymptomLog::where('user_id', $userId)
            ->whereBetween('date', [$start, $end])
            ->count();

        $moods = MoodLog::where('user_id', $userId)
            ->whereBetween('date', [$start, $end])
            ->selectRaw('AVG(mood_score) as avg_mood, AVG(energy_score) as avg_energy')
            ->first();

        return [
            'symptoms' => $symptoms,
            'avg_mood' => round($moods->avg_mood ?? 0, 1),
            'avg_energy' => round($moods->avg_energy ?? 0, 1),
        ];
    }

    private function calculateTrend($values)
    {
        if (count($values) < 2) return 'stable';

        $recent = array_slice($values, -2);
        $diff = $recent[1] - $recent[0];

        if ($diff > 5) return 'improving';
        if ($diff < -5) return 'declining';
        return 'stable';
    }
}
