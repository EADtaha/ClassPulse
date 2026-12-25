<?php

declare(strict_types=1);

namespace App\Service\Storage;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Pure PHP S3-compatible storage adapter (Cloudflare R2 & MinIO) using AWS Signature V4.
 * Switching MinIO -> Cloudflare R2 only requires changing env vars (STORAGE_ENDPOINT, STORAGE_BUCKET, keys).
 */
class S3CompatibleFileStorage implements FileStorageInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $endpoint,
        private readonly string $publicEndpoint,
        private readonly string $bucket,
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $region = 'auto',
    ) {
    }

    public function put(string $key, string $localFilePath, string $mimeType): void
    {
        $content = file_get_contents($localFilePath);
        if ($content === false) {
            throw new \RuntimeException('Impossible de lire le fichier temporaire.');
        }

        $payloadHash = hash('sha256', $content);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');

        $url = $this->buildObjectUrl($this->endpoint, $key);
        $parsed = parse_url($url);
        $host = ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $path = $parsed['path'] ?? '/';

        $canonicalHeaders = "content-type:{$mimeType}\nhost:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'content-type;host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "PUT\n{$path}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $credentialScope = "{$dateStamp}/{$this->region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);
        $signature = $this->signV4($dateStamp, $stringToSign);
        $authorization = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $response = $this->httpClient->request('PUT', $url, [
            'headers' => [
                'Content-Type' => $mimeType,
                'x-amz-content-sha256' => $payloadHash,
                'x-amz-date' => $amzDate,
                'Authorization' => $authorization,
            ],
            'body' => $content,
        ]);

        if ($response->getStatusCode() >= 300) {
            throw new \RuntimeException(sprintf('Échec de l\'upload S3 (%d).', $response->getStatusCode()));
        }
    }

    public function delete(string $key): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');
        $payloadHash = hash('sha256', '');

        $url = $this->buildObjectUrl($this->endpoint, $key);
        $parsed = parse_url($url);
        $host = ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $path = $parsed['path'] ?? '/';

        $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "DELETE\n{$path}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $credentialScope = "{$dateStamp}/{$this->region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);
        $signature = $this->signV4($dateStamp, $stringToSign);
        $authorization = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $this->httpClient->request('DELETE', $url, [
            'headers' => [
                'x-amz-content-sha256' => $payloadHash,
                'x-amz-date' => $amzDate,
                'Authorization' => $authorization,
            ],
        ])->getStatusCode();
    }

    public function exists(string $key): bool
    {
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $amzDate = $now->format('Ymd\THis\Z');
            $dateStamp = $now->format('Ymd');
            $payloadHash = hash('sha256', '');

            $url = $this->buildObjectUrl($this->endpoint, $key);
            $parsed = parse_url($url);
            $host = ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
            $path = $parsed['path'] ?? '/';

            $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
            $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
            $canonicalRequest = "HEAD\n{$path}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
            $credentialScope = "{$dateStamp}/{$this->region}/s3/aws4_request";
            $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);
            $signature = $this->signV4($dateStamp, $stringToSign);

            $response = $this->httpClient->request('HEAD', $url, [
                'headers' => [
                    'x-amz-content-sha256' => $payloadHash,
                    'x-amz-date' => $amzDate,
                    'Authorization' => "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}",
                ],
            ]);

            return $response->getStatusCode() === 200;
        } catch (\Throwable) {
            return false;
        }
    }

    public function getDriverName(): string
    {
        return str_contains($this->endpoint, 'r2.cloudflarestorage.com') ? 'Cloudflare R2 (S3)' : 'MinIO / S3';
    }

    public function getPresignedDownloadUrl(string $key, string $originalName, int $ttlSeconds = 300, ?int $resourceId = null): string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');
        $credentialScope = "{$dateStamp}/{$this->region}/s3/aws4_request";

        $baseUrl = $this->buildObjectUrl($this->publicEndpoint ?: $this->endpoint, $key);
        $parsed = parse_url($baseUrl);
        $host = ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $path = $parsed['path'] ?? '/';

        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName) ?: 'document';
        $params = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "{$this->accessKey}/{$credentialScope}",
            'X-Amz-Date' => $amzDate,
            'X-Amz-Expires' => (string) $ttlSeconds,
            'X-Amz-SignedHeaders' => 'host',
            'response-content-disposition' => sprintf('attachment; filename="%s"', $safeFilename),
        ];
        ksort($params);

        $canonicalQuery = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $canonicalRequest = "GET\n{$path}\n{$canonicalQuery}\nhost:{$host}\n\nhost\nUNSIGNED-PAYLOAD";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);
        $signature = $this->signV4($dateStamp, $stringToSign);

        return $baseUrl . '?' . $canonicalQuery . '&X-Amz-Signature=' . $signature;
    }

    private function buildObjectUrl(string $endpoint, string $key): string
    {
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', ltrim($key, '/'))));

        return rtrim($endpoint, '/') . '/' . rawurlencode($this->bucket) . '/' . $encodedKey;
    }

    private function signV4(string $dateStamp, string $stringToSign): string
    {
        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);

        return hash_hmac('sha256', $stringToSign, $kSigning);
    }
}
