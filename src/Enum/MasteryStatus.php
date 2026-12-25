<?php

declare(strict_types=1);

namespace App\Enum;

enum MasteryStatus: string
{
    case UNASSESSED = 'unassessed';
    case NOT_ACQUIRED = 'not_acquired';
    case IN_PROGRESS = 'in_progress';
    case ACQUIRED = 'acquired';

    public function label(): string
    {
        return match ($this) {
            self::UNASSESSED => 'Non évaluée',
            self::NOT_ACQUIRED => 'Non acquise',
            self::IN_PROGRESS => 'En cours',
            self::ACQUIRED => 'Acquise',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::UNASSESSED => 'bg-secondary-subtle text-secondary',
            self::NOT_ACQUIRED => 'bg-danger-subtle text-danger',
            self::IN_PROGRESS => 'bg-warning-subtle text-warning-emphasis',
            self::ACQUIRED => 'bg-success-subtle text-success',
        };
    }
}
