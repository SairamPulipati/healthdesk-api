<?php

namespace App\Services;

use App\Exceptions\AiSummarizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ClinicalNoteSummarizerService
{
    private const ENDPOINT_TEMPLATE = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /**
     * Mask SSNs, email addresses, and phone numbers before sending text to external LLM APIs.
     */
    public function redactPii(string $text): string
    {
        // 1. Mask US SSN patterns (e.g., 123-45-6789)
        $text = preg_replace('/\b\d{3}-\d{2}-\d{4}\b/', '[REDACTED_SSN]', $text) ?? $text;

        // 2. Mask email addresses
        $text = preg_replace(
            '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
            '[REDACTED_EMAIL]',
            $text
        ) ?? $text;

        // 3. Mask phone numbers (e.g., 555-123-4567, (555) 123-4567, +1 555 123 4567)
        $text = preg_replace(
            '/(?<!\w)(?:\+?\d{1,3}[\s.\-]?)?(?:\(\d{3}\)|\d{3})[\s.\-]?\d{3}[\s.\-]?\d{4}\b/',
            '[REDACTED_PHONE]',
            $text
        ) ?? $text;

        return $text;
    }

    /**
     * Summarize raw clinical SOAP notes into a strict structured JSON payload via Google Gemini.
     *
     * @return array{
     *     chief_complaint: string,
     *     diagnosis_summary: string,
     *     medications: array<int, string>,
     *     follow_up_instructions: string
     * }
     *
     * @throws AiSummarizationException
     */
    public function summarize(string $soapNotes): array
    {
        $apiKey = (string) config('services.gemini.key');
        if ($apiKey === '') {
            throw new AiSummarizationException('Gemini API key is not configured.');
        }

        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $endpoint = sprintf(self::ENDPOINT_TEMPLATE, $model);
        $sanitizedNotes = $this->redactPii($soapNotes);

        $prompt = "You are a clinical documentation assistant. Summarize the following de-identified SOAP notes "
            . "into JSON with keys: chief_complaint (string), diagnosis_summary (string), "
            . "medications (array of strings), and follow_up_instructions (string).\n\n"
            . "SOAP Notes:\n{$sanitizedNotes}";

        try {
            $response = Http::timeout(15)
                ->retry(2, 500, throw: false)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post($endpoint, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'chief_complaint' => ['type' => 'STRING'],
                                'diagnosis_summary' => ['type' => 'STRING'],
                                'medications' => [
                                    'type' => 'ARRAY',
                                    'items' => ['type' => 'STRING'],
                                ],
                                'follow_up_instructions' => ['type' => 'STRING'],
                            ],
                            'required' => [
                                'chief_complaint',
                                'diagnosis_summary',
                                'medications',
                                'follow_up_instructions',
                            ],
                        ],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new AiSummarizationException('Clinical AI summarization service timed out or was unreachable.', 502, $e);
        }

        if ($response->failed()) {
            throw new AiSummarizationException(
                "Clinical AI summarization failed with upstream status {$response->status()}."
            );
        }

        $rawText = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($rawText) || trim($rawText) === '') {
            throw new AiSummarizationException('Clinical AI service returned an empty response.');
        }

        $decoded = json_decode($rawText, true);
        if (! is_array($decoded)) {
            throw new AiSummarizationException('Clinical AI service returned invalid JSON.');
        }

        if (
            ! isset($decoded['chief_complaint'], $decoded['diagnosis_summary'], $decoded['medications'], $decoded['follow_up_instructions'])
            || ! is_string($decoded['chief_complaint'])
            || ! is_string($decoded['diagnosis_summary'])
            || ! is_array($decoded['medications'])
            || ! is_string($decoded['follow_up_instructions'])
        ) {
            throw new AiSummarizationException('Clinical AI service response did not match the required JSON schema.');
        }

        return [
            'chief_complaint' => $decoded['chief_complaint'],
            'diagnosis_summary' => $decoded['diagnosis_summary'],
            'medications' => array_values(array_map('strval', $decoded['medications'])),
            'follow_up_instructions' => $decoded['follow_up_instructions'],
        ];
    }
}
