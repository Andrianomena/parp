<?php

namespace App\Service\Ged;

use App\Entity\Document;
use App\Entity\DocumentAiInsight;
use App\Entity\DocumentAttachment;
use App\Entity\DocumentVersion;
use App\Enum\ValidationActionEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fichiers d'un document : versions, annexes et extraction du texte.
 */
final class DocumentFiles
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentFileStorage $storage,
        private readonly TextExtractor $extractor,
        private readonly DocumentWorkflow $workflow,
    ) {
    }

    // ================================================================ Texte

    /**
     * Extrait le texte du fichier principal et le range dans Document::ocrContent.
     *
     * @return array{text: ?string, method: string, error: ?string}
     */
    public function extractText(Document $document): array
    {
        if (\PHP_SAPI !== 'cli') {
            @set_time_limit(600); // pages web uniquement : le worker et les commandes n'ont pas de limite
        }

        $result = $this->extractor->extract($this->storage->absolutePath($document->getFilePath()));
        if ($result['text'] !== null) {
            $document->setOcrContent($result['text']);
            // Nouveau texte : l'ancienne correction IA ne correspond plus
            $document->setCorrectedContent(null)->setCorrectedAt(null);
        }

        return $result;
    }

    // ================================================================ Versions

    /**
     * @return DocumentVersion[] de la plus récente à la plus ancienne
     */
    public function versions(Document $document): array
    {
        if ($document->getId() === null) {
            return [];
        }

        return $this->em->getRepository(DocumentVersion::class)->findBy(['document' => $document], ['versionNumber' => 'DESC']);
    }

    public function currentVersionNumber(Document $document): int
    {
        $max = 0;
        foreach ($this->versions($document) as $version) {
            $max = max($max, $version->getVersionNumber());
        }

        return $max + 1;
    }

    /**
     * Remplace le fichier principal : l'ancien fichier est conservé comme version.
     *
     * @return array{text: ?string, method: string, error: ?string} résultat de l'extraction du nouveau texte
     */
    public function replaceFile(Document $document, UploadedFile $file, ?string $comment): array
    {
        $this->archiveCurrentFile($document, $comment);

        $stored = $this->storage->store($file);
        $document->setFilePath($stored['path'])
            ->setFileSize($stored['size'])
            ->setIsImage($stored['isImage'])
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->resetAi($document);
        $this->workflow->log($document, ValidationActionEnum::VERSION, null, null, sprintf('Version %d%s', $this->currentVersionNumber($document), $comment ? ' — '.$comment : ''));

        return $this->extractText($document);
    }

    /**
     * Restaure une ancienne version : le fichier actuel devient à son tour une version.
     */
    public function restore(Document $document, DocumentVersion $version): void
    {
        $copy = $this->storage->copy((string) $version->getFilePath());
        $this->archiveCurrentFile($document, sprintf('Remplacée par la restauration de la version %d', $version->getVersionNumber()));

        $document->setFilePath($copy)
            ->setFileSize($version->getFileSize())
            ->setIsImage($version->isImage())
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->resetAi($document);
        $this->workflow->log($document, ValidationActionEnum::RESTORE, null, null, sprintf('Version %d restaurée', $version->getVersionNumber()));
        $this->extractText($document);
    }

    private function archiveCurrentFile(Document $document, ?string $comment): void
    {
        $version = (new DocumentVersion())
            ->setDocument($document)
            ->setVersionNumber($this->currentVersionNumber($document))
            ->setFilePath((string) $document->getFilePath())
            ->setFileSize($document->getFileSize())
            ->setIsImage($document->isImage())
            ->setComment($comment !== null && $comment !== '' ? mb_substr($comment, 0, 255) : null)
            ->setCreatedBy($this->workflow->user())
            ->setCreatedAt(new \DateTimeImmutable());

        $this->em->persist($version);
        $this->em->flush(); // pour que currentVersionNumber() tienne compte de cette version
    }

    private function resetAi(Document $document): void
    {
        $document->setOcrContent(null)->setAiSummary(null)->setAiConfidence(null)->setEmbedding(null);

        $insight = $this->em->getRepository(DocumentAiInsight::class)->findOneBy(['document' => $document]);
        if ($insight) {
            $this->em->remove($insight);
        }
    }

    // ================================================================ Annexes

    /**
     * @return DocumentAttachment[]
     */
    public function attachments(Document $document): array
    {
        if ($document->getId() === null) {
            return [];
        }

        return $this->em->getRepository(DocumentAttachment::class)->findBy(['document' => $document], ['createdAt' => 'ASC']);
    }

    /**
     * @param UploadedFile[] $files
     *
     * @return array{added: string[], errors: string[]}
     */
    public function addAttachments(Document $document, array $files): array
    {
        $added = [];
        $errors = [];

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }
            if ($error = $this->storage->validate($file)) {
                $errors[] = $file->getClientOriginalName().' : '.$error;
                continue;
            }

            $stored = $this->storage->store($file);
            $attachment = (new DocumentAttachment())
                ->setDocument($document)
                ->setFilePath($stored['path'])
                ->setOriginalName($stored['originalName'])
                ->setFileSize($stored['size'])
                ->setIsImage($stored['isImage'])
                ->setUploadedBy($this->workflow->user())
                ->setCreatedAt(new \DateTimeImmutable());

            $this->em->persist($attachment);
            $added[] = $stored['originalName'];
        }

        if ($added) {
            $this->workflow->log($document, ValidationActionEnum::ATTACHMENT, null, null, 'Ajout : '.implode(', ', $added));
        }

        return ['added' => $added, 'errors' => $errors];
    }

    public function removeAttachment(Document $document, DocumentAttachment $attachment): void
    {
        $path = $attachment->getFilePath();
        $this->workflow->log($document, ValidationActionEnum::ATTACHMENT, null, null, 'Suppression : '.$attachment->getOriginalName());
        $this->em->remove($attachment);
        $this->em->flush();
        $this->storage->delete($path);
    }

    /**
     * Chemins de tous les fichiers liés (pour les supprimer avec le document).
     *
     * @return string[]
     */
    public function allFilePaths(Document $document): array
    {
        $paths = [$document->getFilePath()];
        foreach ($this->versions($document) as $version) {
            $paths[] = $version->getFilePath();
        }
        foreach ($this->attachments($document) as $attachment) {
            $paths[] = $attachment->getFilePath();
        }

        return array_values(array_unique(array_filter($paths)));
    }
}
