<?php

namespace App\Http\Requests;

use App\Enums\CodingAgent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSearchSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'agent' => ['required', Rule::enum(CodingAgent::class)],
            'max_results' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }
}
