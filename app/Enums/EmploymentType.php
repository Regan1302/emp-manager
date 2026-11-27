<?php

namespace App\Enums;

enum EmploymentType: string
{
    case FullTime = 'full_time';
    case Contract = 'contract';

    /** Accepts API values ("full_time") and spreadsheet labels ("Full-time"). */
    public static function fromLoose(?string $value): ?self
    {
        $key = str_replace([' ', '-'], '_', strtolower(trim((string) $value)));

        return self::tryFrom($key);
    }
}
