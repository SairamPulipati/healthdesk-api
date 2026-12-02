<?php

namespace App\Services;

use App\Exceptions\SlotAlreadyBookedException;
use App\Mail\AppointmentNotificationMail;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AppointmentBookingService
{
    /**
     * Book an appointment atomically using InnoDB row/range locking.
     *
     * @throws SlotAlreadyBookedException
     */
    public function book(array $data): Appointment
    {
        $slotTime = Carbon::parse($data['appointment_time']);
        $conflictStart = $slotTime->copy()->subMinutes(29);
        $conflictEnd = $slotTime->copy()->addMinutes(29);

        $appointment = DB::transaction(function () use ($data, $slotTime, $conflictStart, $conflictEnd): Appointment {
            $conflictExists = Appointment::where('doctor_id', $data['doctor_id'])
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->whereBetween('appointment_time', [$conflictStart, $conflictEnd])
                ->lockForUpdate()
                ->exists();

            if ($conflictExists) {
                $doctor = User::find($data['doctor_id']);
                $doctorLabel = $doctor ? $doctor->name : "Doctor #{$data['doctor_id']}";

                throw new SlotAlreadyBookedException(
                    "Scheduling Conflict: {$doctorLabel} already has a consultation scheduled around {$slotTime->format('h:i A')}. Please choose another time slot.",
                    (int) $data['doctor_id'],
                    $slotTime->toIso8601String(),
                );
            }

            return Appointment::create([
                'patient_id' => $data['patient_id'],
                'doctor_id' => $data['doctor_id'],
                'appointment_time' => $slotTime,
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'copay_collected' => $data['copay_collected'] ?? 0.00,
                'status' => 'scheduled',
            ]);
        }, 3);

        $appointment->load(['patient', 'doctor']);

        // Send email notification outside the DB transaction so slow SMTP never holds row locks.
        if ($appointment->patient?->email) {
            try {
                Mail::to($appointment->patient->email)->send(
                    new AppointmentNotificationMail($appointment, 'booked')
                );
            } catch (\Throwable $e) {
                // Non-blocking notification failure
            }
        }

        return $appointment;
    }
}
