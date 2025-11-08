<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// Use Jetstream's existing logic for registration
Route::post('/register', function (Request $request) {
    $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
        'password' => ['required', 'string', 'min:8', 'confirmed'],
    ]);

    $user = User::create([
        'name' => $request->name,
        'email' => $request->email,
        'password' => Hash::make($request->password),
    ]);

    $token = $user->createToken('api-token')->plainTextToken;

    return response()->json([
        'user' => $user,
        'token' => $token
    ]);
});

Route::post('/login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $request->email)->first();

    if (! $user || ! Hash::check($request->password, $user->password)) {
        throw ValidationException::withMessages([
            'email' => ['The provided credentials are incorrect.'],
        ]);
    }

    $token = $user->createToken('api-token')->plainTextToken;

    return response()->json([
        'user' => $user,
        'token' => $token
    ]);
});

Route::post('/logout', function (Request $request) {
    $request->user()->currentAccessToken()->delete();
    return response()->json(['message' => 'Logged out successfully']);
})->middleware('auth:sanctum');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Protected Routes
Route::middleware('auth:sanctum')->group(function () {
    // Dashboard Routes
    Route::get('dashboard', [App\Http\Controllers\DashboardController::class, 'index']);

    // Period Logging Routes
    Route::apiResource('periods', App\Http\Controllers\PeriodLogController::class);

    // Cycle Routes
    Route::get('cycles/current', [App\Http\Controllers\CycleController::class, 'current']);
    Route::apiResource('cycles', App\Http\Controllers\CycleController::class)->except(['store']);

    // Symptom Logging Routes
    Route::get('notes', [App\Http\Controllers\SymptomLogController::class, 'notes']);
    Route::apiResource('symptoms', App\Http\Controllers\SymptomLogController::class);

    // Mood Logging Routes
    Route::apiResource('moods', App\Http\Controllers\MoodLogController::class);

    // Prediction Routes
    Route::get('predictions/next-period', [App\Http\Controllers\PredictionController::class, 'nextPeriod']);
    Route::get('predictions/fertility', [App\Http\Controllers\PredictionController::class, 'fertilityWindow']);

    // Calendar Routes
    Route::get('calendar/month', [App\Http\Controllers\CalendarController::class, 'month']);
    Route::get('calendar/day/{date}', [App\Http\Controllers\CalendarController::class, 'day']);

    // User Settings Routes
    Route::get('settings', [App\Http\Controllers\UserSettingsController::class, 'show']);
    Route::put('settings', [App\Http\Controllers\UserSettingsController::class, 'update']);
    Route::post('settings/reset', [App\Http\Controllers\UserSettingsController::class, 'reset']);

    // Insights Routes
    Route::get('insights', [App\Http\Controllers\InsightsController::class, 'index']);
});
