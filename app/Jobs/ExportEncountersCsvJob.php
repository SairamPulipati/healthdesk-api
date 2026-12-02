<?php

namespace App\Jobs;

use App\Models\Encounter;
use App\Models\ExportJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

class ExportEncountersCsvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly ExportJob $exportJob,
    ) {}

    public function handle(): void
    {
        $this->exportJob->update([
            'status' => ExportJob::STATUS_PROCESSING,
            'error_message' => null,
        ]);

        // Prevent Laravel's in-memory query log from accumulating across 250k+ rows.
        DB::connection()->disableQueryLog();

        $directory = storage_path('app/exports');
        File::ensureDirectoryExists($directory);

        $filename = sprintf('encounters_export_%d_%s.csv', $this->exportJob->id, now()->format('Ymd_His'));
        $relativePath = "exports/{$filename}";
        $fullPath = "{$directory}/{$filename}";

        $handle = fopen($fullPath, 'w');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open export file for writing: {$fullPath}");
        }

        $totalRows = 0;

        try {
            // UTF-8 BOM for clean Excel compatibility.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Encounter ID',
                'Appointment ID',
                'Patient First Name',
                'Patient Last Name',
                'Doctor Name',
                'Systolic BP',
                'Diastolic BP',
                'Pulse Rate',
                'Temperature',
                'Oxygen SpO2',
                'Weight (kg)',
                'Assessment',
                'Signed',
                'Signed At',
                'Created At',
            ]);

            // Single SQL query via leftJoin + unbuffered cursor() generator for flat ~15MB RAM.
            $cursor = Encounter::query()
                ->leftJoin('patients', 'encounters.patient_id', '=', 'patients.id')
                ->leftJoin('users as doctors', 'encounters.doctor_id', '=', 'doctors.id')
                ->select([
                    'encounters.id',
                    'encounters.appointment_id',
                    'encounters.systolic_bp',
                    'encounters.diastolic_bp',
                    'encounters.pulse_rate',
                    'encounters.temperature',
                    'encounters.oxygen_spo2',
                    'encounters.weight_kg',
                    'encounters.assessment',
                    'encounters.is_signed',
                    'encounters.signed_at',
                    'encounters.created_at',
                    'patients.first_name as patient_first_name',
                    'patients.last_name as patient_last_name',
                    'doctors.name as doctor_name',
                ])
                ->orderBy('encounters.id')
                ->cursor();

            foreach ($cursor as $encounter) {
                fputcsv($handle, [
                    $encounter->id,
                    $encounter->appointment_id,
                    $encounter->patient_first_name ?? '',
                    $encounter->patient_last_name ?? '',
                    $encounter->doctor_name ?? '',
                    $encounter->systolic_bp,
                    $encounter->diastolic_bp,
                    $encounter->pulse_rate,
                    $encounter->temperature,
                    $encounter->oxygen_spo2,
                    $encounter->weight_kg,
                    $encounter->assessment ?? '',
                    $encounter->is_signed ? 'Yes' : 'No',
                    $encounter->signed_at?->toIso8601String() ?? '',
                    $encounter->created_at?->toIso8601String() ?? '',
                ]);

                $totalRows++;
            }
        } finally {
            fclose($handle);
        }

        $this->exportJob->update([
            'status' => ExportJob::STATUS_COMPLETED,
            'file_path' => $relativePath,
            'total_rows' => $totalRows,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->exportJob->update([
            'status' => ExportJob::STATUS_FAILED,
            'error_message' => $exception->getMessage(),
        ]);
    }
}
