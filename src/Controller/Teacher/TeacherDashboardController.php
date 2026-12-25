<?php

declare(strict_types=1);

namespace App\Controller\Teacher;

use App\Entity\User;
use App\Enum\RiskZone;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Service\RiskScoreCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/teacher')]
#[IsGranted('ROLE_TEACHER')]
class TeacherDashboardController extends AbstractController
{
    #[Route('', name: 'app_teacher_dashboard', methods: ['GET'])]
    public function index(
        CourseRepository $courseRepository,
        EnrollmentRepository $enrollmentRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $courses = $user->isAdmin() ? $courseRepository->findAll() : $courseRepository->findByTeacher($user);
        $enrollments = $enrollmentRepository->findApprovedForTeacher($user);

        $zones = ['green' => 0, 'orange' => 0, 'red' => 0];
        $redEnrollments = [];
        foreach ($enrollments as $e) {
            $z = $e->getRiskZone()->value;
            $zones[$z]++;
            if ($z === 'red') {
                $redEnrollments[] = $e;
            }
        }

        return $this->render('teacher/dashboard.html.twig', [
            'courses' => $courses,
            'totalStudents' => count($enrollments),
            'pendingCount' => $enrollmentRepository->countPendingForTeacher($user),
            'zones' => $zones,
            'atRiskTop' => array_slice($redEnrollments, 0, 6),
        ]);
    }

    #[Route('/radar', name: 'app_teacher_radar', methods: ['GET'])]
    public function radar(
        Request $request,
        CourseRepository $courseRepository,
        EnrollmentRepository $enrollmentRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $courses = $user->isAdmin() ? $courseRepository->findAll() : $courseRepository->findByTeacher($user);

        $courseId = $request->query->getInt('course');
        $zoneStr = $request->query->getString('zone');
        $selectedCourse = $courseId > 0 ? $courseRepository->find($courseId) : null;
        if ($selectedCourse !== null && !$user->isAdmin() && $selectedCourse->getTeacher()?->getId() !== $user->getId()) {
            $selectedCourse = null;
        }
        $selectedZone = RiskZone::tryFrom($zoneStr);

        $enrollments = $enrollmentRepository->findApprovedForTeacher($user, $selectedCourse, $selectedZone);

        $zonesCount = ['green' => 0, 'orange' => 0, 'red' => 0];
        foreach ($enrollmentRepository->findApprovedForTeacher($user, $selectedCourse) as $e) {
            $zonesCount[$e->getRiskZone()->value]++;
        }

        return $this->render('teacher/radar.html.twig', [
            'courses' => $courses,
            'selectedCourse' => $selectedCourse,
            'selectedZone' => $selectedZone,
            'enrollments' => $enrollments,
            'zonesCount' => $zonesCount,
        ]);
    }

    #[Route('/radar/recompute', name: 'app_teacher_radar_recompute', methods: ['POST'])]
    public function recompute(Request $request, RiskScoreCalculator $calculator): Response
    {
        if (!$this->isCsrfTokenValid('recompute_risk', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $stats = $calculator->computeAllApproved();
        $this->addFlash('success', sprintf(
            'Radar recalculé : %d vert, %d orange, %d rouge.',
            $stats['green'],
            $stats['orange'],
            $stats['red'],
        ));

        return $this->redirectToRoute('app_teacher_radar');
    }
}
