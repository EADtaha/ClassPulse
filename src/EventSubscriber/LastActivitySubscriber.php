<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Updates User::lastActivityAt at most once per hour on authenticated main requests (CDC §6.2).
 */
class LastActivitySubscriber implements EventSubscriberInterface
{
    private const THROTTLE_SECONDS = 3600;

    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', -10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getId() === null) {
            return;
        }

        $now = new \DateTimeImmutable();
        $last = $user->getLastActivityAt();
        if ($last !== null && ($now->getTimestamp() - $last->getTimestamp()) < self::THROTTLE_SECONDS) {
            return;
        }

        $user->setLastActivityAt($now);
        $this->em->flush();
    }
}
