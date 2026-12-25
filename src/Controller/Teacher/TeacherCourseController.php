<?php

declare(strict_types=1);

namespace App\Controller\Teacher;

use App\Entity\Chapter;
use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Enrollment;
use App\Entity\User;
use App\Enum\CourseStatus;
use App\Enum\EnrollmentStatus;
use App\Form\ChapterType;
use App\Form\CompetencyType;
use App\Form\CourseType;
use App\Repository\ChapterRepository;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\CompetencyRepository;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\ResourceRepository;
use App\Repository\ResourceViewRepository;
use App\Security\Voter\CourseVoter;
use App\Service\AccessCodeGenerator;
use App\Service\NotificationService;
use App\Service\SlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/teacher/courses')]
#[IsGranted('ROLE_TEACHER')]
class TeacherCourseController extends AbstractController
{
    #[Route('', name: 'app_teacher_courses', methods: ['GET'])]
    public function index(CourseRepository $courseRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $courses = $user->isAdmin() ? $courseRepository->findAll() : $courseRepository->findByTeacher($user);

        return $this->render('teacher/courses/index.html.twig', ['courses' => $courses]);
    }

    #[Route('/new', name: 'app_teacher_course_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        SlugGenerator $slugGenerator,
        AccessCodeGenerator $accessCodeGenerator,
        EntityManagerInterface $em,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $course = new Course();
        $form = $this->createForm(CourseType::class, $course);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $course
                ->setTeacher($user)
                ->setSlug($slugGenerator->slugify($course->getTitle(), true))
                ->setAccessCode($accessCodeGenerator->generate())
                ->touch();
            $em->persist($course);
            $em->flush();

            $this->addFlash('success', sprintf('Cours « %s » créé ! Code d\'accès : %s', $course->getTitle(), $course->getAccessCode()));

            return $this->redirectToRoute('app_teacher_course_show', ['id' => $course->getId()]);
        }

        return $this->render('teacher/courses/form.html.twig', [
            'form' => $form,
            'course' => $course,
            'isNew' => true,
        ]);
    }

    #[Route('/{id}', name: 'app_teacher_course_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Course $course): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        return $this->render('teacher/courses/show.html.twig', ['course' => $course]);
    }

    #[Route('/{id}/edit', name: 'app_teacher_course_edit', methods: ['GET', 'POST'])]
    public function edit(Course $course, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::EDIT, $course);

        $form = $this->createForm(CourseType::class, $course);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $course->touch();
            $em->flush();
            $this->addFlash('success', 'Cours mis à jour.');

            return $this->redirectToRoute('app_teacher_course_show', ['id' => $course->getId()]);
        }

        return $this->render('teacher/courses/form.html.twig', [
            'form' => $form,
            'course' => $course,
            'isNew' => false,
        ]);
    }

    #[Route('/{id}/regenerate-code', name: 'app_teacher_course_regenerate_code', methods: ['POST'])]
    public function regenerateCode(
        Course $course,
        Request $request,
        AccessCodeGenerator $accessCodeGenerator,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::EDIT, $course);
        if (!$this->isCsrfTokenValid('regen_code_' . $course->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $course->setAccessCode($accessCodeGenerator->generate())->touch();
        $em->flush();

        $this->addFlash('success', sprintf('Nouveau code d\'accès généré : %s (l\'ancien code est invalide).', $course->getAccessCode()));

        return $this->redirectToRoute('app_teacher_course_show', ['id' => $course->getId()]);
    }

    #[Route('/{id}/archive', name: 'app_teacher_course_archive', methods: ['POST'])]
    public function archive(Course $course, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::EDIT, $course);
        if (!$this->isCsrfTokenValid('archive_course_' . $course->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $course->setStatus(CourseStatus::ARCHIVED)->touch();
        $em->flush();

        $this->addFlash('success', 'Cours archivé (suppression logique).');

        return $this->redirectToRoute('app_teacher_courses');
    }

    #[Route('/{id}/delete', name: 'app_teacher_course_delete', methods: ['POST'])]
    public function delete(Course $course, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('delete_course_' . $course->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // CDC §6.6: A course with enrollments cannot be deleted -> archive it instead.
        if ($course->getEnrollments()->count() > 0) {
            $course->setStatus(CourseStatus::ARCHIVED)->touch();
            $em->flush();
            $this->addFlash('warning', 'Ce cours possède des inscrits : il a été archivé plutôt que supprimé.');
        } else {
            $em->remove($course);
            $em->flush();
            $this->addFlash('success', 'Cours supprimé.');
        }

        return $this->redirectToRoute('app_teacher_courses');
    }

    #[Route('/{id}/chapters', name: 'app_teacher_chapters', methods: ['GET', 'POST'])]
    public function chapters(
        Course $course,
        Request $request,
        ChapterRepository $chapterRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $chapter = new Chapter();
        $chapter->setCourse($course)->setPosition($chapterRepository->getNextPosition($course));
        $form = $this->createForm(ChapterType::class, $chapter);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($chapter);
            $course->touch();
            $em->flush();
            $this->addFlash('success', 'Chapitre ajouté.');

            return $this->redirectToRoute('app_teacher_chapters', ['id' => $course->getId()]);
        }

        return $this->render('teacher/courses/chapters.html.twig', [
            'course' => $course,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/chapters/{chapterId}/delete', name: 'app_teacher_chapter_delete', methods: ['POST'])]
    public function deleteChapter(
        Course $course,
        int $chapterId,
        Request $request,
        ChapterRepository $chapterRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        $chapter = $chapterRepository->find($chapterId);
        if ($chapter !== null && $chapter->getCourse()?->getId() === $course->getId()) {
            if (!$this->isCsrfTokenValid('del_chapter_' . $chapterId, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            $em->remove($chapter);
            $em->flush();
            $this->addFlash('success', 'Chapitre supprimé.');
        }

        return $this->redirectToRoute('app_teacher_chapters', ['id' => $course->getId()]);
    }

    #[Route('/{id}/competencies', name: 'app_teacher_competencies', methods: ['GET', 'POST'])]
    public function competencies(
        Course $course,
        Request $request,
        CompetencyRepository $competencyRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $competency = new Competency();
        $competency->setCourse($course);
        $form = $this->createForm(CompetencyType::class, $competency, ['course' => $course]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($competency);
            $course->touch();
            $em->flush();
            $this->addFlash('success', 'Compétence ajoutée.');

            return $this->redirectToRoute('app_teacher_competencies', ['id' => $course->getId()]);
        }

        return $this->render('teacher/courses/competencies.html.twig', [
            'course' => $course,
            'competencies' => $competencyRepository->findByCourseOrdered($course),
            'form' => $form,
        ]);
    }

    #[Route('/{id}/competencies/{competencyId}/delete', name: 'app_teacher_competency_delete', methods: ['POST'])]
    public function deleteCompetency(
        Course $course,
        int $competencyId,
        Request $request,
        CompetencyRepository $competencyRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        $comp = $competencyRepository->find($competencyId);
        if ($comp !== null && $comp->getCourse()?->getId() === $course->getId()) {
            if (!$this->isCsrfTokenValid('del_comp_' . $competencyId, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            $em->remove($comp);
            $em->flush();
            $this->addFlash('success', 'Compétence supprimée.');
        }

        return $this->redirectToRoute('app_teacher_competencies', ['id' => $course->getId()]);
    }

    #[Route('/{id}/enrollments', name: 'app_teacher_enrollments', methods: ['GET'])]
    public function enrollments(Course $course): Response
    {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $pending = [];
        $approved = [];
        $rejected = [];
        foreach ($course->getEnrollments() as $enrollment) {
            match ($enrollment->getStatus()) {
                EnrollmentStatus::PENDING => $pending[] = $enrollment,
                EnrollmentStatus::APPROVED => $approved[] = $enrollment,
                EnrollmentStatus::REJECTED => $rejected[] = $enrollment,
            };
        }

        return $this->render('teacher/courses/enrollments.html.twig', [
            'course' => $course,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
        ]);
    }

    #[Route('/{id}/enrollments/{enrollmentId}/{action}', name: 'app_teacher_enrollment_action', methods: ['POST'], requirements: ['action' => 'approve|reject|remove'])]
    public function enrollmentAction(
        Course $course,
        int $enrollmentId,
        string $action,
        Request $request,
        EnrollmentRepository $enrollmentRepository,
        NotificationService $notificationService,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('enrollment_' . $enrollmentId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $enrollment = $enrollmentRepository->find($enrollmentId);
        if ($enrollment === null || $enrollment->getCourse()?->getId() !== $course->getId()) {
            throw $this->createNotFoundException();
        }

        $student = $enrollment->getStudent();

        if ($action === 'approve') {
            $enrollment->setStatus(EnrollmentStatus::APPROVED);
            $em->flush();
            if ($student !== null) {
                $notificationService->notify(
                    $student,
                    'enrollment',
                    sprintf('Votre inscription au cours « %s » a été validée !', $course->getTitle()),
                    '/student/courses/' . $course->getId(),
                );
            }
            $this->addFlash('success', 'Inscription validée.');
        } elseif ($action === 'reject') {
            $enrollment->setStatus(EnrollmentStatus::REJECTED);
            $em->flush();
            if ($student !== null) {
                $notificationService->notify(
                    $student,
                    'enrollment',
                    sprintf('Votre demande d\'inscription au cours « %s » a été refusée.', $course->getTitle()),
                    '/student/courses',
                );
            }
            $this->addFlash('info', 'Inscription refusée.');
        } else {
            $em->remove($enrollment);
            $em->flush();
            $this->addFlash('success', 'Étudiant retiré du cours.');
        }

        return $this->redirectToRoute('app_teacher_enrollments', ['id' => $course->getId()]);
    }

    #[Route('/{id}/students/{studentId}', name: 'app_teacher_student_sheet', methods: ['GET'])]
    public function studentSheet(
        Course $course,
        int $studentId,
        EnrollmentRepository $enrollmentRepository,
        CompetencyMasteryRepository $masteryRepository,
        QuizAttemptRepository $attemptRepository,
        ResourceRepository $resourceRepository,
        ResourceViewRepository $resourceViewRepository,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        /** @var Enrollment|null $enrollment */
        $enrollment = null;
        foreach ($course->getEnrollments() as $e) {
            if ($e->getStudent()?->getId() === $studentId) {
                $enrollment = $e;
                break;
            }
        }
        if ($enrollment === null || $enrollment->getStudent() === null) {
            throw $this->createNotFoundException('Inscription introuvable.');
        }

        $student = $enrollment->getStudent();
        $masteries = $masteryRepository->findByStudent($student, $course);
        $attempts = $attemptRepository->findSubmittedByStudentAndCourse($student, $course);
        $resources = $resourceRepository->findPublishedByCourse($course);
        $viewedIds = $resourceViewRepository->findViewedResourceIdsForStudent($student, $course);

        return $this->render('teacher/courses/student_sheet.html.twig', [
            'course' => $course,
            'enrollment' => $enrollment,
            'student' => $student,
            'masteries' => $masteries,
            'attempts' => $attempts,
            'resources' => $resources,
            'viewedIds' => $viewedIds,
        ]);
    }

    #[Route('/{id}/students/{studentId}/encourage', name: 'app_teacher_encourage_student', methods: ['POST'])]
    public function encourageStudent(
        Course $course,
        int $studentId,
        Request $request,
        NotificationService $notificationService,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('encourage_' . $studentId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $targetStudent = null;
        foreach ($course->getEnrollments() as $e) {
            if ($e->getStudent()?->getId() === $studentId) {
                $targetStudent = $e->getStudent();
                break;
            }
        }
        if ($targetStudent === null) {
            throw $this->createNotFoundException();
        }

        $text = trim((string) $request->request->get('message', ''));
        if ($text === '') {
            $text = sprintf('Bon courage dans le cours « %s » ! N\'hésitez pas à consulter les ressources de remédiation et à me solliciter.', $course->getTitle());
        }

        $notificationService->notify(
            $targetStudent,
            'encouragement',
            sprintf('Message de votre enseignant (%s) : %s', $course->getTitle(), $text),
            '/student/courses/' . $course->getId(),
        );

        $this->addFlash('success', sprintf('Message d\'encouragement envoyé en temps réel à %s.', $targetStudent->getFullName()));

        $referer = $request->headers->get('referer');
        if ($referer && str_contains($referer, '/radar')) {
            return $this->redirectToRoute('app_teacher_radar');
        }

        return $this->redirectToRoute('app_teacher_student_sheet', ['id' => $course->getId(), 'studentId' => $studentId]);
    }

    #[Route('/{id}/heatmap', name: 'app_teacher_course_heatmap', methods: ['GET'])]
    public function heatmap(
        Course $course,
        CompetencyRepository $competencyRepository,
        CompetencyMasteryRepository $masteryRepository,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        $competencies = $competencyRepository->findByCourseOrdered($course);
        $students = [];
        foreach ($course->getEnrollments() as $enrollment) {
            if ($enrollment->getStatus() === EnrollmentStatus::APPROVED && $enrollment->getStudent() !== null) {
                $students[] = $enrollment->getStudent();
            }
        }
        usort($students, static fn (User $a, User $b): int => strcmp($a->getLastName(), $b->getLastName()));

        $matrix = [];
        foreach ($masteryRepository->findByCourse($course) as $m) {
            $sid = $m->getStudent()?->getId();
            $cid = $m->getCompetency()?->getId();
            if ($sid !== null && $cid !== null) {
                $matrix[$sid][$cid] = $m;
            }
        }

        return $this->render('teacher/courses/heatmap.html.twig', [
            'course' => $course,
            'competencies' => $competencies,
            'students' => $students,
            'matrix' => $matrix,
        ]);
    }
}
