<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'doctor_id' => ['required', 'integer', 'exists:users,id'],
            'appointment_time' => ['required', 'date', 'after:now'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
            'copay_collected' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
