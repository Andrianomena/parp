<?php

namespace App\Service\Reception;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\VisitStatusEnum;
use App\Enum\VisitTypeEnum;
use App\Form\Data\ReceptionVisitorData;
use App\Form\Data\SpontaneousVisitData;
use App\Service\Person\IdentityData;
use App\Service\Person\PersonResolver;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class VisitRegistration
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly PersonResolver $persons)
    {
    }

    public function create(SpontaneousVisitData $data, Employee $actor): Visit
    {
        return $this->em->wrapInTransaction(function () use ($data, $actor): Visit {
            $person = $this->resolvePerson($data->visitor);
            $visit = (new Visit())
                ->setReference('VIS-'.strtoupper(bin2hex(random_bytes(12))))
                ->setType(VisitTypeEnum::OTHER)
                ->setSubject(trim((string) $data->subject))
                ->setHost($data->host)
                ->setCreatedAt(new \DateTimeImmutable());
            $this->em->persist($visit);
            $this->em->persist(new VisitParticipant($visit, $person, trim((string) $data->visitor->firstName), $actor));

            return $visit;
        });
    }

    public function addParticipant(Visit $visit, ReceptionVisitorData $data, Employee $actor): void
    {
        $this->em->wrapInTransaction(function () use ($visit, $data, $actor): void {
            $this->em->refresh($visit, LockMode::PESSIMISTIC_WRITE);
            if (!in_array($visit->getStatus(), [VisitStatusEnum::SCHEDULED, VisitStatusEnum::POSTPONED, VisitStatusEnum::CHECKED_IN, VisitStatusEnum::IN_PROGRESS], true)) {
                throw new \DomainException('Cette visite ne permet plus d’ajouter des participants.');
            }
            $person = $this->resolvePerson($data);
            if ($this->em->getRepository(VisitParticipant::class)->findOneBy(['visit' => $visit, 'person' => $person])) {
                throw new \DomainException('Cette personne est déjà enregistrée pour cette visite.');
            }
            $this->em->persist(new VisitParticipant($visit, $person, trim((string) $data->firstName), $actor));
        });
    }

    private function resolvePerson(ReceptionVisitorData $data): Person
    {
        $person = $this->persons->resolve(new IdentityData(
            lastName: trim((string) $data->lastName),
            identityDocumentNumber: trim((string) $data->documentNumber),
            firstName: trim((string) $data->firstName),
            identityDocumentType: $data->documentType,
        ), completeExisting: false)->person;
        if ($person->getIdentityDocumentType() !== null && $person->getIdentityDocumentType() !== $data->documentType) {
            throw new \DomainException('Le type de pièce ne correspond pas à la fiche existante. Vérifiez les informations saisies.');
        }

        return $person;
    }
}
