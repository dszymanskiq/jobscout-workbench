<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJobApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'sent' => ['required', 'boolean'],
            'proposed_rate' => ['exclude_unless:sent,true', 'nullable', 'string', 'max:255'],
            'notes' => ['exclude_unless:sent,true', 'nullable', 'string', 'max:4000'],
        ];
    }
}
