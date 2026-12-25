<?php

declare(strict_types=1);

namespace App\Controller\Student;

use App\Entity\User;
use App\Enum\EnrollmentStatus;
use App\Enum\MasteryStatus;
use App\Form\ProfileFormType;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\NotificationRepository;
use App\Service\RemediationPathBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/student')]
#[IsGranted('ROLE_STUDENT')]
class StudentDashboardController extends AbstractController
{
    #[Route('', name: 'app_student_dashboard', methods: ['GET'])]
    public function index(
        EnrollmentRepository $enrollmentRepository,
        CompetencyMasteryRepository $masteryRepository,
        NotificationRepository $notificationRepository,
        RemediationPathBuilder $remediationBuilder,
    ): Response {
        /** @var User $student */
        $student = $this->getUser();
        $approvedEnrollments = $enrollmentRepository->findByStudent($student, EnrollmentStatus::APPROVED);
        $pendingEnrollments = $enrollmentRepository->findByStudent($student, EnrollmentStatus::PENDING);
        $masteries = $masteryRepository->findByStudent($student);

        $acquiredCount = 0;
        $inProgressCount = 0;
        $notAcquiredCount = 0;
        foreach ($masteries as $m) {
            match ($m->getStatus()) {
                MasteryStatus::ACQUIRED => $acquiredCount++,
                MasteryStatus::IN_PROGRESS => $inProgressCount++,
                MasteryStatus::NOT_ACQUIRED => $notAcquiredCount++,
                default => null,
            };
        }

        $radarLabels = [];
        $radarValues = [];
        foreach (array_slice($masteries, 0, 8) as $m) {
            $radarLabels[] = $m->getCompetency()?->getName() ?? '';
            $radarValues[] = $m->getPercentage() ?? 0;
        }

        return $this->render('student/dashboard.html.twig', [
            'enrollments' => $approvedEnrollments,
            'pendingCount' => count($pendingEnrollments),
            'acquiredCount' => $acquiredCount,
            'inProgressCount' => $inProgressCount,
            'notAcquiredCount' => $notAcquiredCount,
            'radarLabels' => $radarLabels,
            'radarValues' => $radarValues,
            'recentNotifications' => $notificationRepository->findRecentForUser($student, 5),
            'remediationCount' => count($remediationBuilder->buildForStudent($student)),
        ]);
    }

    #[Route('/radar', name: 'app_student_radar', methods: ['GET'])]
    public function radar(
        Request $request,
        EnrollmentRepository $enrollmentRepository,
        CompetencyMasteryRepository $masteryRepository,
    ): Response {
        /** @var User $student */
        $student = $this->getUser();
        $enrollments = $enrollmentRepository->findByStudent($student, EnrollmentStatus::APPROVED);

        $courseId = $request->query->getInt('course');
        $selectedCourse = null;
        foreach ($enrollments as $e) {
            if ($e->getCourse()?->getId() === $courseId) {
                $selectedCourse = $e->getCourse();
                break;
            }
        }

        $masteries = $masteryRepository->findByStudent($student, $selectedCourse);
        $labels = [];
        $values = [];
        foreach ($masteries as $m) {
            $labels[] = $m->getCompetency()?->getName() ?? '';
            $values[] = $m->getPercentage() ?? 0;
        }

        return $this->render('student/radar.html.twig', [
            'enrollments' => $enrollments,
            'selectedCourse' => $selectedCourse,
            'masteries' => $masteries,
            'radarLabels' => $labels,
            'radarValues' => $values,
        ]);
    }

    #[Route('/remediation', name: 'app_student_remediation', methods: ['GET'])]
    public function remediation(RemediationPathBuilder $remediationBuilder): Response
    {
        /** @var User $student */
        $student = $this->getUser();

        return $this->render('student/remediation.html.twig', [
            'items' => $remediationBuilder->buildForStudent($student),
        ]);
    }

    #[Route('/notifications', name: 'app_student_notifications', methods: ['GET'])]
    public function notifications(NotificationRepository $notificationRepository): Response
    {
        /** @var User $student */
        $student = $this->getUser();

        return $this->render('student/notifications.html.twig', [
            'notifications' => $notificationRepository->findRecentForUser($student, 50),
            'unreadCount' => $notificationRepository->countUnreadForUser($student),
        ]);
    }

    #[Route('/profile', name: 'app_student_profile', methods: ['GET', 'POST'])]
    public function profile(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        /** @var User $student */
        $student = $this->getUser();
        $form = $this->createForm(ProfileFormType::class, $student);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Profil mis à jour.');

            return $this->redirectToRoute('app_student_profile');
        }

        if ($request->isMethod('POST') && $request->request->get('action') === 'change_password') {
            if (!$this->isCsrfTokenValid('change_password', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }
            $current = (string) $request->request->get('current_password', '');
            $new = (string) $request->request->get('new_password', '');
            $confirm = (string) $request->request->get('confirm_password', '');

            if (!$passwordHasher->isPasswordValid($student, $current)) {
                $this->addFlash('danger', 'Mot de passe actuel incorrect.');
            } elseif (strlen($new) < 8 || $new !== $confirm) {
                $this->addFlash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères et être confirmé à l\'identique.');
            } else {
                $student->setPassword($passwordHasher->hashPassword($student, $new));
                $em->flush();
                $this->addFlash('success', 'Mot de passe modifié avec succès.');
            }

            return $this->redirectToRoute('app_student_profile');
        }

        return $this->render('student/profile.html.twig', [
            'form' => $form,
            'user' => $student,
        ]);
    }
}
