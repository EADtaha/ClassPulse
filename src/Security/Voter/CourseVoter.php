<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Course;
use App\Entity\User;
use App\Repository\EnrollmentRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Course> */
class CourseVoter extends Voter
{
    public const VIEW = 'COURSE_VIEW';
    public const EDIT = 'COURSE_EDIT';
    public const MANAGE = 'COURSE_MANAGE';
    public const DELETE = 'COURSE_DELETE';

    public function __construct(private readonly EnrollmentRepository $enrollmentRepository)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::MANAGE, self::DELETE], true)
            && $subject instanceof Course;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Course $course */
        $course = $subject;

        if ($user->isAdmin()) {
            return $attribute !== self::DELETE || $course->getEnrollments()->count() === 0;
        }

        $isOwner = $course->getTeacher()?->getId() === $user->getId();

        return match ($attribute) {
            self::VIEW => $isOwner || $this->enrollmentRepository->isApproved($user, $course),
            self::EDIT, self::MANAGE => $isOwner,
            self::DELETE => $isOwner && $course->getEnrollments()->count() === 0,
            default => false,
        };
    }
}
