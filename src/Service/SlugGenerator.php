<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\String\Slugger\AsciiSlugger;

class SlugGenerator
{
    private readonly AsciiSlugger $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger('fr');
    }

    public function slugify(string $value, bool $withSuffix = false): string
    {
        $slug = strtolower($this->slugger->slug($value)->toString());
        if ($withSuffix) {
            $slug .= '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        }

        return $slug;
    }
}
