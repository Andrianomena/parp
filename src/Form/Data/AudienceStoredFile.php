<?php

namespace App\Form\Data;

/** Fichier déjà déposé, conservé entre les étapes du formulaire. */
final class AudienceStoredFile
{
    public function __construct(
        public string $originalName,
        public string $storedName,
        public string $mimeType,
        public int $size,
    ) {
    }
}
