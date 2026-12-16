<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJobApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['sent' => ['required', 'boolean']];
    }
}
