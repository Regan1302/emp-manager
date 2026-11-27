<?php

namespace App\Enums;

enum EmployeeStatus: string
{
    case Active = 'active';
    case OnLeave = 'on_leave';
    case Inactive = 'inactive';

    /** Accepts API values ("on_leave") and spreadsheet labels ("On leave"). */
    public static function fromLoose(?string $value): ?self
    {
        $key = str_replace([' ', '-'], '_', strtolower(trim((string) $value)));

        return self::tryFrom($key);
    }
}
