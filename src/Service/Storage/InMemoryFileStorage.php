<?php

declare(strict_types=1);

namespace App\Service\Storage;

class InMemoryFileStorage implements FileStorageInterface
{
    /** @var array<string, array{content: string, mimeType: string}> */
    private array $objects = [];

    public function put(string $key, string $localFilePath, string $mimeType): void
    {
        $content = file_get_contents($localFilePath);
        if ($content === false) {
            throw new \RuntimeException('Impossible de lire le fichier.');
        }

        $this->objects[$key] = [
            'content' => $content,
            'mimeType' => $mimeType,
        ];
    }

    public function delete(string $key): void
    {
        unset($this->objects[$key]);
    }

    public function exists(string $key): bool
    {
        return isset($this->objects[$key]);
    }

    public function getDriverName(): string
    {
        return 'memory';
    }

    public function getPresignedDownloadUrl(string $key, string $originalName, int $ttlSeconds = 300, ?int $resourceId = null): string
    {
        return sprintf('https://storage.test/%s?expires=%d', $key, time() + $ttlSeconds);
    }

    /** @return list<string> */
    public function getStoredKeys(): array
    {
        return array_keys($this->objects);
    }
}
