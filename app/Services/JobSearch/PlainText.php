<?php

namespace App\Services\JobSearch;

use Illuminate\Support\Str;

class PlainText
{
    public static function from(mixed $value, int $length = 255): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = Str::of($value)
            ->replaceMatches('~</(?:p|li|div|h[1-6])>|<br\s*/?>~i', ' ')
            ->stripTags()
            ->value();

        $text = Str::of(html_entity_decode($text, ENT_QUOTES | ENT_HTML5))
            ->replaceMatches('/[\x00-\x08\x0E-\x1F\x7F]/', '')
            ->squish()
            ->substr(0, $length)
            ->value();

        return $text === '' ? null : $text;
    }
}
