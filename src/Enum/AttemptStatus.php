<?php

declare(strict_types=1);

namespace App\Enum;

enum AttemptStatus: string
{
    case IN_PROGRESS = 'in_progress';
    case SUBMITTED = 'submitted';

    public function label(): string
    {
        return match ($this) {
            self::IN_PROGRESS => 'En cours',
            self::SUBMITTED => 'Finalisée',
        };
    }
}
