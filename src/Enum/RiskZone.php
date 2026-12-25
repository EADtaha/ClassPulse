<?php

declare(strict_types=1);

namespace App\Enum;

enum RiskZone: string
{
    case GREEN = 'green';
    case ORANGE = 'orange';
    case RED = 'red';

    public function label(): string
    {
        return match ($this) {
            self::GREEN => 'Vert',
            self::ORANGE => 'Orange',
            self::RED => 'Rouge',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::GREEN => 'Suivi normal',
            self::ORANGE => 'À surveiller',
            self::RED => 'À contacter',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::GREEN => 'bg-success-subtle text-success',
            self::ORANGE => 'bg-warning-subtle text-warning-emphasis',
            self::RED => 'bg-danger-subtle text-danger',
        };
    }
}
