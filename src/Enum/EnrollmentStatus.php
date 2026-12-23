<?php

declare(strict_types=1);

namespace App\Enum;

enum EnrollmentStatus: string
{
    case Pending = 'pending';
    case Validated = 'validated';
    case Refused = 'refused';
    case Removed = 'removed';
}
