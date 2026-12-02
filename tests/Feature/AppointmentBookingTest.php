<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentBookingTest extends TestCase
{
    use RefreshDatabase;

    private function createPatient(string $mrn, string $email): Patient
    {
        return Patient::create([
            'mrn' => $mrn,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone' => '555-0100',
            'email' => $email,
        ]);
    }

    public function test_receptionist_can_book_an_available_appointment_slot(): void
    {
        Mail::fake();

        $doctor = User::factory()->create(['role' => 'doctor']);
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $patient = $this->createPatient('PAT-2026-101', 'patient1@example.com');
        $slotTime = now()->addDays(2)->setTime(10, 0)->toIso8601String();

        Sanctum::actingAs($receptionist);

        $response = $this->postJson('/api/appointments', [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => $slotTime,
            'chief_complaint' => 'Annual wellness exam',
            'copay_collected' => 25.00,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.patient_id', $patient->id)
            ->assertJsonPath('data.doctor_id', $doctor->id)
            ->assertJsonPath('data.status', 'scheduled');

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_booking_an_already_taken_slot_returns_409_conflict(): void
    {
        Mail::fake();

        $doctor = User::factory()->create(['name' => 'Dr. Smith', 'role' => 'doctor']);
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $patientOne = $this->createPatient('PAT-2026-102', 'patient1@example.com');
        $patientTwo = $this->createPatient('PAT-2026-103', 'patient2@example.com');

        $slotTime = now()->addDays(2)->setTime(10, 0, 0);

        Appointment::create([
            'patient_id' => $patientOne->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => $slotTime,
            'status' => 'scheduled',
            'chief_complaint' => 'Follow-up',
            'copay_collected' => 20.00,
        ]);

        Sanctum::actingAs($receptionist);

        $response = $this->postJson('/api/appointments', [
            'patient_id' => $patientTwo->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => $slotTime->copy()->addMinutes(15)->toIso8601String(),
            'chief_complaint' => 'Chest pain',
            'copay_collected' => 30.00,
        ]);

        $response->assertStatus(409)
            ->assertJson([
                'success' => false,
                'error_code' => 'SLOT_ALREADY_BOOKED',
                'doctor_id' => $doctor->id,
            ]);

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_booking_succeeds_when_existing_appointment_at_slot_is_cancelled(): void
    {
        Mail::fake();

        $doctor = User::factory()->create(['role' => 'doctor']);
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $patientOne = $this->createPatient('PAT-2026-104', 'patient1@example.com');
        $patientTwo = $this->createPatient('PAT-2026-105', 'patient2@example.com');

        $slotTime = now()->addDays(2)->setTime(14, 0, 0);

        Appointment::create([
            'patient_id' => $patientOne->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => $slotTime,
            'status' => 'cancelled',
        ]);

        Sanctum::actingAs($receptionist);

        $response = $this->postJson('/api/appointments', [
            'patient_id' => $patientTwo->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => $slotTime->toIso8601String(),
            'chief_complaint' => 'Routine checkup',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('appointments', 2);
    }
}
