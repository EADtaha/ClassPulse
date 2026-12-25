<?php

declare(strict_types=1);

namespace App\Controller\Teacher;

use App\Entity\Answer;
use App\Entity\Course;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\QuizRule;
use App\Enum\EnrollmentStatus;
use App\Enum\QuestionDifficulty;
use App\Enum\QuestionType;
use App\Form\QuizType;
use App\Repository\CompetencyRepository;
use App\Repository\QuestionRepository;
use App\Repository\QuizRepository;
use App\Security\Voter\CourseVoter;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/teacher/courses/{id}')]
#[IsGranted('ROLE_TEACHER')]
class TeacherQuizController extends AbstractController
{
    #[Route('/questions', name: 'app_teacher_questions', methods: ['GET', 'POST'])]
    public function questions(
        Course $course,
        Request $request,
        QuestionRepository $questionRepository,
        CompetencyRepository $competencyRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('create_question_' . $course->getId(), (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $statement = trim((string) $request->request->get('statement', ''));
            $type = QuestionType::tryFrom((string) $request->request->get('type', 'single_choice')) ?? QuestionType::SINGLE_CHOICE;
            $difficulty = QuestionDifficulty::tryFrom((string) $request->request->get('difficulty', 'medium')) ?? QuestionDifficulty::MEDIUM;
            $explanation = trim((string) $request->request->get('explanation', '')) ?: null;
            $compIds = array_map('intval', $request->request->all('competencies'));

            $question = new Question();
            $question
                ->setStatement($statement)
                ->setType($type)
                ->setDifficulty($difficulty)
                ->setExplanation($explanation)
                ->setCourse($course);

            foreach ($compIds as $cid) {
                $comp = $competencyRepository->find($cid);
                if ($comp !== null && $comp->getCourse()?->getId() === $course->getId()) {
                    $question->addCompetency($comp);
                }
            }

            if ($type === QuestionType::TRUE_FALSE) {
                $correctBool = (string) $request->request->get('tf_correct', 'true') === 'true';
                $question->addAnswer((new Answer())->setText('Vrai')->setIsCorrect($correctBool));
                $question->addAnswer((new Answer())->setText('Faux')->setIsCorrect(!$correctBool));
            } else {
                $texts = $request->request->all('answer_text');
                $correctIndices = array_map('intval', $request->request->all('answer_correct'));
                $hasCorrect = false;
                foreach ($texts as $idx => $txt) {
                    $trimmed = trim((string) $txt);
                    if ($trimmed === '') {
                        continue;
                    }
                    $isCorrect = in_array((int) $idx, $correctIndices, true);
                    if ($isCorrect) {
                        $hasCorrect = true;
                    }
                    $question->addAnswer((new Answer())->setText($trimmed)->setIsCorrect($isCorrect));
                }

                if ($question->getAnswers()->count() < 2 || !$hasCorrect) {
                    $this->addFlash('danger', 'Ajoutez au moins 2 réponses dont au moins 1 bonne réponse.');

                    return $this->redirectToRoute('app_teacher_questions', ['id' => $course->getId()]);
                }
            }

            if ($statement === '' || $question->getCompetencies()->count() === 0) {
                $this->addFlash('danger', 'Veuillez saisir l\'énoncé et sélectionner au moins une compétence.');

                return $this->redirectToRoute('app_teacher_questions', ['id' => $course->getId()]);
            }

            $em->persist($question);
            $em->flush();
            $this->addFlash('success', 'Question ajoutée à la banque !');

            return $this->redirectToRoute('app_teacher_questions', ['id' => $course->getId()]);
        }

        $filterCompId = $request->query->getInt('competency');
        $filterDiffStr = $request->query->getString('difficulty');
        $filterComp = $filterCompId > 0 ? $competencyRepository->find($filterCompId) : null;
        $filterDiff = QuestionDifficulty::tryFrom($filterDiffStr);

        return $this->render('teacher/courses/questions.html.twig', [
            'course' => $course,
            'questions' => $questionRepository->findByCourseWithRelations($course, $filterComp, $filterDiff),
            'competencies' => $competencyRepository->findByCourseOrdered($course),
            'filterComp' => $filterComp,
            'filterDiff' => $filterDiff,
        ]);
    }

    #[Route('/questions/{questionId}/delete', name: 'app_teacher_question_delete', methods: ['POST'])]
    public function deleteQuestion(
        Course $course,
        int $questionId,
        Request $request,
        QuestionRepository $questionRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('del_q_' . $questionId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $q = $questionRepository->find($questionId);
        if ($q !== null && $q->getCourse()?->getId() === $course->getId()) {
            $em->remove($q);
            $em->flush();
            $this->addFlash('success', 'Question supprimée.');
        }

        return $this->redirectToRoute('app_teacher_questions', ['id' => $course->getId()]);
    }

    #[Route('/quizzes', name: 'app_teacher_quizzes', methods: ['GET', 'POST'])]
    public function quizzes(
        Course $course,
        Request $request,
        CompetencyRepository $competencyRepository,
        NotificationService $notificationService,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $quiz = new Quiz();
        $quiz->setCourse($course);
        $form = $this->createForm(QuizType::class, $quiz);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ruleCompIds = $request->request->all('rule_competency');
            $ruleCounts = $request->request->all('rule_count');
            $ruleDiffs = $request->request->all('rule_difficulty');

            $addedRules = 0;
            foreach ($ruleCompIds as $idx => $cid) {
                $comp = $competencyRepository->find((int) $cid);
                $count = max(0, (int) ($ruleCounts[$idx] ?? 0));
                if ($comp === null || $comp->getCourse()?->getId() !== $course->getId() || $count === 0) {
                    continue;
                }
                $rule = new QuizRule();
                $rule
                    ->setCompetency($comp)
                    ->setNumberOfQuestions($count)
                    ->setDifficulty(QuestionDifficulty::tryFrom((string) ($ruleDiffs[$idx] ?? '')));
                $quiz->addRule($rule);
                $addedRules++;
            }

            if ($addedRules === 0) {
                $this->addFlash('danger', 'Ajoutez au moins une règle de tirage avec au moins 1 question.');
            } else {
                $em->persist($quiz);
                $em->flush();

                $recipients = [];
                foreach ($course->getEnrollments() as $enrollment) {
                    if ($enrollment->getStatus() === EnrollmentStatus::APPROVED && $enrollment->getStudent() !== null) {
                        $recipients[] = $enrollment->getStudent();
                    }
                }
                $notificationService->notifyMany(
                    $recipients,
                    'quiz',
                    sprintf('Nouveau quiz publié dans « %s » : %s (ferme le %s)', $course->getTitle(), $quiz->getTitle(), $quiz->getClosesAt()->format('d/m à H:i')),
                    '/student/courses/' . $course->getId(),
                );

                $this->addFlash('success', 'Quiz créé et étudiants notifiés !');

                return $this->redirectToRoute('app_teacher_quizzes', ['id' => $course->getId()]);
            }
        }

        return $this->render('teacher/courses/quizzes.html.twig', [
            'course' => $course,
            'form' => $form,
            'competencies' => $competencyRepository->findByCourseOrdered($course),
        ]);
    }

    #[Route('/quizzes/{quizId}/duplicate', name: 'app_teacher_quiz_duplicate', methods: ['POST'])]
    public function duplicateQuiz(
        Course $course,
        int $quizId,
        Request $request,
        QuizRepository $quizRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('dup_quiz_' . $quizId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $orig = $quizRepository->find($quizId);
        if ($orig === null || $orig->getCourse()?->getId() !== $course->getId()) {
            throw $this->createNotFoundException();
        }

        $copy = new Quiz();
        $copy->setTitle($orig->getTitle() . ' (copie)')
            ->setDescription($orig->getDescription())
            ->setCourse($course)
            ->setOpensAt(new \DateTimeImmutable())
            ->setClosesAt(new \DateTimeImmutable('+7 days'))
            ->setDurationMinutes($orig->getDurationMinutes())
            ->setMaxAttempts($orig->getMaxAttempts())
            ->setIsRemediation($orig->isRemediation())
            ->setIsLocked(false);

        foreach ($orig->getRules() as $r) {
            $newRule = new QuizRule();
            $newRule->setCompetency($r->getCompetency())
                ->setNumberOfQuestions($r->getNumberOfQuestions())
                ->setDifficulty($r->getDifficulty());
            $copy->addRule($newRule);
        }

        $em->persist($copy);
        $em->flush();
        $this->addFlash('success', 'Quiz dupliqué avec ses règles de tirage.');

        return $this->redirectToRoute('app_teacher_quizzes', ['id' => $course->getId()]);
    }

    #[Route('/quizzes/{quizId}/close', name: 'app_teacher_quiz_close', methods: ['POST'])]
    public function closeQuiz(
        Course $course,
        int $quizId,
        Request $request,
        QuizRepository $quizRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('close_quiz_' . $quizId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $quiz = $quizRepository->find($quizId);
        if ($quiz !== null && $quiz->getCourse()?->getId() === $course->getId()) {
            $quiz->setClosesAt(new \DateTimeImmutable('-1 second'));
            $em->flush();
            $this->addFlash('info', 'Quiz fermé immédiatement.');
        }

        return $this->redirectToRoute('app_teacher_quizzes', ['id' => $course->getId()]);
    }

    #[Route('/quizzes/{quizId}/export-csv', name: 'app_teacher_quiz_export_csv', methods: ['GET'])]
    public function exportCsv(Course $course, int $quizId, QuizRepository $quizRepository): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $quiz = $quizRepository->find($quizId);
        if ($quiz === null || $quiz->getCourse()?->getId() !== $course->getId()) {
            throw $this->createNotFoundException();
        }

        $response = new StreamedResponse(function () use ($quiz): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
            fputcsv($out, ['Étudiant', 'E-mail', 'Statut', 'Score (%)', 'Démarré le', 'Soumis le'], ';');
            foreach ($quiz->getAttempts() as $attempt) {
                $student = $attempt->getStudent();
                fputcsv($out, [
                    $student?->getFullName() ?? '—',
                    $student?->getEmail() ?? '—',
                    $attempt->getStatus()->label(),
                    $attempt->getScore() !== null ? number_format($attempt->getScore(), 1, ',', '') : '',
                    $attempt->getStartedAt()->format('d/m/Y H:i'),
                    $attempt->getSubmittedAt()?->format('d/m/Y H:i') ?? '',
                ], ';');
            }
            fclose($out);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="resultats-quiz-%d.csv"', $quizId));

        return $response;
    }
}
