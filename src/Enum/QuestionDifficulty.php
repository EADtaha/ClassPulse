<?php

declare(strict_types=1);

namespace App\Enum;

enum QuestionDifficulty: string
{
    case EASY = 'easy';
    case MEDIUM = 'medium';
    case HARD = 'hard';

    public function label(): string
    {
        return match ($this) {
            self::EASY => 'Facile',
            self::MEDIUM => 'Intermédiaire',
            self::HARD => 'Difficile',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::EASY => 'bg-success-subtle text-success',
            self::MEDIUM => 'bg-warning-subtle text-warning-emphasis',
            self::HARD => 'bg-danger-subtle text-danger',
        };
    }
}
