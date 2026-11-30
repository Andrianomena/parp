<?php

namespace App\Service;

use App\Entity\AudienceRequest;
use App\Entity\AudienceRequestPerson;
use App\Entity\Organization;
use App\Entity\Person;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestSourceEnum;
use App\Enum\OrganizationTypeEnum;
use App\Form\Data\AudienceParticipantData;
use App\Form\Data\AudienceRequestFlowData;
use App\Repository\DepartmentRepository;
use App\Repository\OrganizationRepository;
use App\Repository\PersonRepository;
use App\Repository\VipRepository;
use App\Service\Audience\AudienceAttachmentStorage;
use App\Service\Audience\AudienceNotifications;
use App\Service\Person\IdentityData;
use App\Service\Person\PersonResolver;
use Doctrine\ORM\EntityManagerInterface;

final class AudienceRequestCreator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonResolver $persons,
        private readonly PersonRepository $personRepository,
        private readonly OrganizationRepository $organizations,
        private readonly VipRepository $vips,
        private readonly DepartmentRepository $departments,
        private readonly AudienceAttachmentStorage $attachments,
        private readonly AudienceNotifications $notifications,
    ) {
    }

    public function createFromFlow(AudienceRequestFlowData $data): AudienceRequest
    {
        // Contrôlé avant la transaction : une exception levée à l'intérieur
        // fermerait l'EntityManager. Seuls un VIP ou un département ont des
        // décisionnaires notifiés.
        $recipientId = match ($data->recipientType) {
            AudienceRecipientTypeEnum::VIP => $data->recipientVipId,
            AudienceRecipientTypeEnum::DEPARTMENT => $data->recipientDepartmentId,
            default => null,
        };
        if ($recipientId === null) {
            throw new \InvalidArgumentException('Sélectionnez un VIP ou un département destinataire.');
        }
        if ($data->recipientType === AudienceRecipientTypeEnum::VIP && !$this->vips->find($recipientId)?->isSelectable()) {
            throw new \InvalidArgumentException('Le VIP sélectionné n’est plus disponible. Revenez à l’étape « Destinataire » pour en choisir un autre.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($data): AudienceRequest {
                $person = $data->requesterKind === 'organization' ? $this->representative($data) : $this->requester($data);
                $organization = $this->organization($data);

                $request = (new AudienceRequest())
                    ->setReference('AUD-'.strtoupper(bin2hex(random_bytes(12))))
                    ->setSubject((string) $data->subject)
                    ->setDescription($data->description)
                    ->setCategory($data->category)
                    ->setSource(AudienceRequestSourceEnum::RECEPTION)
                    ->setRequester($person)
                    ->setRequesterKind($data->requesterKind)
                    ->setRequesterFirstName($person->getFirstName())
                    ->setRequesterEmail($data->requesterKind === 'individual' ? ($data->email ?: $person->getEmail()) : $person->getEmail())
                    ->setRequesterPhone($data->requesterKind === 'individual' ? ($data->phone ?: $person->getPhone()) : $person->getPhone())
                    ->setOrganization($organization)
                    ->setRequesterOrganizationName($organization?->getName())
                    ->setRepresentative($data->requesterKind === 'organization' ? $person : null)
                    ->setRequestedDate($data->requestedDate)
                    ->setMeetingMode($data->meetingMode)
                    ->setLocation($data->location)
                    ->setDurationMinutes($data->durationMinutes)
                    ->setRecipientType($data->recipientType ?? AudienceRecipientTypeEnum::VIP)
                    ->setNumberOfPeople(max(1, 1 + count($data->participants)));

                $this->applyRecipient($request, $data);
                $this->entityManager->persist($request);
                // Notifications internes créées avec la demande ; les e-mails partent après validation.
                $this->notifications->prepare($request);

                $seen = [];
                foreach ($data->participants as $participant) {
                    $person = $this->participant($participant);
                    if (isset($seen[$person->getId()])) {
                        continue;
                    }
                    $seen[$person->getId()] = true;
                    $link = (new AudienceRequestPerson())
                        ->setAudienceRequest($request)
                        ->setPerson($person)
                        ->setRole($participant->role)
                        ->setNotes($participant->notes);
                    $request->addAdditionalPerson($link);
                    $this->entityManager->persist($link);
                }

                foreach ($data->documents as $document) {
                    $this->entityManager->persist($this->attachments->attach($request, $document));
                }

                return $request;
            });
    }

    private function requester(AudienceRequestFlowData $data): Person
    {
        if ($data->personMode === 'existing') {
            return $this->existingPerson($data->requesterId);
        }

        return $this->persons->resolve(new IdentityData(
            lastName: trim((string) $data->lastName),
            identityDocumentNumber: trim((string) $data->documentNumber),
            firstName: $data->firstName,
            identityDocumentType: $data->documentType,
            email: $data->email,
            phone: $data->phone,
        ), completeExisting: false)->person;
    }

    private function representative(AudienceRequestFlowData $data): Person
    {
        if ($data->representativeMode === 'existing') {
            return $this->existingPerson($data->representativeId);
        }

        return $this->persons->resolve(new IdentityData(
            lastName: trim((string) $data->representativeLastName),
            identityDocumentNumber: trim((string) $data->representativeDocumentNumber),
            firstName: $data->representativeFirstName,
            identityDocumentType: $data->representativeDocumentType,
        ), completeExisting: false)->person;
    }

    private function existingPerson(?int $id): Person
    {
        $person = $id ? $this->personRepository->find($id) : null;
        if (!$person instanceof Person) {
            throw new \InvalidArgumentException('La personne sélectionnée est introuvable.');
        }

        return $person;
    }

    private function organization(AudienceRequestFlowData $data): ?Organization
    {
        if ($data->requesterKind !== 'organization') {
            return null;
        }
        if ($data->organizationMode === 'existing') {
            $organization = $data->organizationId ? $this->organizations->find($data->organizationId) : null;
            if (!$organization instanceof Organization) {
                throw new \InvalidArgumentException('L’organisation sélectionnée est introuvable.');
            }

            return $organization;
        }

        $name = trim((string) $data->organizationName);
        $existing = $this->organizations->findOneByName($name);
        if ($existing instanceof Organization) {
            return $existing;
        }

        $organization = (new Organization())
            ->setName($name)
            ->setType($data->organizationType ?? OrganizationTypeEnum::OTHER);
        $this->entityManager->persist($organization);

        return $organization;
    }

    private function participant(AudienceParticipantData $data): Person
    {
        if ($data->mode === 'existing') {
            return $this->existingPerson($data->personId);
        }

        return $this->persons->resolve(new IdentityData(
            lastName: trim((string) $data->lastName),
            identityDocumentNumber: trim((string) $data->documentNumber),
            firstName: $data->firstName,
            identityDocumentType: $data->documentType,
        ), completeExisting: false)->person;
    }

    private function applyRecipient(AudienceRequest $request, AudienceRequestFlowData $data): void
    {
        $request->setRecipientName($data->recipientLabel);
        // Seuls un VIP ou un département ont des décisionnaires notifiés.
        $recipient = match ($data->recipientType) {
            AudienceRecipientTypeEnum::VIP => $data->recipientVipId ? $this->vips->find($data->recipientVipId) : null,
            AudienceRecipientTypeEnum::DEPARTMENT => $data->recipientDepartmentId ? $this->departments->find($data->recipientDepartmentId) : null,
            default => null,
        };
        if ($recipient === null) {
            throw new \InvalidArgumentException('Sélectionnez un VIP ou un département destinataire.');
        }
        if ($data->recipientType === AudienceRecipientTypeEnum::VIP) {
            $request->setRecipientVip($recipient);
        } else {
            $request->setRecipientDepartment($recipient);
        }
    }
}
