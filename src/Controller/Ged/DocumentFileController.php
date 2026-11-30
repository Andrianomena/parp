<?php

namespace App\Controller\Ged;

use App\Entity\Document;
use App\Entity\DocumentAttachment;
use App\Entity\DocumentVersion;
use App\Enum\ValidationActionEnum;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\DocumentFiles;
use App\Service\Ged\GedConfig;
use App\Service\Ged\DocumentFileStorage;
use App\Service\Ged\DocumentPageData;
use App\Service\Ged\DocumentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Versions et annexes d'un document.
 */
#[Route('/ged/documents/{id<\d+>}', name: 'ged_documents_')]
#[IsGranted('ROLE_USER')]
final class DocumentFileController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentWorkflow $workflow,
        private readonly DocumentFiles $files,
        private readonly DocumentFileStorage $storage,
        private readonly DocumentPageData $pageData,
        private readonly DocumentAiQueue $aiQueue,
        private readonly GedConfig $config,
    ) {
    }

    // ================================================================ Versions

    #[Route('/versions/add', name: 'version_add', methods: ['POST'])]
    public function addVersion(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canEdit($document));

        $file = $request->files->get('file');
        if ($error = $this->storage->validate($file)) {
            $this->addFlash('error', $error);

            return $this->back($document);
        }

        $comment = trim((string) $request->request->get('comment', ''));
        $extraction = $this->files->replaceFile($document, $file, $comment !== '' ? $comment : null);
        $this->em->flush();

        $this->addFlash('success', sprintf('Nouvelle version %d enregistrée. L\'ancienne reste disponible dans « Versions ».', $this->files->currentVersionNumber($document)));
        if ($extraction['text'] === null) {
            $this->addFlash('warning', 'Texte non extrait : '.$extraction['error']);
        }
        $this->scheduleAutoAnalysis($document);

        return $this->back($document);
    }

    #[Route('/versions/{versionId<\d+>}/restore', name: 'version_restore', methods: ['POST'])]
    public function restoreVersion(Document $document, int $versionId, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canEdit($document));
        $version = $this->findVersion($document, $versionId);

        try {
            $this->files->restore($document, $version);
            $this->em->flush();
            $this->scheduleAutoAnalysis($document);
            $this->addFlash('success', sprintf('Version %d restaurée.', $version->getVersionNumber()));
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($document);
    }

    #[Route('/versions/{versionId<\d+>}/file', name: 'version_file', methods: ['GET'])]
    public function versionFile(Document $document, int $versionId, Request $request): Response
    {
        $version = $this->findVersion($document, $versionId);
        $ext = strtolower(pathinfo((string) $version->getFilePath(), \PATHINFO_EXTENSION));
        $this->logDownload($document, $request->query->getBoolean('download', true), sprintf('Ancienne version v%d', $version->getVersionNumber()));

        return $this->fileResponse($version->getFilePath(), sprintf('%s-v%d.%s', $document->getNumber(), $version->getVersionNumber(), $ext), $request->query->getBoolean('download', true));
    }

    // ================================================================ Annexes

    #[Route('/attachments/add', name: 'attachment_add', methods: ['POST'])]
    public function addAttachments(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->pageData->canAttach($document));

        $files = $request->files->get('attachments');
        $files = array_values(array_filter(\is_array($files) ? $files : [$files]));
        if (!$files) {
            $this->addFlash('error', 'Sélectionnez au moins un fichier.');

            return $this->back($document);
        }

        $result = $this->files->addAttachments($document, $files);
        $this->em->flush();

        if ($result['added']) {
            $this->addFlash('success', sprintf('%d annexe(s) ajoutée(s).', \count($result['added'])));
        }
        foreach ($result['errors'] as $error) {
            $this->addFlash('error', 'Annexe refusée — '.$error);
        }

        return $this->back($document);
    }

    #[Route('/attachments/{attachmentId<\d+>}/file', name: 'attachment_file', methods: ['GET'])]
    public function attachmentFile(Document $document, int $attachmentId, Request $request): Response
    {
        $attachment = $this->findAttachment($document, $attachmentId);
        $this->logDownload($document, $request->query->getBoolean('download', true), 'Annexe : '.$attachment->getOriginalName());

        return $this->fileResponse($attachment->getFilePath(), (string) $attachment->getOriginalName(), $request->query->getBoolean('download', true));
    }

    #[Route('/attachments/{attachmentId<\d+>}/delete', name: 'attachment_delete', methods: ['POST'])]
    public function deleteAttachment(Document $document, int $attachmentId, Request $request): Response
    {
        $this->guard($request, $document, !$document->isArchived() && ($this->workflow->isOwner($document) || $this->workflow->isAdmin()));

        $attachment = $this->findAttachment($document, $attachmentId);
        $name = $attachment->getOriginalName();
        $this->files->removeAttachment($document, $attachment);
        $this->addFlash('success', sprintf('Annexe « %s » supprimée.', $name));

        return $this->back($document);
    }

    // ================================================================ Outils

    private function scheduleAutoAnalysis(Document $document): void
    {
        if ($this->aiQueue->isAsync() && $this->config->aiAuto() && $this->config->aiEnabled()) {
            $this->aiQueue->schedule($document, true, $this->workflow->user());
        }
    }

    private function logDownload(Document $document, bool $download, string $what): void
    {
        if ($download) {
            $this->workflow->log($document, ValidationActionEnum::DOWNLOAD, null, null, $what);
            $this->em->flush();
        }
    }

    private function fileResponse(?string $relative, string $downloadName, bool $download): Response
    {
        if (!$this->storage->exists($relative)) {
            throw $this->createNotFoundException('Fichier introuvable sur le serveur.');
        }

        $response = new BinaryFileResponse($this->storage->absolutePath($relative));
        $response->headers->set('Content-Type', $this->storage->mimeType($relative));
        $response->setContentDisposition(
            $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $downloadName,
            $this->asciiFallback($downloadName)
        );

        return $response;
    }

    private function asciiFallback(string $name): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $ascii !== false ? $ascii : '') ?? '';

        return $ascii !== '' ? $ascii : 'fichier';
    }

    private function findVersion(Document $document, int $versionId): DocumentVersion
    {
        $version = $this->em->find(DocumentVersion::class, $versionId);
        if (!$version || $version->getDocument()?->getId() !== $document->getId()) {
            throw $this->createNotFoundException('Version introuvable.');
        }

        return $version;
    }

    private function findAttachment(Document $document, int $attachmentId): DocumentAttachment
    {
        $attachment = $this->em->find(DocumentAttachment::class, $attachmentId);
        if (!$attachment || $attachment->getDocument()?->getId() !== $document->getId()) {
            throw $this->createNotFoundException('Annexe introuvable.');
        }

        return $attachment;
    }

    private function guard(Request $request, Document $document, bool $allowed): void
    {
        if (!$this->isCsrfTokenValid('ged'.$document->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide. Rechargez la page et réessayez.');
        }
        if (!$allowed) {
            throw $this->createAccessDeniedException('Vous n\'avez pas le droit d\'effectuer cette action sur ce document.');
        }
    }

    private function back(Document $document): Response
    {
        return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
    }
}
