<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveCoverLetterTemplateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'template' => ['required', 'file', 'extensions:docx', 'max:2048'],
        ];
    }
}
