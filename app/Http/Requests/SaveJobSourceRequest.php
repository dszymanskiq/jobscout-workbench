<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveJobSourceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url:http,https', 'max:2048'],
            'search_url' => ['nullable', 'url:http,https', 'max:2048'],
            'search_instructions' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'url' => 'starting URL',
            'search_url' => 'search URL',
        ];
    }
}
