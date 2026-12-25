<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Entity\User;
use App\Form\CategoryType;
use App\Repository\CategoryRepository;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\ResourceRepository;
use App\Repository\UserRepository;
use App\Service\PaginationHelper;
use App\Service\SlugGenerator;
use App\Service\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminDashboardController extends AbstractController
{
    #[Route('', name: 'app_admin_dashboard', methods: ['GET'])]
    public function index(
        UserRepository $userRepository,
        CourseRepository $courseRepository,
        EnrollmentRepository $enrollmentRepository,
        QuizAttemptRepository $attemptRepository,
        ResourceRepository $resourceRepository,
        FileStorage $fileStorage,
    ): Response {
        $allEnrollments = $enrollmentRepository->findAllApproved();
        $zones = ['green' => 0, 'orange' => 0, 'red' => 0];
        foreach ($allEnrollments as $e) {
            $zones[$e->getRiskZone()->value]++;
        }

        return $this->render('admin/dashboard.html.twig', [
            'usersCount' => count($userRepository->findAll()),
            'teachersCount' => count($userRepository->findByRole('ROLE_TEACHER')),
            'studentsCount' => count($userRepository->findByRole('ROLE_STUDENT')),
            'coursesCount' => count($courseRepository->findAll()),
            'enrollmentsCount' => count($allEnrollments),
            'attemptsCount' => count($attemptRepository->findAll()),
            'storageStats' => $resourceRepository->getFileStorageStats(),
            'storageDriver' => $fileStorage->getDriverName(),
            'zones' => $zones,
        ]);
    }

    #[Route('/users', name: 'app_admin_users', methods: ['GET'])]
    public function users(
        Request $request,
        UserRepository $userRepository,
        PaginationHelper $pagination,
    ): Response {
        $search = $request->query->getString('q');
        $role = $request->query->getString('role');
        $page = max(1, $request->query->getInt('page', 1));

        $users = $userRepository->findFiltered($search ?: null, $role ?: null);
        $paginated = $pagination->paginate($users, $page, 15);

        return $this->render('admin/users.html.twig', [
            'pagination' => $paginated,
            'search' => $search,
            'role' => $role,
            'inviteUrl' => $request->getSession()->remove('last_invite_url'),
        ]);
    }

    #[Route('/users/create-teacher', name: 'app_admin_create_teacher', methods: ['POST'])]
    public function createTeacher(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): Response {
        if (!$this->isCsrfTokenValid('create_teacher', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $firstName = trim((string) $request->request->get('first_name', ''));
        $lastName = trim((string) $request->request->get('last_name', ''));
        $email = mb_strtolower(trim((string) $request->request->get('email', '')));

        if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->addFlash('danger', 'Veuillez renseigner un prénom, un nom et une adresse e-mail valides.');

            return $this->redirectToRoute('app_admin_users');
        }

        if ($userRepository->findOneBy(['email' => $email]) !== null) {
            $this->addFlash('danger', 'Un compte existe déjà avec cette adresse e-mail.');

            return $this->redirectToRoute('app_admin_users');
        }

        $rawToken = bin2hex(random_bytes(32));
        $teacher = new User();
        $teacher
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setEmail($email)
            ->setRoles(['ROLE_TEACHER'])
            ->setIsActive(true)
            ->setIsVerified(false)
            ->setInvitationTokenHash(hash('sha256', $rawToken))
            ->setInvitationExpiresAt(new \DateTimeImmutable('+48 hours'));
        $teacher->setPassword($passwordHasher->hashPassword($teacher, bin2hex(random_bytes(24))));

        $em->persist($teacher);
        $em->flush();

        $inviteUrl = $this->generateUrl('app_accept_invite', ['token' => $rawToken], UrlGeneratorInterface::ABSOLUTE_URL);
        $request->getSession()->set('last_invite_url', $inviteUrl);
        $this->addFlash('success', sprintf('Compte enseignant créé pour %s. Lien d\'activation généré (valide 48 h).', $teacher->getFullName()));

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/users/{id}/toggle-active', name: 'app_admin_user_toggle', methods: ['POST'])]
    public function toggleUser(User $user, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('toggle_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($user->getId() === $this->getUser()?->getId()) {
            $this->addFlash('warning', 'Vous ne pouvez pas désactiver votre propre compte.');

            return $this->redirectToRoute('app_admin_users');
        }

        $user->setIsActive(!$user->isActive());
        $em->flush();

        $this->addFlash('success', sprintf(
            'Le compte de %s est désormais %s.',
            $user->getFullName(),
            $user->isActive() ? 'actif' : 'désactivé'
        ));

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/categories', name: 'app_admin_categories', methods: ['GET', 'POST'])]
    public function categories(
        Request $request,
        CategoryRepository $categoryRepository,
        SlugGenerator $slugGenerator,
        EntityManagerInterface $em,
    ): Response {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $category->setSlug($slugGenerator->slugify($category->getName()));
            $em->persist($category);
            $em->flush();
            $this->addFlash('success', 'Catégorie ajoutée avec succès.');

            return $this->redirectToRoute('app_admin_categories');
        }

        return $this->render('admin/categories.html.twig', [
            'categories' => $categoryRepository->findAllOrdered(),
            'form' => $form,
        ]);
    }

    #[Route('/categories/{id}/delete', name: 'app_admin_category_delete', methods: ['POST'])]
    public function deleteCategory(Category $category, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('delete_cat_' . $category->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($category->getCourses()->count() > 0) {
            $this->addFlash('warning', 'Impossible de supprimer une catégorie utilisée par un ou plusieurs cours.');
        } else {
            $em->remove($category);
            $em->flush();
            $this->addFlash('success', 'Catégorie supprimée.');
        }

        return $this->redirectToRoute('app_admin_categories');
    }

    #[Route('/storage', name: 'app_admin_storage', methods: ['GET'])]
    public function storage(ResourceRepository $resourceRepository, FileStorage $fileStorage): Response
    {
        return $this->render('admin/storage.html.twig', [
            'driver' => $fileStorage->getDriverName(),
            'stats' => $resourceRepository->getFileStorageStats(),
            'byCourse' => $resourceRepository->getFileStorageStatsByCourse(),
        ]);
    }
}
