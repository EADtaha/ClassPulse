<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_dashboard_redirect');
        }

        return $this->render('public/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['GET', 'POST'])]
    public function logout(): never
    {
        throw new \LogicException('Ce contrôleur est intercepté par le pare-feu de sécurité.');
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): Response {
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_dashboard_redirect');
        }

        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = (string) $form->get('plainPassword')->getData();
            $user
                ->setRoles(['ROLE_STUDENT'])
                ->setIsActive(true)
                ->setIsVerified(true)
                ->setPassword($passwordHasher->hashPassword($user, $plainPassword));

            $em->persist($user);
            $em->flush();

            $this->addFlash('success', 'Votre compte étudiant a été créé avec succès ! Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('public/register.html.twig', [
            'registrationForm' => $form,
        ]);
    }

    #[Route('/invite/{token}', name: 'app_accept_invite', methods: ['GET', 'POST'])]
    public function acceptInvite(
        string $token,
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): Response {
        $hash = hash('sha256', $token);
        $user = $userRepository->findOneByInvitationTokenHash($hash);

        if ($user === null || $user->getInvitationExpiresAt() === null || $user->getInvitationExpiresAt() < new \DateTimeImmutable()) {
            $this->addFlash('danger', 'Ce lien d\'invitation est invalide ou a expiré.');

            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invite_' . $user->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton CSRF invalide.');

                return $this->redirectToRoute('app_accept_invite', ['token' => $token]);
            }

            $password = (string) $request->request->get('password', '');
            $confirm = (string) $request->request->get('password_confirm', '');

            if (strlen($password) < 8 || $password !== $confirm) {
                $this->addFlash('danger', 'Le mot de passe doit contenir au moins 8 caractères et être identique dans les deux champs.');
            } else {
                $user
                    ->setPassword($passwordHasher->hashPassword($user, $password))
                    ->setInvitationTokenHash(null)
                    ->setInvitationExpiresAt(null)
                    ->setIsActive(true)
                    ->setIsVerified(true);
                $em->flush();

                $this->addFlash('success', 'Votre compte enseignant est activé ! Vous pouvez vous connecter.');

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('public/accept_invite.html.twig', [
            'invitedUser' => $user,
            'token' => $token,
        ]);
    }

    #[Route('/forgot-password', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function forgotPassword(
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $em,
        MailerInterface $mailer,
        string $mailerFrom,
    ): Response {
        $devResetUrl = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('forgot_password', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton CSRF invalide.');

                return $this->redirectToRoute('app_forgot_password');
            }

            $emailAddress = mb_strtolower(trim((string) $request->request->get('email', '')));
            $user = $userRepository->findOneBy(['email' => $emailAddress]);

            if ($user !== null) {
                $token = bin2hex(random_bytes(32));
                $req = new ResetPasswordRequest(
                    $user,
                    hash('sha256', $token),
                    new \DateTimeImmutable('+1 hour'),
                );
                $em->persist($req);
                $em->flush();

                $resetUrl = $this->generateUrl('app_reset_password', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);

                try {
                    $email = (new Email())
                        ->from($mailerFrom)
                        ->to($user->getEmail())
                        ->subject('Réinitialisation de votre mot de passe ClassPulse')
                        ->html($this->renderView('emails/reset_password.html.twig', [
                            'user' => $user,
                            'resetUrl' => $resetUrl,
                        ]));
                    $mailer->send($email);
                } catch (\Throwable) {
                }

                if ($this->getParameter('kernel.environment') === 'dev') {
                    $devResetUrl = $resetUrl;
                }
            }

            $this->addFlash('success', 'Si cette adresse correspond à un compte existant, un lien de réinitialisation a été envoyé (valide 1 heure).');
        }

        return $this->render('public/forgot_password.html.twig', [
            'devResetUrl' => $devResetUrl,
        ]);
    }

    #[Route('/reset-password/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(
        string $token,
        Request $request,
        ResetPasswordRequestRepository $resetRepo,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): Response {
        $resetRequest = $resetRepo->findValidByTokenHash(hash('sha256', $token));
        if ($resetRequest === null || $resetRequest->getUser() === null) {
            $this->addFlash('danger', 'Ce lien de réinitialisation est invalide ou expiré.');

            return $this->redirectToRoute('app_forgot_password');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('reset_password', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton CSRF invalide.');

                return $this->redirectToRoute('app_reset_password', ['token' => $token]);
            }

            $password = (string) $request->request->get('password', '');
            $confirm = (string) $request->request->get('password_confirm', '');

            if (strlen($password) < 8 || $password !== $confirm) {
                $this->addFlash('danger', 'Le mot de passe doit contenir au moins 8 caractères et correspondre à la confirmation.');
            } else {
                $user = $resetRequest->getUser();
                $user->setPassword($passwordHasher->hashPassword($user, $password));
                $em->remove($resetRequest);
                $em->flush();

                $this->addFlash('success', 'Mot de passe mis à jour ! Connectez-vous avec votre nouveau mot de passe.');

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('public/reset_password.html.twig', ['token' => $token]);
    }
}
