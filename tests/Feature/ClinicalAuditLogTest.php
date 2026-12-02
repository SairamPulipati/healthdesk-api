<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Encounter;
use App\Models\Patient;
use App\Models\User;
use App\Observers\ClinicalAuditObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class ClinicalAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_and_updating_patient_records_only_changed_diff_in_audit_logs(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        $this->actingAs($doctor);

        $patient = Patient::create([
            'mrn' => 'PAT-2026-301',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'phone' => '555-0199',
            'allergies' => 'None',
        ]);

        $createdLog = AuditLog::where('auditable_type', Patient::class)
            ->where('auditable_id', $patient->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($createdLog);
        $this->assertSame($doctor->id, $createdLog->user_id);
        $this->assertSame('PAT-2026-301', $createdLog->new_values['mrn']);

        // Update only allergies; updated_at and unchanged fields must not pollute the diff.
        $patient->update([
            'allergies' => 'Penicillin',
        ]);

        $updatedLog = AuditLog::where('auditable_type', Patient::class)
            ->where('auditable_id', $patient->id)
            ->where('event', 'updated')
            ->first();

        $this->assertNotNull($updatedLog);
        $this->assertSame(['allergies' => 'None'], $updatedLog->old_values);
        $this->assertSame(['allergies' => 'Penicillin'], $updatedLog->new_values);
        $this->assertArrayNotHasKey('updated_at', $updatedLog->new_values);
    }

    public function test_updating_encounter_logs_clinical_diff(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        $this->actingAs($doctor);

        $patient = Patient::create([
            'mrn' => 'PAT-2026-302',
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'phone' => '555-0122',
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'appointment_time' => now()->addDay(),
            'status' => 'scheduled',
        ]);

        $encounter = Encounter::create([
            'appointment_id' => $appointment->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'assessment' => 'Initial evaluation',
            'is_signed' => false,
        ]);

        $encounter->update([
            'assessment' => 'J06.9 Acute upper respiratory infection',
            'is_signed' => true,
        ]);

        $updatedLog = AuditLog::where('auditable_type', Encounter::class)
            ->where('auditable_id', $encounter->id)
            ->where('event', 'updated')
            ->first();

        $this->assertNotNull($updatedLog);
        $this->assertSame('Initial evaluation', $updatedLog->old_values['assessment']);
        $this->assertSame('J06.9 Acute upper respiratory infection', $updatedLog->new_values['assessment']);
        $this->assertTrue((bool) $updatedLog->new_values['is_signed']);
    }

    public function test_sensitive_fields_are_redacted_and_audit_logs_are_immutable(): void
    {
        $observer = new ClinicalAuditObserver();

        $patient = new Patient([
            'mrn' => 'PAT-2026-303',
            'first_name' => 'Bob',
            'last_name' => 'Lee',
            'phone' => '555-0133',
        ]);
        $patient->id = 999;
        $patient->setRawAttributes(array_merge($patient->getAttributes(), [
            'ssn' => '123-45-6789',
            'password' => 'secret-pass',
        ]));

        $observer->created($patient);

        $log = AuditLog::where('auditable_id', 999)->firstOrFail();
        $this->assertSame('[REDACTED]', $log->new_values['ssn']);
        $this->assertSame('[REDACTED]', $log->new_values['password']);

        $this->expectException(LogicException::class);
        $log->update(['event' => 'deleted']);
    }

    public function test_admin_can_fetch_cursor_paginated_audit_logs_and_non_admin_is_blocked(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $doctor = User::factory()->create(['role' => 'doctor']);

        $this->actingAs($doctor);
        Patient::create([
            'mrn' => 'PAT-2026-304',
            'first_name' => 'Clara',
            'last_name' => 'Oswald',
            'phone' => '555-0144',
        ]);

        Sanctum::actingAs($doctor);
        $this->getJson('/api/audit-logs')
            ->assertStatus(403);

        Sanctum::actingAs($admin);
        $response = $this->getJson('/api/audit-logs?event=created&auditable_type=' . urlencode(Patient::class));

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'user_id',
                        'auditable_type',
                        'auditable_id',
                        'event',
                        'old_values',
                        'new_values',
                        'created_at',
                    ],
                ],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
            ]);
    }
}
