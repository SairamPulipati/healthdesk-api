<?php

namespace Tests\Feature;

use App\Jobs\ExportEncountersCsvJob;
use App\Models\ExportJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EncounterExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_encounters_queues_job_and_returns_202_accepted(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/exports/encounters');

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_id', $admin->id)
            ->assertJsonPath('data.type', 'encounters_csv')
            ->assertJsonPath('data.status', ExportJob::STATUS_PENDING)
            ->assertJsonPath('data.download_url', null);

        $this->assertDatabaseHas('export_jobs', [
            'user_id' => $admin->id,
            'type' => 'encounters_csv',
            'status' => ExportJob::STATUS_PENDING,
        ]);

        $exportJob = ExportJob::firstOrFail();

        Queue::assertPushed(ExportEncountersCsvJob::class, function (ExportEncountersCsvJob $job) use ($exportJob) {
            return $job->exportJob->id === $exportJob->id;
        });
    }

    public function test_user_can_view_own_export_job_status_and_cannot_view_others(): void
    {
        $owner = User::factory()->create(['role' => 'doctor']);
        $otherUser = User::factory()->create(['role' => 'doctor']);

        $exportJob = ExportJob::create([
            'user_id' => $owner->id,
            'type' => 'encounters_csv',
            'status' => ExportJob::STATUS_COMPLETED,
            'file_path' => 'exports/encounters_export_1.csv',
            'total_rows' => 150,
        ]);

        Sanctum::actingAs($owner);
        $this->getJson("/api/exports/{$exportJob->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', ExportJob::STATUS_COMPLETED)
            ->assertJsonPath('data.total_rows', 150)
            ->assertJsonPath('data.download_url', route('api.exports.download', ['exportJob' => $exportJob->id]));

        Sanctum::actingAs($otherUser);
        $this->getJson("/api/exports/{$exportJob->id}")
            ->assertStatus(403);
    }
}
