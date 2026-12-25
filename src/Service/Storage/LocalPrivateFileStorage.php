<?php

declare(strict_types=1);

namespace App\Service\Storage;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class LocalPrivateFileStorage implements FileStorageInterface
{
    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly string $baseDir,
        private readonly string $signingSecret,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function put(string $key, string $localFilePath, string $mimeType): void
    {
        $target = $this->resolvePath($key);
        $this->filesystem->mkdir(dirname($target));
        $this->filesystem->copy($localFilePath, $target, true);
    }

    public function delete(string $key): void
    {
        $target = $this->resolvePath($key);
        if ($this->filesystem->exists($target)) {
            $this->filesystem->remove($target);
        }
    }

    public function exists(string $key): bool
    {
        return $this->filesystem->exists($this->resolvePath($key));
    }

    public function getDriverName(): string
    {
        return 'local';
    }

    public function getPresignedDownloadUrl(string $key, string $originalName, int $ttlSeconds = 300, ?int $resourceId = null): string
    {
        $expiresAt = time() + $ttlSeconds;
        $sig = $this->sign($key, $expiresAt);

        return $this->urlGenerator->generate('app_resource_signed_download', [
            'id' => $resourceId ?? 0,
            'exp' => $expiresAt,
            'sig' => $sig,
        ], UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    public function verifySignature(string $key, int $expiresAt, string $signature): bool
    {
        if ($expiresAt < time()) {
            return false;
        }

        return hash_equals($this->sign($key, $expiresAt), $signature);
    }

    public function resolvePath(string $key): string
    {
        $normalized = ltrim(str_replace('\\', '/', $key), '/');
        if (str_contains($normalized, '..')) {
            throw new \InvalidArgumentException('Clé de stockage invalide.');
        }

        return rtrim($this->baseDir, '/') . '/' . $normalized;
    }

    private function sign(string $key, int $expiresAt): string
    {
        return hash_hmac('sha256', $key . '|' . $expiresAt, $this->signingSecret);
    }
}
