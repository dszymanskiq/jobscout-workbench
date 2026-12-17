<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveApplicationProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'application_profile' => ['present', 'nullable', 'string', 'max:8000'],
        ];
    }
}
