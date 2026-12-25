<?php

declare(strict_types=1);

namespace App\Service\Storage;

use App\Entity\Course;
use App\Entity\Resource;
use App\Enum\ResourceType;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileStorage
{
    public const MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024; // 20 Mo

    /** @var array<string, list<string>> */
    public const ALLOWED_EXTENSIONS_MIME = [
        'pdf' => ['application/pdf'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/octet-stream',
        ],
        'pptx' => [
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    public function __construct(private readonly FileStorageInterface $adapter)
    {
    }

    public function getDriverName(): string
    {
        return $this->adapter->getDriverName();
    }

    /**
     * Generates a server-side UUID key with zero trace of the original filename.
     * Format: courses/{courseId}/resources/{uuid}.{ext}
     */
    public function generateKey(int $courseId, string $extension): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        $cleanExt = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?: 'bin');

        return sprintf('courses/%d/resources/%s.%s', $courseId, $uuid, $cleanExt);
    }

    /**
     * Validates MIME, extension, and size, uploads object, populates Resource metadata.
     * Supports compensating delete callback if DB persistence fails.
     *
     * @param callable(Resource): void|null $persistCallback
     */
    public function storeUploadedFile(
        UploadedFile $file,
        Course $course,
        Resource $resource,
        ?callable $persistCallback = null,
    ): Resource {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('Le fichier téléversé est invalide.');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_FILE_SIZE_BYTES) {
            throw new \InvalidArgumentException('La taille du fichier doit être inférieure ou égale à 20 Mo.');
        }

        $originalName = $file->getClientOriginalName();
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED_EXTENSIONS_MIME[$ext])) {
            throw new \InvalidArgumentException('Format non autorisé. Formats acceptés : PDF, DOCX, PPTX.');
        }

        $realMime = $this->detectMimeType($file->getPathname());
        if (!in_array($realMime, self::ALLOWED_EXTENSIONS_MIME[$ext], true)) {
            throw new \InvalidArgumentException(sprintf('Type MIME réel non autorisé (%s).', $realMime));
        }

        $key = $this->generateKey($course->getId() ?? 0, $ext);
        $checksum = hash_file('sha256', $file->getPathname()) ?: null;

        $this->adapter->put($key, $file->getPathname(), $realMime);

        $resource
            ->setType(ResourceType::FILE)
            ->setStorageKey($key)
            ->setOriginalName(basename($originalName))
            ->setMimeType($realMime)
            ->setSizeBytes($size)
            ->setChecksum($checksum)
            ->setUrl(null);

        if ($persistCallback !== null) {
            try {
                $persistCallback($resource);
            } catch (\Throwable $e) {
                // Compensating delete: never leave orphaned object if DB save fails
                $this->adapter->delete($key);
                throw $e;
            }
        }

        return $resource;
    }

    public function deleteResourceObject(Resource $resource): void
    {
        if ($resource->getStorageKey() !== null) {
            $this->adapter->delete($resource->getStorageKey());
        }
    }

    public function getDownloadUrl(Resource $resource, int $ttlSeconds = 300): string
    {
        $key = $resource->getStorageKey();
        if ($key === null) {
            throw new \LogicException('Cette ressource ne possède pas de fichier stocké.');
        }

        return $this->adapter->getPresignedDownloadUrl(
            $key,
            $resource->getOriginalName() ?? 'document',
            $ttlSeconds,
            $resource->getId(),
        );
    }

    private function detectMimeType(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);

        return is_string($mime) ? $mime : 'application/octet-stream';
    }
}
