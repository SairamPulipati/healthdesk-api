<?php

namespace App\Http\Controllers;

use App\Http\Requests\SummarizeEncounterRequest;
use App\Services\ClinicalNoteSummarizerService;
use Illuminate\Http\JsonResponse;

class EncounterSummaryController extends Controller
{
    public function summarize(
        SummarizeEncounterRequest $request,
        ClinicalNoteSummarizerService $summarizer
    ): JsonResponse {
        $summary = $summarizer->summarize($request->validated('soap_notes'));

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }
}
