<?php

declare(strict_types=1);

namespace App\Controller\Teacher;

use App\Entity\Course;
use App\Entity\Resource;
use App\Enum\EnrollmentStatus;
use App\Enum\ResourceType;
use App\Repository\ChapterRepository;
use App\Repository\CompetencyRepository;
use App\Repository\ResourceRepository;
use App\Security\Voter\CourseVoter;
use App\Service\NotificationService;
use App\Service\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/teacher/courses/{id}/resources')]
#[IsGranted('ROLE_TEACHER')]
class TeacherResourceController extends AbstractController
{
    #[Route('', name: 'app_teacher_resources', methods: ['GET', 'POST'])]
    public function index(
        Course $course,
        Request $request,
        ChapterRepository $chapterRepository,
        CompetencyRepository $competencyRepository,
        FileStorage $fileStorage,
        NotificationService $notificationService,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('upload_resource_' . $course->getId(), (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $title = trim((string) $request->request->get('title', ''));
            $typeStr = (string) $request->request->get('type', 'file');
            $chapterId = $request->request->getInt('chapter_id');
            $chapter = $chapterRepository->find($chapterId);
            $competencyIds = array_map('intval', $request->request->all('competencies'));

            if ($title === '' || $chapter === null || $chapter->getCourse()?->getId() !== $course->getId()) {
                $this->addFlash('danger', 'Veuillez saisir un titre et choisir un chapitre valide.');

                return $this->redirectToRoute('app_teacher_resources', ['id' => $course->getId()]);
            }

            $resource = new Resource();
            $resource->setTitle($title)->setChapter($chapter)->setPublishedAt(new \DateTimeImmutable());

            foreach ($competencyIds as $cid) {
                $comp = $competencyRepository->find($cid);
                if ($comp !== null && $comp->getCourse()?->getId() === $course->getId()) {
                    $resource->addCompetency($comp);
                }
            }

            try {
                if ($typeStr === ResourceType::LINK->value) {
                    $url = trim((string) $request->request->get('url', ''));
                    if (!filter_var($url, FILTER_VALIDATE_URL)) {
                        throw new \InvalidArgumentException('Veuillez fournir une URL externe valide (https://…).');
                    }
                    $resource->setType(ResourceType::LINK)->setUrl($url);
                    $em->persist($resource);
                    $em->flush();
                } else {
                    /** @var UploadedFile|null $file */
                    $file = $request->files->get('file');
                    if (!$file instanceof UploadedFile) {
                        throw new \InvalidArgumentException('Veuillez sélectionner un fichier PDF, DOCX ou PPTX (≤ 20 Mo).');
                    }
                    $fileStorage->storeUploadedFile($file, $course, $resource, function (Resource $r) use ($em): void {
                        $em->persist($r);
                        $em->flush();
                    });
                }

                // Notify approved students in real time!
                $recipients = [];
                foreach ($course->getEnrollments() as $enrollment) {
                    if ($enrollment->getStatus() === EnrollmentStatus::APPROVED && $enrollment->getStudent() !== null) {
                        $recipients[] = $enrollment->getStudent();
                    }
                }
                $notificationService->notifyMany(
                    $recipients,
                    'resource',
                    sprintf('Nouvelle ressource publiée dans « %s » : %s', $course->getTitle(), $resource->getTitle()),
                    '/student/courses/' . $course->getId(),
                );

                $this->addFlash('success', 'Ressource publiée et étudiants notifiés !');
            } catch (\Throwable $e) {
                $this->addFlash('danger', $e->getMessage());
            }

            return $this->redirectToRoute('app_teacher_resources', ['id' => $course->getId()]);
        }

        return $this->render('teacher/courses/resources.html.twig', [
            'course' => $course,
            'driver' => $fileStorage->getDriverName(),
        ]);
    }

    #[Route('/{resourceId}/delete', name: 'app_teacher_resource_delete', methods: ['POST'])]
    public function delete(
        Course $course,
        int $resourceId,
        Request $request,
        ResourceRepository $resourceRepository,
        FileStorage $fileStorage,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(CourseVoter::MANAGE, $course);
        if (!$this->isCsrfTokenValid('del_res_' . $resourceId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $resource = $resourceRepository->find($resourceId);
        if ($resource !== null && $resource->getCourse()?->getId() === $course->getId()) {
            $fileStorage->deleteResourceObject($resource);
            $em->remove($resource);
            $em->flush();
            $this->addFlash('success', 'Ressource et fichier associé supprimés.');
        }

        return $this->redirectToRoute('app_teacher_resources', ['id' => $course->getId()]);
    }
}
