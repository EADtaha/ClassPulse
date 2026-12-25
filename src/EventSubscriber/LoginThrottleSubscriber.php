<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\LoginThrottleService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\HttpFoundation\RequestStack;

class LoginThrottleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoginThrottleService $throttleService,
        private readonly RequestStack $requestStack,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckPassportEvent::class => ['onCheckPassport', 512],
            LoginFailureEvent::class => 'onLoginFailure',
            LoginSuccessEvent::class => 'onLoginSuccess',
        ];
    }

    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || $request->attributes->get('_route') !== 'app_login') {
            return;
        }

        $passport = $event->getPassport();
        if (!$passport->hasBadge(UserBadge::class)) {
            return;
        }

        /** @var UserBadge $badge */
        $badge = $passport->getBadge(UserBadge::class);
        $email = $badge->getUserIdentifier();
        $ip = $request->getClientIp() ?? 'unknown';

        if ($this->throttleService->isBlocked($email, $ip)) {
            throw new CustomUserMessageAuthenticationException(
                'Trop de tentatives de connexion échouées. Veuillez patienter 15 minutes avant de réessayer.'
            );
        }
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        $email = (string) $request->request->get('_username', '');
        $ip = $request->getClientIp() ?? 'unknown';
        if ($email !== '') {
            $this->throttleService->recordFailure($email, $ip);
        }
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        $email = $event->getUser()->getUserIdentifier();
        $ip = $request->getClientIp() ?? 'unknown';
        $this->throttleService->reset($email, $ip);
    }
}
