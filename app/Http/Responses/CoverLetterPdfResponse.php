<?php

namespace App\Http\Responses;

use Illuminate\Http\Response;

class CoverLetterPdfResponse extends Response
{
    public function __construct(string $pdf, string $filename)
    {
        parent::__construct($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
