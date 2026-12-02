<?php

namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class ClinicalAuditObserver
{
    /**
     * Sensitive fields that must never be stored in plaintext in audit logs.
     *
     * @var array<int, string>
     */
    private const SENSITIVE_FIELDS = [
        'password',
        'remember_token',
        'ssn',
        'national_id',
    ];

    public function created(Model $model): void
    {
        $this->record(
            model: $model,
            event: 'created',
            oldValues: null,
            newValues: $this->redact($model->getAttributes()),
        );
    }

    public function updated(Model $model): void
    {
        $dirty = Arr::except($model->getDirty(), ['updated_at']);

        if ($dirty === []) {
            return;
        }

        $oldValues = [];
        foreach (array_keys($dirty) as $attribute) {
            $oldValues[$attribute] = $model->getOriginal($attribute);
        }

        $this->record(
            model: $model,
            event: 'updated',
            oldValues: $this->redact($oldValues),
            newValues: $this->redact($dirty),
        );
    }

    public function deleted(Model $model): void
    {
        $this->record(
            model: $model,
            event: 'deleted',
            oldValues: $this->redact($model->getOriginal()),
            newValues: null,
        );
    }

    private function record(
        Model $model,
        string $event,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        AuditLog::create([
            'user_id' => Auth::id(),
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'event' => $event,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function redact(array $attributes): array
    {
        foreach (self::SENSITIVE_FIELDS as $field) {
            if (array_key_exists($field, $attributes) && $attributes[$field] !== null) {
                $attributes[$field] = '[REDACTED]';
            }
        }

        return $attributes;
    }
}
