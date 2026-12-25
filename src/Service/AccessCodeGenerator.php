<?php

declare(strict_types=1);

namespace App\Service;

class AccessCodeGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(int $groupLength = 4): string
    {
        $len = strlen(self::ALPHABET);
        $part1 = '';
        $part2 = '';
        for ($i = 0; $i < $groupLength; $i++) {
            $part1 .= self::ALPHABET[random_int(0, $len - 1)];
            $part2 .= self::ALPHABET[random_int(0, $len - 1)];
        }

        return $part1 . '-' . $part2;
    }
}
