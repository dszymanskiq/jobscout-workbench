<?php

namespace App\Enums;

enum JobTypeKind: string
{
    case Vacancy = 'vacancy';
    case Contact = 'contact';

    public function label(): string
    {
        return match ($this) {
            self::Vacancy => 'Vacancies',
            self::Contact => 'Recruiting contacts',
        };
    }
}
