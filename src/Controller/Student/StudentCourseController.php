<?php

declare(strict_types=1);

namespace App\Controller\Student;

use App\Entity\Course;
use App\Entity\Enrollment;
use App\Entity\User;
use App\Enum\CourseStatus;
use App\Enum\EnrollmentStatus;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\ResourceViewRepository;
use App\Security\Voter\CourseVoter;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student/courses')]
#[IsGranted('ROLE_STUDENT')]
class StudentCourseController extends AbstractController
{
    #[Route('', name: 'app_student_courses', methods: ['GET'])]
    public function index(EnrollmentRepository $enrollmentRepository): Response
    {
        /** @var User $student */
        $student = $this->getUser();

        return $this->render('student/courses/index.html.twig', [
            'enrollments' => $enrollmentRepository->findByStudent($student),
        ]);
    }

    #[Route('/join', name: 'app_student_course_join', methods: ['POST'])]
    public function join(
        Request $request,
        CourseRepository $courseRepository,
        EnrollmentRepository $enrollmentRepository,
        NotificationService $notificationService,
        EntityManagerInterface $em,
    ): Response {
        if (!$this->isCsrfTokenValid('join_course', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        /** @var User $student */
        $student = $this->getUser();
        $code = strtoupper(trim((string) $request->request->get('access_code', '')));
        $course = $courseRepository->findOneByAccessCode($code);

        if ($course === null || $course->getStatus() !== CourseStatus::PUBLISHED) {
            $this->addFlash('danger', 'Code d\'accès invalide ou cours non disponible.');

            return $this->redirectToRoute('app_student_courses');
        }

        $existing = $enrollmentRepository->findOneByStudentAndCourse($student, $course);
        if ($existing !== null) {
            $this->addFlash('info', sprintf('Vous avez déjà une inscription (%s) pour « %s ».', $existing->getStatus()->label(), $course->getTitle()));

            return $this->redirectToRoute('app_student_courses');
        }

        $enrollment = new Enrollment();
        $enrollment
            ->setStudent($student)
            ->setCourse($course)
            ->setStatus(EnrollmentStatus::PENDING);

        $em->persist($enrollment);
        $em->flush();

        if ($course->getTeacher() !== null) {
            $notificationService->notify(
                $course->getTeacher(),
                'enrollment',
                sprintf('Nouvelle demande d\'inscription de %s pour « %s ».', $student->getFullName(), $course->getTitle()),
                '/teacher/courses/' . $course->getId() . '/enrollments',
            );
        }

        $this->addFlash('success', sprintf('Demande envoyée pour « %s » ! En attente de validation par l\'enseignant.', $course->getTitle()));

        return $this->redirectToRoute('app_student_courses');
    }

    #[Route('/{id}', name: 'app_student_course_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(
        Course $course,
        ResourceViewRepository $resourceViewRepository,
        CompetencyMasteryRepository $masteryRepository,
        QuizAttemptRepository $attemptRepository,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::VIEW, $course);

        /** @var User $student */
        $student = $this->getUser();
        $viewedIds = $resourceViewRepository->findViewedResourceIdsForStudent($student, $course);
        $masteries = $masteryRepository->findByStudent($student, $course);

        $quizInfos = [];
        foreach ($course->getQuizzes() as $quiz) {
            $used = $attemptRepository->countAttemptsForStudentAndQuiz($student, $quiz);
            $active = $attemptRepository->findActiveAttempt($student, $quiz);
            $bestScore = null;
            $attemptsList = [];
            foreach ($quiz->getAttempts() as $attempt) {
                if ($attempt->getStudent()?->getId() === $student->getId()) {
                    $attemptsList[] = $attempt;
                    if ($attempt->getScore() !== null && ($bestScore === null || $attempt->getScore() > $bestScore)) {
                        $bestScore = $attempt->getScore();
                    }
                }
            }
            $quizInfos[] = [
                'quiz' => $quiz,
                'usedAttempts' => $used,
                'activeAttempt' => $active,
                'bestScore' => $bestScore,
                'attempts' => $attemptsList,
            ];
        }

        return $this->render('student/courses/show.html.twig', [
            'course' => $course,
            'viewedIds' => $viewedIds,
            'masteries' => $masteries,
            'quizInfos' => $quizInfos,
        ]);
    }
}
