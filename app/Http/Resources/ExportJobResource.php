<?php

namespace App\Http\Resources;

use App\Models\ExportJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExportJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->type,
            'status' => $this->status,
            'total_rows' => (int) $this->total_rows,
            'error_message' => $this->error_message,
            'download_url' => $this->status === ExportJob::STATUS_COMPLETED && $this->file_path
                ? route('api.exports.download', ['exportJob' => $this->id])
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
