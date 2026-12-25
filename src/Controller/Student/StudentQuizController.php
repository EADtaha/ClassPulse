<?php

declare(strict_types=1);

namespace App\Controller\Student;

use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Repository\CompetencyMasteryRepository;
use App\Security\Voter\QuizVoter;
use App\Service\QuizAttemptManager;
use App\Service\RemediationPathBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student')]
#[IsGranted('ROLE_STUDENT')]
class StudentQuizController extends AbstractController
{
    #[Route('/quizzes/{id}/start', name: 'app_student_quiz_start', methods: ['POST'])]
    public function start(
        Quiz $quiz,
        Request $request,
        QuizAttemptManager $attemptManager,
    ): Response {
        if (!$this->isCsrfTokenValid('start_quiz_' . $quiz->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->denyAccessUnlessGranted(QuizVoter::TAKE, $quiz);

        /** @var User $student */
        $student = $this->getUser();

        try {
            $attempt = $attemptManager->startAttempt($quiz, $student);

            return $this->redirectToRoute('app_student_attempt_take', ['id' => $attempt->getId()]);
        } catch (\Throwable $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_student_course_show', ['id' => $quiz->getCourse()?->getId()]);
        }
    }

    #[Route('/attempts/{id}', name: 'app_student_attempt_take', methods: ['GET'])]
    public function take(QuizAttempt $attempt, QuizAttemptManager $attemptManager): Response
    {
        /** @var User $student */
        $student = $this->getUser();
        if ($attempt->getStudent()?->getId() !== $student->getId()) {
            throw $this->createAccessDeniedException();
        }

        // Trigger auto-finalization on next request if expired (CDC §6.3)
        if ($attempt->isSubmitted() || $attemptManager->finalizeIfExpired($attempt)) {
            return $this->redirectToRoute('app_student_attempt_result', ['id' => $attempt->getId()]);
        }

        $remainingSeconds = max(0, $attempt->getDeadlineAt()->getTimestamp() - time());

        return $this->render('student/quiz/take.html.twig', [
            'attempt' => $attempt,
            'quiz' => $attempt->getQuiz(),
            'remainingSeconds' => $remainingSeconds,
        ]);
    }

    #[Route('/attempts/{id}/answer', name: 'app_student_attempt_answer', methods: ['POST'])]
    public function saveAnswer(
        QuizAttempt $attempt,
        Request $request,
        QuizAttemptManager $attemptManager,
    ): JsonResponse {
        /** @var User $student */
        $student = $this->getUser();
        if ($attempt->getStudent()?->getId() !== $student->getId()) {
            return new JsonResponse(['error' => 'Accès refusé.'], Response::HTTP_FORBIDDEN);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Corps JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $token = (string) ($payload['_token'] ?? $request->headers->get('X-CSRF-Token', ''));
        if (!$this->isCsrfTokenValid('attempt_answer_' . $attempt->getId(), $token)) {
            return new JsonResponse(['error' => 'Jeton CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        $questionId = (int) ($payload['questionId'] ?? 0);
        $answerIds = is_array($payload['answerIds'] ?? null)
            ? array_map('intval', $payload['answerIds'])
            : [];

        try {
            $saved = $attemptManager->saveAnswer($attempt, $questionId, $answerIds);

            return new JsonResponse([
                'saved' => $saved,
                'expired' => $attempt->isPastGracePeriod(),
                'submitted' => $attempt->isSubmitted(),
                'answeredCount' => $attempt->getAnsweredCount(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/attempts/{id}/submit', name: 'app_student_attempt_submit', methods: ['POST'])]
    public function submit(
        QuizAttempt $attempt,
        Request $request,
        QuizAttemptManager $attemptManager,
    ): Response {
        /** @var User $student */
        $student = $this->getUser();
        if ($attempt->getStudent()?->getId() !== $student->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('submit_attempt_' . $attempt->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $attemptManager->finalizeAttempt($attempt);
        $this->addFlash('success', 'Quiz soumis et corrigé ! Votre maîtrise par compétence a été recalculée.');

        return $this->redirectToRoute('app_student_attempt_result', ['id' => $attempt->getId()]);
    }

    #[Route('/attempts/{id}/result', name: 'app_student_attempt_result', methods: ['GET'])]
    public function result(
        QuizAttempt $attempt,
        CompetencyMasteryRepository $masteryRepository,
        RemediationPathBuilder $remediationBuilder,
    ): Response {
        /** @var User $student */
        $student = $this->getUser();
        if ($attempt->getStudent()?->getId() !== $student->getId()) {
            throw $this->createAccessDeniedException();
        }

        $course = $attempt->getQuiz()?->getCourse();
        $masteries = $course !== null ? $masteryRepository->findByStudent($student, $course) : [];
        $radarLabels = [];
        $radarValues = [];
        foreach ($masteries as $m) {
            $radarLabels[] = $m->getCompetency()?->getName() ?? '';
            $radarValues[] = $m->getPercentage() ?? 0;
        }

        return $this->render('student/quiz/result.html.twig', [
            'attempt' => $attempt,
            'quiz' => $attempt->getQuiz(),
            'course' => $course,
            'masteries' => $masteries,
            'radarLabels' => $radarLabels,
            'radarValues' => $radarValues,
            'remediation' => $remediationBuilder->buildForStudent($student),
        ]);
    }
}
