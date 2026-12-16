<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\Intl\Languages;

class PostingLanguage
{
    /** @return array<string, string> */
    public static function names(): array
    {
        static $names;

        return $names ??= Languages::getNames('en');
    }

    public static function code(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = Str::lower(trim($value));
        $names = self::names();

        if (isset($names[$value])) {
            return $value;
        }

        static $codesByName;
        $codesByName ??= array_flip(array_map(Str::lower(...), $names));

        return $codesByName[$value] ?? null;
    }
}
