<?php

declare(strict_types=1);

namespace App\Service\Storage;

class FileStorageFactory
{
    public function __construct(
        private readonly string $storageDriver,
        private readonly LocalPrivateFileStorage $localStorage,
        private readonly S3CompatibleFileStorage $s3Storage,
    ) {
    }

    public function create(): FileStorageInterface
    {
        return strtolower($this->storageDriver) === 's3'
            ? $this->s3Storage
            : $this->localStorage;
    }
}
