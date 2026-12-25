<?php

declare(strict_types=1);

namespace App\Enum;

enum EnrollmentStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::APPROVED => 'Validée',
            self::REJECTED => 'Refusée',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDING => 'bg-warning-subtle text-warning-emphasis',
            self::APPROVED => 'bg-success-subtle text-success',
            self::REJECTED => 'bg-danger-subtle text-danger',
        };
    }
}
