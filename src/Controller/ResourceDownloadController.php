<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Resource;
use App\Entity\ResourceView;
use App\Entity\User;
use App\Enum\ResourceType;
use App\Repository\ResourceViewRepository;
use App\Security\Voter\ResourceVoter;
use App\Service\Storage\FileStorage;
use App\Service\Storage\LocalPrivateFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ResourceDownloadController extends AbstractController
{
    #[Route('/resources/{id}/download', name: 'app_resource_download', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function download(
        Resource $resource,
        FileStorage $fileStorage,
        ResourceViewRepository $resourceViewRepository,
        EntityManagerInterface $em,
    ): Response {
        $this->denyAccessUnlessGranted(ResourceVoter::DOWNLOAD, $resource);

        $user = $this->getUser();
        if ($user instanceof User && $user->isStudent()) {
            $existing = $resourceViewRepository->findOneBy([
                'resource' => $resource,
                'student' => $user,
            ]);
            if ($existing === null) {
                $view = new ResourceView();
                $view->setResource($resource)->setStudent($user);
                $em->persist($view);
                $em->flush();
            }
        }

        if ($resource->getType() === ResourceType::LINK && $resource->getUrl() !== null) {
            return $this->redirect($resource->getUrl(), Response::HTTP_FOUND);
        }

        $presignedUrl = $fileStorage->getDownloadUrl($resource, 300);

        return $this->redirect($presignedUrl, Response::HTTP_FOUND);
    }

    /**
     * Local dev fallback endpoint mimicking an S3 presigned URL (HMAC-SHA256 + 5 min TTL).
     * Files are stored strictly outside public/ in var/storage/.
     */
    #[Route('/resources/{id}/signed-download', name: 'app_resource_signed_download', methods: ['GET'])]
    public function signedDownload(
        Resource $resource,
        Request $request,
        LocalPrivateFileStorage $localStorage,
    ): Response {
        $key = $resource->getStorageKey();
        if ($key === null) {
            throw $this->createNotFoundException('Fichier introuvable.');
        }

        $exp = (int) $request->query->get('exp', 0);
        $sig = (string) $request->query->get('sig', '');

        if (!$localStorage->verifySignature($key, $exp, $sig)) {
            throw $this->createAccessDeniedException('URL signée invalide ou expirée.');
        }

        $path = $localStorage->resolvePath($key);
        if (!is_file($path)) {
            throw $this->createNotFoundException('Fichier introuvable sur le stockage.');
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $resource->getOriginalName() ?? basename($path),
        );
        if ($resource->getMimeType() !== null) {
            $response->headers->set('Content-Type', $resource->getMimeType());
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
