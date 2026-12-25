<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Resource;
use App\Entity\User;
use App\Repository\EnrollmentRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Resource> */
class ResourceVoter extends Voter
{
    public const VIEW = 'RESOURCE_VIEW';
    public const DOWNLOAD = 'RESOURCE_DOWNLOAD';
    public const MANAGE = 'RESOURCE_MANAGE';

    public function __construct(private readonly EnrollmentRepository $enrollmentRepository)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::DOWNLOAD, self::MANAGE], true)
            && $subject instanceof Resource;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Resource $resource */
        $resource = $subject;
        $course = $resource->getCourse();
        if ($course === null) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $isOwner = $course->getTeacher()?->getId() === $user->getId();

        if ($attribute === self::MANAGE) {
            return $isOwner;
        }

        if ($isOwner) {
            return true;
        }

        return $resource->isPublished() && $this->enrollmentRepository->isApproved($user, $course);
    }
}
