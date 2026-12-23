<?php

declare(strict_types=1);

namespace App\Enum;

enum NotificationType: string
{
    case EnrollmentValidated = 'enrollment_validated';
    case ResourcePublished = 'resource_published';
    case QuizPublished = 'quiz_published';
    case QuizResult = 'quiz_result';
    case Encouragement = 'encouragement';
}
