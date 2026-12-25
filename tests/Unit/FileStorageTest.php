<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Course;
use App\Entity\Resource;
use App\Service\Storage\FileStorage;
use App\Service\Storage\InMemoryFileStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileStorageTest extends TestCase
{
    public function testGenerateKeyIsUniqueAndContainsNoOriginalFilename(): void
    {
        $adapter = new InMemoryFileStorage();
        $storage = new FileStorage($adapter);

        $key1 = $storage->generateKey(42, 'pdf');
        $key2 = $storage->generateKey(42, 'pdf');

        self::assertNotSame($key1, $key2);
        self::assertMatchesRegularExpression('#^courses/42/resources/[0-9a-f-]{36}\.pdf$#', $key1);
        self::assertStringNotContainsString('secret', $key1);
    }

    public function testCompensatingDeleteOnPersistenceFailure(): void
    {
        $adapter = new InMemoryFileStorage();
        $storage = new FileStorage($adapter);

        $tmp = tempnam(sys_get_temp_dir(), 'cp_test_');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $uploaded = new UploadedFile($tmp, 'mon-secret-rapport.pdf', 'application/pdf', null, true);

        $course = new Course();
        $resource = new Resource();

        try {
            $storage->storeUploadedFile($uploaded, $course, $resource, static function (): void {
                throw new \RuntimeException('DB failure');
            });
            self::fail('Expected RuntimeException');
        } catch (\RuntimeException) {
            self::assertCount(0, $adapter->getStoredKeys(), 'Uploaded object must be deleted when DB save fails');
        } finally {
            @unlink($tmp);
        }
    }
}
