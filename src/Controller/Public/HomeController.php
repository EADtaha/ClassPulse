<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\User;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        CourseRepository $courseRepository,
        UserRepository $userRepository,
        EnrollmentRepository $enrollmentRepository,
    ): Response {
        $publishedCourses = $courseRepository->findPublished();

        return $this->render('public/home.html.twig', [
            'coursesCount' => count($publishedCourses),
            'studentsCount' => count($userRepository->findByRole('ROLE_STUDENT')),
            'enrollmentsCount' => count($enrollmentRepository->findAllApproved()),
            'featuredCourses' => array_slice($publishedCourses, 0, 4),
        ]);
    }

    #[Route('/dashboard', name: 'app_dashboard_redirect', methods: ['GET'])]
    public function dashboardRedirect(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($user->isAdmin()) {
            return $this->redirectToRoute('app_admin_dashboard');
        }
        if ($user->hasRole('ROLE_TEACHER')) {
            return $this->redirectToRoute('app_teacher_dashboard');
        }

        return $this->redirectToRoute('app_student_dashboard');
    }
}
