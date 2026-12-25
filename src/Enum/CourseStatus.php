<?php

declare(strict_types=1);

namespace App\Enum;

enum CourseStatus: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Brouillon',
            self::PUBLISHED => 'Publié',
            self::ARCHIVED => 'Archivé',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'bg-secondary-subtle text-secondary',
            self::PUBLISHED => 'bg-success-subtle text-success',
            self::ARCHIVED => 'bg-warning-subtle text-warning-emphasis',
        };
    }
}
