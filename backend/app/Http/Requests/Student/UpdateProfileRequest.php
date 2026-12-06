<?php

namespace App\Http\Requests\Student;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'transport_mode' => [
                'required',
                'string',
                Rule::in([
                    'walking',
                    'bicycle',
                    'motorcycle',
                    'car',
                    'public_transport',
                ]),
            ],
            'arrival_buffer_min' => [
                'required',
                'integer',
                'min:0',
                'max:120',
            ],
        ];
    }
}
