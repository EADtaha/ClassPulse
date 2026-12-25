<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Event\QuizSubmittedEvent;
use App\Service\MasteryCalculator;
use App\Service\NotificationService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class QuizSubmittedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MasteryCalculator $masteryCalculator,
        private readonly NotificationService $notificationService,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            QuizSubmittedEvent::class => 'onQuizSubmitted',
        ];
    }

    public function onQuizSubmitted(QuizSubmittedEvent $event): void
    {
        $attempt = $event->getAttempt();
        $this->masteryCalculator->recalculateForAttempt($attempt);

        $student = $attempt->getStudent();
        $quiz = $attempt->getQuiz();
        if ($student === null || $quiz === null) {
            return;
        }

        $score = number_format($attempt->getScore() ?? 0.0, 1, ',', ' ');
        $link = $attempt->getId() !== null
            ? $this->urlGenerator->generate('app_student_attempt_result', ['id' => $attempt->getId()])
            : '/student/radar';

        $this->notificationService->notify(
            $student,
            'result',
            sprintf('Résultat disponible pour « %s » : %s %%. Votre maîtrise a été mise à jour.', $quiz->getTitle(), $score),
            $link,
        );
    }
}
