<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Quiz;
use App\Entity\User;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Quiz> */
class QuizVoter extends Voter
{
    public const VIEW = 'QUIZ_VIEW';
    public const TAKE = 'QUIZ_TAKE';
    public const MANAGE = 'QUIZ_MANAGE';

    public function __construct(
        private readonly EnrollmentRepository $enrollmentRepository,
        private readonly QuizAttemptRepository $attemptRepository,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::TAKE, self::MANAGE], true)
            && $subject instanceof Quiz;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Quiz $quiz */
        $quiz = $subject;
        $course = $quiz->getCourse();
        if ($course === null) {
            return false;
        }

        if ($user->isAdmin()) {
            return $attribute !== self::TAKE;
        }

        $isOwner = $course->getTeacher()?->getId() === $user->getId();

        if ($attribute === self::MANAGE) {
            return $isOwner;
        }

        if ($attribute === self::VIEW) {
            return $isOwner || $this->enrollmentRepository->isApproved($user, $course);
        }

        // TAKE: only approved students, while quiz is open (or has active attempt) and within maxAttempts
        if (!$user->isStudent() || !$this->enrollmentRepository->isApproved($user, $course)) {
            return false;
        }

        if ($this->attemptRepository->findActiveAttempt($user, $quiz) !== null) {
            return true;
        }

        if (!$quiz->isOpen()) {
            return false;
        }

        $usedAttempts = $this->attemptRepository->countAttemptsForStudentAndQuiz($user, $quiz);

        return $usedAttempts < $quiz->getMaxAttempts();
    }
}
