<?php

declare(strict_types=1);

namespace App\Enum;

enum QuizAttemptStatus: string
{
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Expired = 'expired';
}
