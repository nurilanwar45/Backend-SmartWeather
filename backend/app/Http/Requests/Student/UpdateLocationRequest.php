<?php

namespace App\Http\Requests\Student;

use App\Models\SavedLocation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLocationRequest extends FormRequest
{
    private ?SavedLocation $ownedLocation = null;

    public function authorize(): bool
    {
        $this->ownedLocation = $this->user()
            ->savedLocations()
            ->findOrFail((int) $this->route('location'));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'label' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && trim($value) === '') {
                        $fail('The '.$attribute.' field must not be blank.');
                    }
                },
            ],
            'type' => [
                'required',
                'string',
                Rule::in(['origin', 'campus']),
            ],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function savedLocation(): SavedLocation
    {
        return $this->ownedLocation ??= $this->user()
            ->savedLocations()
            ->findOrFail((int) $this->route('location'));
    }
}
