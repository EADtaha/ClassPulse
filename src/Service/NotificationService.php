<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Message\PublishNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Always persists notifications in DB first (source of truth),
 * then dispatches PublishNotification via Messenger for Centrifugo WebSocket push.
 */
class NotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function notify(User $recipient, string $type, string $message, ?string $link = null): Notification
    {
        $notification = new Notification();
        $notification
            ->setRecipient($recipient)
            ->setType($type)
            ->setMessage($message)
            ->setLink($link)
            ->setIsRead(false);

        $this->em->persist($notification);
        $this->em->flush();

        if ($notification->getId() !== null && $recipient->getId() !== null) {
            $this->messageBus->dispatch(new PublishNotification(
                notificationId: $notification->getId(),
                recipientId: $recipient->getId(),
                type: $type,
                message: $message,
                link: $link,
                createdAt: $notification->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ));
        }

        return $notification;
    }

    /** @param iterable<User> $recipients */
    public function notifyMany(iterable $recipients, string $type, string $message, ?string $link = null): int
    {
        $count = 0;
        foreach ($recipients as $recipient) {
            $this->notify($recipient, $type, $message, $link);
            $count++;
        }

        return $count;
    }
}
