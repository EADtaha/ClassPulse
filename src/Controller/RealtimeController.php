<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Service\Realtime\RealtimeTokenGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class RealtimeController extends AbstractController
{
    #[Route('/realtime/token', name: 'app_realtime_token', methods: ['GET'])]
    public function token(
        RealtimeTokenGenerator $tokenGenerator,
        string $centrifugoWsUrl,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Authentification requise.'], Response::HTTP_UNAUTHORIZED);
        }

        $data = $tokenGenerator->generateForUser($user);

        return new JsonResponse([
            'token' => $data['token'],
            'channel' => $data['channel'],
            'expiresAt' => $data['expiresAt'],
            'wsUrl' => $centrifugoWsUrl,
        ]);
    }

    #[Route('/notifications/unread', name: 'app_notifications_unread', methods: ['GET'])]
    public function unread(NotificationRepository $notificationRepository): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Authentification requise.'], Response::HTTP_UNAUTHORIZED);
        }

        $unread = $notificationRepository->findUnreadForUser($user, 15);

        return new JsonResponse([
            'count' => $notificationRepository->countUnreadForUser($user),
            'items' => array_map(static fn (Notification $n): array => $n->toArray(), $unread),
        ]);
    }

    #[Route('/notifications/{id}/read', name: 'app_notification_mark_read', methods: ['POST'])]
    public function markRead(
        Notification $notification,
        Request $request,
        EntityManagerInterface $em,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User || $notification->getRecipient()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($request->isXmlHttpRequest() || $request->getPreferredFormat() === 'json') {
            $notification->setIsRead(true);
            $em->flush();

            return new JsonResponse(['ok' => true]);
        }

        if ($this->isCsrfTokenValid('notif_read_' . $notification->getId(), (string) $request->request->get('_token'))) {
            $notification->setIsRead(true);
            $em->flush();
        }

        $link = $notification->getLink();
        if ($link !== null && str_starts_with($link, '/')) {
            return $this->redirect($link);
        }

        return $this->redirectToRoute($user->isStudent() ? 'app_student_notifications' : 'app_dashboard_redirect');
    }

    #[Route('/notifications/read-all', name: 'app_notifications_read_all', methods: ['POST'])]
    public function markAllRead(
        Request $request,
        NotificationRepository $notificationRepository,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('notif_read_all', (string) $request->request->get('_token')) && !$request->isXmlHttpRequest()) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $notificationRepository->markAllReadForUser($user);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['ok' => true]);
        }

        $this->addFlash('success', 'Toutes vos notifications ont été marquées comme lues.');

        return $this->redirectToRoute($user->isStudent() ? 'app_student_notifications' : 'app_dashboard_redirect');
    }
}
