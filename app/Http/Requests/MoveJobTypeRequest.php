<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveJobTypeRequest extends FormRequest
{
    public function rules(): array
    {
        return ['direction' => ['required', 'in:up,down']];
    }
}
