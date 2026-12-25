<?php

declare(strict_types=1);

namespace App\Message;

class PublishNotification
{
    public function __construct(
        public readonly int $notificationId,
        public readonly int $recipientId,
        public readonly string $type,
        public readonly string $message,
        public readonly ?string $link,
        public readonly string $createdAt,
    ) {
    }
}
