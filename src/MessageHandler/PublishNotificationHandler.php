<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PublishNotification;
use App\Service\Realtime\RealtimePublisher;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class PublishNotificationHandler
{
    public function __construct(private readonly RealtimePublisher $realtimePublisher)
    {
    }

    public function __invoke(PublishNotification $message): void
    {
        $channel = sprintf('notifications:u%d', $message->recipientId);
        $this->realtimePublisher->publish($channel, [
            'id' => $message->notificationId,
            'type' => $message->type,
            'message' => $message->message,
            'link' => $message->link,
            'isRead' => false,
            'createdAt' => $message->createdAt,
        ]);
    }
}
