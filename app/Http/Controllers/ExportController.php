<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExportJobResource;
use App\Jobs\ExportEncountersCsvJob;
use App\Models\ExportJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function exportEncounters(Request $request): JsonResponse
    {
        $exportJob = ExportJob::create([
            'user_id' => $request->user()->id,
            'type' => 'encounters_csv',
            'status' => ExportJob::STATUS_PENDING,
        ]);

        ExportEncountersCsvJob::dispatch($exportJob);

        return (new ExportJobResource($exportJob))
            ->additional([
                'success' => true,
                'message' => 'Encounters export queued successfully.',
            ])
            ->response()
            ->setStatusCode(202);
    }

    public function show(Request $request, ExportJob $exportJob): JsonResponse
    {
        $this->authorizeExportAccess($request, $exportJob);

        return (new ExportJobResource($exportJob))
            ->additional(['success' => true])
            ->response();
    }

    public function download(Request $request, ExportJob $exportJob): BinaryFileResponse|JsonResponse
    {
        $this->authorizeExportAccess($request, $exportJob);

        if ($exportJob->status !== ExportJob::STATUS_COMPLETED || ! $exportJob->file_path) {
            return response()->json([
                'success' => false,
                'message' => 'Export file is not ready for download.',
                'status' => $exportJob->status,
            ], 409);
        }

        $fullPath = storage_path('app/' . ltrim($exportJob->file_path, '/'));

        if (! file_exists($fullPath)) {
            return response()->json([
                'success' => false,
                'message' => 'Export file could not be found on disk.',
            ], 404);
        }

        return response()->download($fullPath, basename($fullPath), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function authorizeExportAccess(Request $request, ExportJob $exportJob): void
    {
        $user = $request->user();

        if ($exportJob->user_id !== $user->id && ! $user->isAdmin()) {
            abort(403, 'You are not authorized to access this export job.');
        }
    }
}
