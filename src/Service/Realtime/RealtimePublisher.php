<?php

declare(strict_types=1);

namespace App\Service\Realtime;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Publishes JSON payloads to Centrifugo's internal HTTP API.
 * Fails gracefully so the application stays 100% usable when Centrifugo is down.
 */
class RealtimePublisher
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $apiUrl,
        private readonly string $apiKey,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public function publish(string $channel, array $payload): bool
    {
        if (trim($this->apiUrl) === '') {
            return false;
        }

        try {
            $response = $this->httpClient->request('POST', $this->apiUrl, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $this->apiKey,
                ],
                'json' => [
                    'channel' => $channel,
                    'data' => $payload,
                ],
                'timeout' => 2.5,
            ]);

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return true;
            }

            $this->logger->warning('Centrifugo publish returned HTTP {status}', [
                'status' => $status,
                'channel' => $channel,
            ]);

            return false;
        } catch (\Throwable $e) {
            $this->logger->info('Centrifugo indisponible (notification conservée en base) : {message}', [
                'message' => $e->getMessage(),
                'channel' => $channel,
            ]);

            return false;
        }
    }
}
