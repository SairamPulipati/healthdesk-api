<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EncounterSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_summarizes_clinical_notes_and_redacts_pii_before_outbound_request(): void
    {
        Config::set('services.gemini.key', 'fake-gemini-key');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');

        $expectedSummary = [
            'chief_complaint' => 'Persistent dry cough and mild fever for 3 days.',
            'diagnosis_summary' => 'Acute upper respiratory tract infection (J06.9).',
            'medications' => ['Acetaminophen 500mg PO q6h PRN', 'Dextromethorphan 10mg q8h'],
            'follow_up_instructions' => 'Hydrate well and return in 5 days if fever persists.',
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode($expectedSummary)],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $doctor = User::factory()->create(['role' => 'doctor']);
        Sanctum::actingAs($doctor);

        $soapNotes = 'Patient John Doe (SSN: 123-45-6789, Phone: 555-123-4567, Email: john.doe@example.com) '
            . 'presents with persistent dry cough and fever of 100.8F for 3 days. Prescribed Acetaminophen 500mg.';

        $response = $this->postJson('/api/encounters/summarize', [
            'soap_notes' => $soapNotes,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => $expectedSummary,
            ]);

        Http::assertSent(function (Request $request): bool {
            $body = json_encode($request->data());

            return str_contains($request->url(), 'gemini-3.5-flash-lite:generateContent')
                && ! str_contains($body, '123-45-6789')
                && ! str_contains($body, '555-123-4567')
                && ! str_contains($body, 'john.doe@example.com')
                && str_contains($body, '[REDACTED_SSN]')
                && str_contains($body, '[REDACTED_PHONE]')
                && str_contains($body, '[REDACTED_EMAIL]');
        });
    }

    public function test_validation_fails_when_soap_notes_are_too_short(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        Sanctum::actingAs($doctor);

        $this->postJson('/api/encounters/summarize', [
            'soap_notes' => 'Too short',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['soap_notes']);
    }

    public function test_returns_502_bad_gateway_when_gemini_api_fails(): void
    {
        Config::set('services.gemini.key', 'fake-gemini-key');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Internal error'],
            ], 500),
        ]);

        $doctor = User::factory()->create(['role' => 'doctor']);
        Sanctum::actingAs($doctor);

        $this->postJson('/api/encounters/summarize', [
            'soap_notes' => 'Patient reports severe migraine headaches over the past 48 hours with photophobia.',
        ])->assertStatus(502)
            ->assertJson([
                'success' => false,
                'error_code' => 'AI_SUMMARIZATION_FAILED',
            ]);
    }
}
