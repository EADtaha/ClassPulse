<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use App\Service\Realtime\RealtimeTokenGenerator;
use PHPUnit\Framework\TestCase;

class RealtimeTokenGeneratorTest extends TestCase
{
    public function testGeneratesValidJwtWithPersonalChannelAnd10MinExpiry(): void
    {
        $generator = new RealtimeTokenGenerator('super-secret-hmac-key-for-testing-123456', 600);

        $user = new User();
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setValue($user, 77);

        $now = 1700000000;
        $data = $generator->generateForUser($user, $now);

        self::assertSame('notifications:u77', $data['channel']);
        self::assertSame($now + 600, $data['expiresAt']);

        $payload = $generator->decodeAndVerify($data['token']);
        self::assertSame('77', $payload['sub']);
        self::assertSame(['notifications:u77'], $payload['channels']);
        self::assertSame($now + 600, $payload['exp']);
    }

    public function testTamperedTokenIsRejected(): void
    {
        $generator = new RealtimeTokenGenerator('super-secret-hmac-key-for-testing-123456', 600);
        $user = new User();
        $data = $generator->generateForUser($user);

        $this->expectException(\InvalidArgumentException::class);
        $generator->decodeAndVerify($data['token'] . 'tamper');
    }
}
