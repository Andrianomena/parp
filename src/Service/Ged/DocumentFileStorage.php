<?php

namespace App\Service\Ged;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stockage des fichiers de la GED dans var/uploads/ged/AAAA/MM/.
 * Les fichiers ne sont jamais accessibles directement : ils passent par le contrôleur.
 */
final class DocumentFileStorage
{
    public const ALLOWED = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods', 'ppt', 'pptx', 'txt'];
    public const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    public const MAX_SIZE = 20 * 1024 * 1024; // 20 Mo

    private const MIME = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt'  => 'application/vnd.oasis.opendocument.text',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt'  => 'text/plain; charset=UTF-8',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/uploads/ged')]
        private readonly string $baseDir,
    ) {
    }

    /**
     * Retourne un message d'erreur, ou null si le fichier est acceptable.
     */
    public function validate(mixed $file): ?string
    {
        if (!$file instanceof UploadedFile) {
            return 'Veuillez sélectionner un fichier.';
        }
        if (!$file->isValid()) {
            return 'Échec de l\'envoi du fichier : '.$file->getErrorMessage();
        }

        $ext = $this->extensionOf($file);
        if (!\in_array($ext, self::ALLOWED, true)) {
            return sprintf('Format non autorisé (.%s). Formats acceptés : %s.', $ext, implode(', ', self::ALLOWED));
        }
        if ($file->getSize() > self::MAX_SIZE) {
            return 'Le fichier dépasse la taille maximale de 20 Mo.';
        }

        return null;
    }

    /**
     * @return array{path: string, size: int, isImage: bool, originalName: string}
     */
    public function store(UploadedFile $file): array
    {
        $ext = $this->extensionOf($file);
        $size = (int) $file->getSize();
        $originalName = mb_substr($file->getClientOriginalName(), 0, 255);
        $subDir = date('Y/m');
        $name = bin2hex(random_bytes(16)).'.'.$ext;

        $file->move($this->baseDir.'/'.$subDir, $name);

        return [
            'path' => $subDir.'/'.$name,
            'size' => $size,
            'isImage' => \in_array($ext, self::IMAGES, true),
            'originalName' => $originalName,
        ];
    }

    /**
     * Copie un fichier stocké sous un nouveau nom (utilisé pour restaurer une version).
     */
    public function copy(string $relative): string
    {
        $ext = strtolower(pathinfo($relative, \PATHINFO_EXTENSION));
        $subDir = date('Y/m');
        $target = $subDir.'/'.bin2hex(random_bytes(16)).'.'.$ext;
        $dir = $this->baseDir.'/'.$subDir;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossible de créer le dossier de stockage.');
        }
        if (!@copy($this->absolutePath($relative), $this->absolutePath($target))) {
            throw new \RuntimeException('Impossible de copier le fichier.');
        }

        return $target;
    }

    public function absolutePath(?string $relative): string
    {
        return $this->baseDir.'/'.ltrim((string) $relative, '/');
    }

    public function exists(?string $relative): bool
    {
        return $relative !== null && $relative !== '' && is_file($this->absolutePath($relative));
    }

    public function delete(?string $relative): void
    {
        if ($this->exists($relative)) {
            @unlink($this->absolutePath($relative));
        }
    }

    public function mimeType(?string $relative): string
    {
        $ext = strtolower(pathinfo((string) $relative, \PATHINFO_EXTENSION));

        return self::MIME[$ext] ?? 'application/octet-stream';
    }

    public function extensionOf(UploadedFile $file): string
    {
        return strtolower(pathinfo($file->getClientOriginalName(), \PATHINFO_EXTENSION));
    }
}
