<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Lightweight pagination helper avoiding extra vendor dependencies.
 */
class PaginationHelper
{
    /**
     * @template T
     * @param list<T> $items
     * @return array{items: list<T>, page: int, perPage: int, total: int, totalPages: int}
     */
    public function paginate(array $items, int $page = 1, int $perPage = 15): array
    {
        $total = count($items);
        $perPage = max(1, $perPage);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($items, $offset, $perPage),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'totalPages' => $totalPages,
        ];
    }
}
