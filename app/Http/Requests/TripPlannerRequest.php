<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TripPlannerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'number_of_travelers' => ['required', 'integer', 'min:1', 'max:50'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'transport_type' => ['nullable', 'string', 'max:50'],
            'preferences' => ['nullable', 'string', 'max:2000'],
            'province_ids' => ['nullable', 'array'],
            'province_ids.*' => ['exists:provinces,id'],
            'destination_ids' => ['nullable', 'array'],
            'destination_ids.*' => ['exists:destinations,id'],
            'language' => ['nullable', Rule::in(['en', 'km'])],
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $startDate = \Carbon\Carbon::parse($this->input('start_date'));
            $endDate = \Carbon\Carbon::parse($this->input('end_date'));
            $duration = $startDate->diffInDays($endDate) + 1;

            if ($duration > 30) {
                $validator->errors()->add(
                    'end_date',
                    'Trip duration cannot exceed 30 days.'
                );
            }

            $provinceIds = $this->input('province_ids', []);
            if (count(array_unique($provinceIds)) !== count($provinceIds)) {
                $validator->errors()->add(
                    'province_ids',
                    'Duplicate province IDs are not allowed.'
                );
            }

            $destinationIds = $this->input('destination_ids', []);
            if (count(array_unique($destinationIds)) !== count($destinationIds)) {
                $validator->errors()->add(
                    'destination_ids',
                    'Duplicate destination IDs are not allowed.'
                );
            }
        });
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.string' => 'The title must be a string.',
            'title.max' => 'The title must not be greater than 255 characters.',
            'start_date.required' => 'The start date is required.',
            'start_date.date' => 'The start date must be a valid date.',
            'start_date.after_or_equal' => 'The start date must be today or later.',
            'end_date.required' => 'The end date is required.',
            'end_date.date' => 'The end date must be a valid date.',
            'end_date.after_or_equal' => 'The end date must be the same as or after the start date.',
            'number_of_travelers.required' => 'The number of travelers is required.',
            'number_of_travelers.integer' => 'The number of travelers must be an integer.',
            'number_of_travelers.min' => 'The number of travelers must be at least 1.',
            'number_of_travelers.max' => 'The number of travelers must not exceed 50.',
            'budget.numeric' => 'The budget must be a number.',
            'budget.min' => 'The budget must not be negative.',
            'transport_type.string' => 'The transport type must be a string.',
            'transport_type.max' => 'The transport type must not be greater than 50 characters.',
            'preferences.string' => 'The preferences must be a string.',
            'preferences.max' => 'The preferences must not be greater than 2000 characters.',
            'province_ids.array' => 'The province IDs must be an array.',
            'province_ids.*.exists' => 'One or more province IDs do not exist.',
            'destination_ids.array' => 'The destination IDs must be an array.',
            'destination_ids.*.exists' => 'One or more destination IDs do not exist.',
            'language.in' => 'The language must be either en or km.',
        ];
    }
}
