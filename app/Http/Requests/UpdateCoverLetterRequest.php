<?php

namespace App\Http\Requests;

use App\Models\CoverLetter;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCoverLetterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => CoverLetter::plainText($this->input('body'))]);
        }
    }

    public function rules(): array
    {
        return [
            'revision_id' => ['required', 'integer', 'min:1'],
            'body' => ['required', 'string', 'max:'.$this->route('jobOffer')->coverLetterMaxLength()],
        ];
    }
}
