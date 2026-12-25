<?php

declare(strict_types=1);

namespace App\Service\Storage;

interface FileStorageInterface
{
    public function put(string $key, string $localFilePath, string $mimeType): void;

    public function delete(string $key): void;

    public function exists(string $key): bool;

    public function getDriverName(): string;

    /**
     * Generates a temporary presigned download URL (5 min default).
     */
    public function getPresignedDownloadUrl(string $key, string $originalName, int $ttlSeconds = 300, ?int $resourceId = null): string;
}
