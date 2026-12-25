<?php

declare(strict_types=1);

namespace App\Service\Realtime;

use App\Entity\User;

/**
 * Generates short-lived HMAC-SHA256 JWT tokens for Centrifugo WebSocket authentication.
 * Forces each user onto their sole personal channel: notifications:u<id>.
 */
class RealtimeTokenGenerator
{
    public function __construct(
        private readonly string $hmacSecret,
        private readonly int $ttlSeconds = 600,
    ) {
    }

    public function getChannelForUser(User $user): string
    {
        return sprintf('notifications:u%d', $user->getId() ?? 0);
    }

    /** @return array{token: string, channel: string, expiresAt: int} */
    public function generateForUser(User $user, ?int $now = null): array
    {
        $issuedAt = $now ?? time();
        $expiresAt = $issuedAt + $this->ttlSeconds;
        $channel = $this->getChannelForUser($user);

        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'sub' => (string) ($user->getId() ?? 0),
            'channels' => [$channel],
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ];

        $segments = [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
        ];

        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $this->hmacSecret, true);
        $segments[] = $this->base64UrlEncode($signature);

        return [
            'token' => implode('.', $segments),
            'channel' => $channel,
            'expiresAt' => $expiresAt,
        ];
    }

    /**
     * Decodes and verifies a token (useful for unit tests and diagnostics).
     *
     * @return array<string, mixed>
     */
    public function decodeAndVerify(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Format JWT invalide.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $expectedSig = $this->base64UrlEncode(
            hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $this->hmacSecret, true)
        );

        if (!hash_equals($expectedSig, $sigB64)) {
            throw new \InvalidArgumentException('Signature JWT invalide.');
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($this->base64UrlDecode($payloadB64), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
