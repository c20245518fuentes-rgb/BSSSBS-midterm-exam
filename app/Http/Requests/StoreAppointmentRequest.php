<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<ValidationRule|string>|string>
     */
    public function rules(): array
    {
        $canManageStudio = $this->user()->canManageStudio();

        return [
            'client_id' => $canManageStudio
                ? ['required', 'integer', 'exists:clients,id']
                : ['prohibited'],
            'stylist_id' => [
                'required',
                'integer',
                Rule::exists('stylists', 'id')->where('is_archived', false),
            ],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'recurrence_frequency' => ['sometimes', 'in:none,weekly,monthly'],
            'appointment_datetime' => [
                'required',
                'date',
                'after_or_equal:'.now()->addMinute()->startOfMinute()->format('Y-m-d H:i:s'),
                'before_or_equal:'.now()->addYear()->startOfMinute()->format('Y-m-d H:i:s'),
            ],
            'status' => $canManageStudio
                ? ['sometimes', 'in:'.Appointment::STATUS_SCHEDULED.','.Appointment::STATUS_CANCELLED]
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stylist_id.exists' => 'Select an active stylist.',
            'service_id.exists' => 'Select an existing service.',
            'appointment_datetime.after_or_equal' => 'Choose a future appointment time.',
            'appointment_datetime.before_or_equal' => 'Appointments can only be booked up to one year in advance.',
        ];
    }
}
