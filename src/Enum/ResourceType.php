<?php

declare(strict_types=1);

namespace App\Enum;

enum ResourceType: string
{
    case FILE = 'file';
    case LINK = 'link';

    public function label(): string
    {
        return match ($this) {
            self::FILE => 'Fichier',
            self::LINK => 'Lien externe',
        };
    }
}
