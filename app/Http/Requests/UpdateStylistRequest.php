<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStylistRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['name', 'specialization'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $normalized[$field] = trim(strip_tags($value));
            }
        }

        if (is_string($this->input('phone'))) {
            $phone = trim($this->input('phone'));
            $digits = preg_replace('/\D+/', '', $phone) ?? '';
            $normalized['phone'] = str_starts_with($phone, '+') ? '+'.$digits : $digits;
        }

        $this->merge($normalized);
    }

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
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'max:13',
                'regex:/^\+?\d{11,12}$/',
                Rule::unique('stylists', 'phone')->ignore($this->route('stylist')),
            ],
            'specialization' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number with 11 to 12 digits (e.g. 09171234567 or +639171234567).',
            'phone.unique' => 'A stylist with this phone number already exists.',
        ];
    }
}
