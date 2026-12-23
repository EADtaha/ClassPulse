<?php

declare(strict_types=1);

namespace App\Enum;

enum ResourceType: string
{
    case File = 'file';
    case Link = 'link';
}
