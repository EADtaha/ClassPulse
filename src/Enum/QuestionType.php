<?php

declare(strict_types=1);

namespace App\Enum;

enum QuestionType: string
{
    case SINGLE_CHOICE = 'single_choice';
    case MULTIPLE_CHOICE = 'multiple_choice';
    case TRUE_FALSE = 'true_false';

    public function label(): string
    {
        return match ($this) {
            self::SINGLE_CHOICE => 'Choix unique',
            self::MULTIPLE_CHOICE => 'Choix multiple',
            self::TRUE_FALSE => 'Vrai / Faux',
        };
    }
}
