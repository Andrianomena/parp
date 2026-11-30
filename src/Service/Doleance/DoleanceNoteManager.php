<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Entity\DoleanceNote;
use App\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajoute une note interne à une doléance.
 */
final readonly class DoleanceNoteManager
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(Doleance $doleance, DoleanceNote $note, ?Person $author): void
    {
        $note->setAuthor($author);
        $doleance->addNote($note);
        $this->entityManager->persist($note);
        $this->entityManager->flush();
    }
}
