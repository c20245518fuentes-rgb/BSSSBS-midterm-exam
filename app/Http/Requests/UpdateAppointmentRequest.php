<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<ValidationRule|string>|string>
     */
    public function rules(): array
    {
        $appointmentRules = ['required', 'date', 'before_or_equal:'.now()->addYear()->startOfMinute()->format('Y-m-d H:i:s')];
        if ($this->input('status', Appointment::STATUS_SCHEDULED) !== Appointment::STATUS_CANCELLED) {
            $appointmentRules[] = 'after_or_equal:'.now()->addMinute()->startOfMinute()->format('Y-m-d H:i:s');
        }

        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'stylist_id' => [
                'required',
                'integer',
                Rule::exists('stylists', 'id')->where('is_archived', false),
            ],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'appointment_datetime' => $appointmentRules,
            'status' => ['sometimes', 'in:'.Appointment::STATUS_SCHEDULED.','.Appointment::STATUS_CANCELLED],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_id.exists' => 'Select an existing client.',
            'stylist_id.exists' => 'Select an active stylist.',
            'service_id.exists' => 'Select an existing service.',
            'appointment_datetime.after_or_equal' => 'Choose a future appointment time.',
            'appointment_datetime.before_or_equal' => 'Appointments can only be rescheduled up to one year in advance.',
            'status.in' => 'Appointments can only be scheduled or cancelled here; payment completes them.',
        ];
    }
}
