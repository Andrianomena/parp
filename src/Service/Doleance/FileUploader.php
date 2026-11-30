<?php

namespace App\Service\Doleance;

use App\Entity\DoleanceAttachement;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class FileUploader
{
    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'png'];

    public function __construct(
        private string $targetDirectory,
        private SluggerInterface $slugger,
    ) {}

    public function upload(UploadedFile $file): DoleanceAttachement
    {
        // Tout lire AVANT move() : le fichier temporaire disparaît ensuite
        $originalName = $file->getClientOriginalName();
        $mimeType = $file->getMimeType() ?? 'application/octet-stream';
        $extension = strtolower($file->guessExtension() ?? '');

        if (!\in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new \RuntimeException(sprintf('Format de fichier non autorisé : « %s ».', $extension ?: 'inconnu'));
        }

        $safeFilename = (string) $this->slugger->slug(pathinfo($originalName, PATHINFO_FILENAME));
        $fileName = sprintf(
            '%s-%s.%s',
            $safeFilename !== '' ? $safeFilename : 'piece-jointe',
            bin2hex(random_bytes(8)),
            $extension,
        );

        $this->ensureTargetDirectoryExists();

        try {
            $file->move($this->targetDirectory, $fileName);
        } catch (FileException $e) {
            throw new \RuntimeException('Erreur lors de l\'upload du fichier : ' . $e->getMessage(), 0, $e);
        }

        return (new DoleanceAttachement())
            ->setOriginalName($originalName)
            ->setFilePath($fileName)
            ->setFileType($mimeType);
    }

    public function getTargetDirectory(): string
    {
        return $this->targetDirectory;
    }

    /**
     * Chemin absolu d'une pièce jointe déjà stockée.
     */
    public function getPath(DoleanceAttachement $attachement): string
    {
        // basename() : le nom stocké ne doit jamais permettre de sortir du dossier.
        return $this->targetDirectory . '/' . basename((string) $attachement->getFilePath());
    }

    private function ensureTargetDirectoryExists(): void
    {
        if (is_dir($this->targetDirectory)) {
            return;
        }

        if (!mkdir($this->targetDirectory, 0o775, true) && !is_dir($this->targetDirectory)) {
            throw new \RuntimeException(sprintf('Impossible de créer le dossier d\'upload « %s ».', $this->targetDirectory));
        }
    }
}
