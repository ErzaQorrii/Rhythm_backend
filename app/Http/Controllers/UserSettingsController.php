<?php

namespace App\Http\Controllers;

use App\Models\UserSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSettingsController extends Controller
{
    /**
     * Display the user's settings.
     */
    public function show(Request $request): JsonResponse
    {
        $settings = UserSettings::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'average_cycle_length' => 28,
                'average_period_length' => 5,
                'notifications_enabled' => true,
                'predictions_enabled' => true,
                'reminder_days_before' => 2,
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    /**
     * Update the user's settings.
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'average_cycle_length' => 'sometimes|integer|min:20|max:45',
            'average_period_length' => 'sometimes|integer|min:2|max:10',
            'notifications_enabled' => 'sometimes|boolean',
            'predictions_enabled' => 'sometimes|boolean',
            'reminder_days_before' => 'sometimes|integer|min:0|max:7',
        ]);

        $settings = UserSettings::updateOrCreate(
            ['user_id' => $request->user()->id],
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
            'data' => $settings->fresh(),
        ]);
    }

    /**
     * Reset the user's settings to default values.
     */
    public function reset(Request $request): JsonResponse
    {
        $settings = UserSettings::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'average_cycle_length' => 28,
                'average_period_length' => 5,
                'notifications_enabled' => true,
                'predictions_enabled' => true,
                'reminder_days_before' => 2,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Settings reset to default values.',
            'data' => $settings,
        ]);
    }
}
