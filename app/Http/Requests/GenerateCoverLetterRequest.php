<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateCoverLetterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'language' => ['nullable', 'string', 'max:80'],
            'revision_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
