<?php

declare(strict_types=1);

namespace App\Enum;

enum MasteryStatus: string
{
    case NotEvaluated = 'not_evaluated';
    case NotAcquired = 'not_acquired';
    case InProgress = 'in_progress';
    case Acquired = 'acquired';
}
