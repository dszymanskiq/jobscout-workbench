<?php

namespace App\Http\Requests;

use App\Services\CoverLetterTemplate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

class SaveCoverLetterTemplateRequest extends FormRequest
{
    public function rules(CoverLetterTemplate $template): array
    {
        return [
            'template' => [
                'bail', 'required', 'file', 'extensions:docx', 'max:2048',
                function (string $attribute, UploadedFile $file, Closure $fail) use ($template): void {
                    try {
                        $template->validate($file->getPathname());
                    } catch (InvalidArgumentException $exception) {
                        $fail($exception->getMessage());
                    }
                },
            ],
        ];
    }
}
