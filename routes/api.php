<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\EncounterSummaryController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\RoleDashboardController;
use App\Models\User;
use App\Models\Patient;
use App\Models\Appointment;
use App\Models\Encounter;
use Illuminate\Support\Facades\Hash;

/**
 * 1. Health & Status Ping
 */
Route::get('/health', function () {
    return response()->json([
        'status' => 'UP',
        'system' => 'HealthDesk Clinical Core API',
        'timestamp' => now()->toISOString(),
    ]);
});

/**
 * 2. Mobile/External Client Token Authentication
 */
Route::post('/login', function (Request $request) {
    $request->validate([
        'email' => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $request->email)->first();

    if (!$user || !Hash::check($request->password, $user->password)) {
        return response()->json([
            'success' => false,
            'message' => 'Invalid clinical credentials provided.',
        ], 401);
    }

    $token = $user->createToken('clinical-api-token')->plainTextToken;

    return response()->json([
        'success' => true,
        'token' => $token,
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ]
    ]);
});

/**
 * 3. Authenticated Clinical REST API Routes
 */
Route::middleware('auth:sanctum')->group(function () {
    
    // Get Current Authenticated Staff/Patient Profile
    Route::get('/user', function (Request $request) {
        return $request->user()->load(['staffProfile', 'patientProfile']);
    });

    // Patient Directory API
    Route::get('/patients', function () {
        return response()->json([
            'success' => true,
            'data' => Patient::latest()->get()
        ]);
    });

    // Appointments Queue & Booking API
    Route::get('/appointments', function () {
        return response()->json([
            'success' => true,
            'data' => Appointment::with(['patient', 'doctor'])->latest()->get()
        ]);
    });

    Route::post('/appointments', [RoleDashboardController::class, 'bookAppointment']);

    // Async Bulk Export API
    Route::post('/exports/encounters', [ExportController::class, 'exportEncounters']);
    Route::get('/exports/{exportJob}', [ExportController::class, 'show']);
    Route::get('/exports/{exportJob}/download', [ExportController::class, 'download'])
        ->name('api.exports.download');

    // HIPAA Clinical Audit Trail (Admin Only, Cursor Paginated)
    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    // AI Clinical Note Summarizer (PII-Redacted Gemini JSON)
    Route::post('/encounters/summarize', [EncounterSummaryController::class, 'summarize'])
        ->middleware('throttle:20,1');
});
