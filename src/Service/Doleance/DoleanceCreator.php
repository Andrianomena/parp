<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Service\Person\ContactAlreadyUsedException;
use App\Service\Person\IdentityData;
use App\Service\Person\IdentityResolution;
use App\Service\Person\PersonResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Crée une doléance : identité, code de suivi, pièces jointes et persistance.
 *
 * En cas d'échec après déplacement de fichiers, ceux-ci sont supprimés avant
 * que l'exception ne remonte à l'appelant.
 */
final class DoleanceCreator
{
    public function __construct(
        private readonly PersonResolver $persons,
        private readonly CodeGeneratorService $codeGenerator,
        private readonly FileUploader $uploader,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param UploadedFile[] $files
     *
     * @throws \App\Service\Person\IdentityMismatchException
     * @throws ContactAlreadyUsedException
     * @throws \InvalidArgumentException
     */
    public function create(Doleance $doleance, IdentityData $identity, array $files = []): IdentityResolution
    {
        $resolution = $this->persons->resolve($identity);
        $doleance->setPerson($resolution->person);
        $doleance->setTrackingCode($this->codeGenerator->generateTrackingCode());

        $movedFiles = [];

        try {
            foreach ($files as $file) {
                $attachment = $this->uploader->upload($file);
                $movedFiles[] = $attachment->getFilePath();
                $doleance->addDoleanceAttachement($attachment);
            }

            $this->entityManager->persist($doleance);
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            foreach ($movedFiles as $fileName) {
                @unlink($this->uploader->getTargetDirectory().'/'.$fileName);
            }

            throw $exception;
        }

        return $resolution;
    }
}
