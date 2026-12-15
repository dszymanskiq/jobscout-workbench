<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveCoverLetterInstructionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'cover_letter_instructions' => ['present', 'nullable', 'string', 'max:4000'],
        ];
    }
}
