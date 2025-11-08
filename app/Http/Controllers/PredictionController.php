<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\UserSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PredictionController extends Controller
{
    /**
     * Predict next period date.
     */
    public function nextPeriod(Request $request): JsonResponse
    {
        $user = $request->user();

        // Get completed cycles
        $completedCycles = Cycle::where('user_id', $user->id)
            ->where('status', 'completed')
            ->whereNotNull('cycle_length')
            ->orderBy('start_date', 'desc')
            ->take(6)
            ->get();

        // Get current active cycle
        $activeCycle = Cycle::where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        $settings = UserSettings::where('user_id', $user->id)->first();

        $prediction = $this->calculateNextPeriod($completedCycles, $activeCycle, $settings);

        return response()->json([
            'success' => true,
            'data' => $prediction,
        ]);
    }

    /**
     * Get fertility window prediction.
     */
    public function fertilityWindow(Request $request): JsonResponse
    {
        $user = $request->user();

        $completedCycles = Cycle::where('user_id', $user->id)
            ->where('status', 'completed')
            ->whereNotNull('cycle_length')
            ->orderBy('start_date', 'desc')
            ->take(6)
            ->get();

        if ($completedCycles->count() < 2) {
            return response()->json([
                'success' => false,
                'message' => 'Insufficient data. Need at least 2 completed cycles.',
            ], 400);
        }

        $avgCycleLength = round($completedCycles->avg('cycle_length'));
        $activeCycle = Cycle::where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        $lastCycle = $activeCycle ?? $completedCycles->first();
        $lastPeriodStart = Carbon::parse($lastCycle->start_date);

        $nextPeriodStart = $lastPeriodStart->copy()->addDays($avgCycleLength);
        $ovulationDate = $nextPeriodStart->copy()->subDays(14);
        $fertilityStart = $ovulationDate->copy()->subDays(5);
        $fertilityEnd = $ovulationDate->copy()->addDay();

        return response()->json([
            'success' => true,
            'data' => [
                'ovulation_date' => $ovulationDate->format('Y-m-d'),
                'fertility_window' => [
                    'start' => $fertilityStart->format('Y-m-d'),
                    'end' => $fertilityEnd->format('Y-m-d'),
                ],
                'next_period' => $nextPeriodStart->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Calculate next period prediction.
     */
    private function calculateNextPeriod($completedCycles, $activeCycle, $settings): array
    {
        $avgCycleLength = 28;
        $avgPeriodLength = 5;
        $confidence = 'low';

        if ($completedCycles->count() >= 3) {
            $avgCycleLength = round($completedCycles->avg('cycle_length'));
            $avgPeriodLength = round($completedCycles->avg('period_length'));

            $cycleLengths = $completedCycles->pluck('cycle_length');
            $stdDev = $this->calculateStdDev($cycleLengths->toArray());
            $confidence = $this->getConfidence($stdDev, $completedCycles->count());
        } elseif ($settings) {
            $avgCycleLength = $settings->average_cycle_length ?? 28;
            $avgPeriodLength = $settings->average_period_length ?? 5;
        }

        $lastCycle = $activeCycle ?? $completedCycles->first();

        if (!$lastCycle) {
            return [
                'next_period_date' => null,
                'days_until' => null,
                'confidence' => 'very_low',
                'message' => 'No cycle data available. Please log your first period.',
            ];
        }

        $lastPeriodStart = Carbon::parse($lastCycle->start_date);
        $nextPeriodDate = $lastPeriodStart->copy()->addDays($avgCycleLength);
        $daysUntil = (int) Carbon::now()->diffInDays($nextPeriodDate, false);

        return [
            'next_period_date' => $nextPeriodDate->format('Y-m-d'),
            'days_until' => max(0, $daysUntil),
            'estimated_end_date' => $nextPeriodDate->copy()->addDays($avgPeriodLength - 1)->format('Y-m-d'),
            'confidence' => $confidence,
            'average_cycle_length' => (int) $avgCycleLength,
            'average_period_length' => (int) $avgPeriodLength,
        ];
    }

    /**
     * Calculate standard deviation.
     */
    private function calculateStdDev(array $values): float
    {
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(function($x) use ($mean) {
            return pow($x - $mean, 2);
        }, $values)) / count($values);
        return sqrt($variance);
    }

    /**
     * Get confidence level.
     */
    private function getConfidence(float $stdDev, int $count): string
    {
        if ($stdDev < 2 && $count >= 5) return 'very_high';
        if ($stdDev < 3 && $count >= 4) return 'high';
        if ($stdDev < 5 && $count >= 3) return 'medium';
        return 'low';
    }
}
