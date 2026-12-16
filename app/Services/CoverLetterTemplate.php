<?php

namespace App\Services;

use Closure;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use ZipArchive;

class CoverLetterTemplate
{
    private const PLACEHOLDER = 'cover_letter';

    public function validate(string $path): void
    {
        $this->validateDocument($path);

        $this->withTemplate($path, function (TemplateProcessor $document): void {
            if (($document->getVariableCount()[self::PLACEHOLDER] ?? 0) !== 1) {
                throw new InvalidArgumentException('Add the ${cover_letter} placeholder exactly once in the DOCX template.');
            }
        });
    }

    public function pdf(string $path, string $text): string
    {
        $docx = $this->withTemplate($path, function (TemplateProcessor $document) use ($text): string {
            $document->setValue(self::PLACEHOLDER, $text);

            return File::get($document->save());
        });

        try {
            $response = Http::connectTimeout(3)->timeout(30)
                ->attach('files', $docx, 'cover-letter.docx')
                ->post(rtrim(config('services.gotenberg.url'), '/').'/forms/libreoffice/convert');
        } catch (ConnectionException $exception) {
            throw new RuntimeException('The PDF converter is unavailable. Try again in a moment.', previous: $exception);
        }

        $pdf = $response->body();

        if (! $response->successful() || ! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('The PDF converter could not open this template. Check that the DOCX opens in Word or LibreOffice.');
        }

        return $pdf;
    }

    private function validateDocument(string $path): void
    {
        $archive = new ZipArchive;

        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Upload a valid DOCX document.');
        }

        try {
            $size = 0;

            for ($index = 0; $index < $archive->numFiles; $index++) {
                $size += $archive->statIndex($index)['size'];

                if ($size > 20 * 1024 * 1024) {
                    throw new InvalidArgumentException('The DOCX template is too large when opened.');
                }
            }

            $types = $archive->getFromName('[Content_Types].xml');
            $main = $archive->getFromName('word/document.xml');
            $document = new DOMDocument;

            if ($types === false || $main === false || $main === ''
                || ! str_contains($types, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml')
                || $archive->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) !== false
                || ! $document->loadXML($main, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
                || $document->doctype !== null || $document->documentElement?->localName !== 'document') {
                throw new InvalidArgumentException('Upload a valid DOCX document without macros.');
            }
        } finally {
            $archive->close();
        }
    }

    private function withTemplate(string $path, Closure $callback): mixed
    {
        $directory = sys_get_temp_dir().'/jobscout-'.Str::uuid();
        File::makeDirectory($directory, 0700);

        $tempDirectory = Settings::getTempDir();
        $escaping = Settings::isOutputEscapingEnabled();
        Settings::setTempDir($directory);
        Settings::setOutputEscapingEnabled(true);

        try {
            return $callback(new TemplateProcessor($path));
        } finally {
            Settings::setTempDir($tempDirectory);
            Settings::setOutputEscapingEnabled($escaping);
            File::deleteDirectory($directory);
        }
    }
}
