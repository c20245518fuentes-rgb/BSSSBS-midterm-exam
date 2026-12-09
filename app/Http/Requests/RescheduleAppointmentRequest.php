<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $appointment = $this->route('appointment');
        $user = $this->user();

        return $user !== null
            && ! $user->canManageStudio()
            && $appointment instanceof Appointment
            && $user->client()->value('id') === $appointment->client_id;
    }

    /**
     * @return array<string, list<ValidationRule|string>|string>
     */
    public function rules(): array
    {
        return [
            'stylist_id' => [
                'required',
                'integer',
                Rule::exists('stylists', 'id')->where('is_archived', false),
            ],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'appointment_datetime' => [
                'required',
                'date',
                'after_or_equal:'.now()->addMinute()->startOfMinute()->format('Y-m-d H:i:s'),
                'before_or_equal:'.now()->addYear()->startOfMinute()->format('Y-m-d H:i:s'),
            ],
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
            'appointment_datetime.before_or_equal' => 'Appointments can only be rescheduled up to one year in advance.',
        ];
    }
}
