<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SlotAlreadyBookedException extends Exception
{
    public function __construct(
        string $message = 'Scheduling conflict: the requested doctor time slot is already booked.',
        public readonly ?int $doctorId = null,
        public readonly ?string $appointmentTime = null,
    ) {
        parent::__construct($message, 409);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'error_code' => 'SLOT_ALREADY_BOOKED',
                'message' => $this->getMessage(),
                'doctor_id' => $this->doctorId,
                'appointment_time' => $this->appointmentTime,
            ], 409);
        }

        return back()->withInput()->with('error', $this->getMessage());
    }
}
