<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'message' => ['required', 'string', 'min:1', 'max:1000'],
        ];

        if (! auth()->check()) {
            if ($this->filled('conversation_id')) {
                $rules['conversation_id'] = ['prohibited'];
            }

            return $rules;
        }

        if ($this->filled('conversation_id')) {
            $rules['conversation_id'] = [
                'required',
                Rule::exists('chat_conversations', 'id')->where('user_id', auth()->id()),
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'message.required' => 'The message field is required.',
            'message.string' => 'The message must be a string.',
            'message.min' => 'The message must be at least 1 character.',
            'message.max' => 'The message must not be greater than 1000 characters.',
            'conversation_id.exists' => 'The conversation does not exist or does not belong to you.',
            'conversation_id.prohibited' => 'Guests cannot continue a saved conversation.',
        ];
    }
}
