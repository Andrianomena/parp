<?php

namespace App\Service\Audience;

use App\Entity\AudienceAttachment;
use App\Entity\AudienceRequest;
use App\Form\Data\AudienceStoredFile;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Dépose les pièces d'une demande hors de la base, puis enregistre leurs métadonnées. */
final class AudienceAttachmentStorage
{
    public const MAX_FILES = 5;
    public const MAX_SIZE = '5M';

    /** @var list<string> */
    public const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/uploads/audience')]
        private readonly string $directory,
    ) {
    }

    public function keep(UploadedFile $file): AudienceStoredFile
    {
        $mime = (string) $file->getMimeType();
        if (!in_array($mime, self::MIME_TYPES, true)) {
            throw new \InvalidArgumentException('Formats acceptés : PDF, JPG et PNG.');
        }
        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        };
        $this->ensureDirectory();
        $size = (int) $file->getSize();
        $original = mb_substr($file->getClientOriginalName(), 0, 255);
        $stored = bin2hex(random_bytes(16)).'.'.$extension;
        $file->move($this->directory, $stored);

        return new AudienceStoredFile($original, $stored, $mime, $size);
    }

    public function discard(AudienceStoredFile $file): void
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.$file->storedName;
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function attach(AudienceRequest $request, AudienceStoredFile $file): AudienceAttachment
    {
        return new AudienceAttachment($request, $file->originalName, $file->storedName, $file->mimeType);
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Impossible de créer le répertoire des pièces jointes.');
        }
    }
}
