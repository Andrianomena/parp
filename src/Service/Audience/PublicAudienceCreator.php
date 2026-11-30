<?php

namespace App\Service\Audience;

use App\Entity\AudienceAttachment;
use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestSourceEnum;
use App\Form\Data\AudienceStoredFile;
use App\Form\Data\DoleanceIdentityData;
use App\Form\Data\PublicAudienceFlowData;
use App\Service\Person\PersonIdentifierNormalizer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PublicAudienceCreator
{
    public function __construct(
        private readonly PersonIdentifierNormalizer $normalizer,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        private readonly AudienceNotifications $notifications,
        #[Autowire('%kernel.project_dir%/var/uploads/audience')]
        private readonly string $directory,
    ) {
    }

    public function createFromFlow(PublicAudienceFlowData $data): AudienceRequest
    {
        $request = (new AudienceRequest())
            ->setSubject((string) $data->subject)
            ->setDescription($data->description)
            ->setCategory($data->category)
            ->setRequesterKind($data->requesterKind)
            ->setNumberOfPeople($data->requesterKind === 'individual' ? 1 : $data->numberOfPeople)
            ->setRequestedDate($data->requestedDate)
            ->setRecipientType($data->recipientType)
            ->setRecipientName($data->recipientLabel);

        if ($data->requesterKind === 'organization') {
            $name = trim((string) $data->organizationName);
            if ($name === '') {
                throw new \InvalidArgumentException('Le nom de l’organisation est requis.');
            }
            $request->setRequesterOrganizationName($name);
        }
        if ($data->recipientType === AudienceRecipientTypeEnum::VIP) {
            $vip = $data->recipientVipId ? $this->em->find(Vip::class, $data->recipientVipId) : null;
            // Désactivé entre le choix et le dépôt : la demande n'est pas enregistrée.
            if (!$vip instanceof Vip || !$vip->isSelectable()) {
                throw new \InvalidArgumentException('Le VIP sélectionné n’est plus disponible. Revenez à l’étape « Destinataire » pour en choisir un autre.');
            }
            $request->setRecipientVip($vip);
        }
        if ($data->recipientType === AudienceRecipientTypeEnum::DEPARTMENT) {
            $department = $data->recipientDepartmentId ? $this->em->find(Department::class, $data->recipientDepartmentId) : null;
            if (!$department instanceof Department) {
                throw new \InvalidArgumentException('Le département sélectionné est introuvable.');
            }
            $request->setRecipientDepartment($department);
        }

        $this->create($request, $data->identity, [], $data->documents);

        return $request;
    }

    /**
     * @param list<UploadedFile> $files
     * @param list<AudienceStoredFile> $stored
     */
    public function create(AudienceRequest $request, DoleanceIdentityData $identity, array $files, array $stored = []): void
    {
        $moved = [];
        try {
            $this->em->wrapInTransaction(function () use ($request, $identity, $files, $stored, &$moved): void {
                $number = $this->normalizer->normalizeIdentityDocumentNumber($identity->identityDocumentNumber);
                $lastName = trim((string) $identity->lastName);
                if ($number === null || $lastName === '') {
                    throw new \InvalidArgumentException('Le nom et le numéro de pièce d’identité sont requis.');
                }
                // Le dépôt public ne consulte ni ne crée de fiche. L'annuaire
                // n'est mis à jour qu'après acceptation de la demande.
                $request->setRequester(null)
                    ->setRequesterLastName($lastName)
                    ->setRequesterFirstName($identity->firstName !== null && trim($identity->firstName) !== '' ? trim($identity->firstName) : null)
                    ->setRequesterIdentityDocumentType($identity->identityDocumentType)
                    ->setRequesterIdentityDocumentNumber($number)
                    ->setRequesterIdentityDocumentDate($identity->identityDocumentDate)
                    ->setRequesterIdentityDocumentPlace($identity->identityDocumentPlace !== null && trim($identity->identityDocumentPlace) !== '' ? mb_substr(trim($identity->identityDocumentPlace), 0, 100) : null)
                    ->setRequesterGender($identity->gender)
                    ->setRequesterBirthDate($identity->birthDate)
                    ->setRequesterBirthPlace($identity->birthPlace !== null && trim($identity->birthPlace) !== '' ? mb_substr(trim($identity->birthPlace), 0, 60) : null)
                    ->setRequesterEmail($identity->email !== null && trim($identity->email) !== '' ? trim($identity->email) : null)
                    ->setRequesterPhone($identity->phone !== null && trim($identity->phone) !== '' ? trim($identity->phone) : null)
                    ->setSource(AudienceRequestSourceEnum::ONLINE)
                    ->setStatus('draft')
                    ->setIdentityVerification(null)
                    ->setReference('AUD-'.strtoupper(bin2hex(random_bytes(12))));
                $this->em->persist($request);
                $this->notifications->prepare($request);
                foreach ($files as $file) {
                    $mime = $file->getMimeType();
                    $extension = match ($mime) {
                        'application/pdf' => 'pdf',
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        default => throw new \RuntimeException('Type de fichier non autorisé.'),
                    };
                    if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
                        throw new \RuntimeException('Impossible de créer le répertoire des pièces jointes.');
                    }
                    $name = bin2hex(random_bytes(16)).'.'.$extension;
                    $file->move($this->directory, $name);
                    $moved[] = $this->directory.DIRECTORY_SEPARATOR.$name;
                    $this->em->persist(new AudienceAttachment(
                        $request,
                        mb_substr($file->getClientOriginalName(), 0, 255),
                        $name,
                        $mime,
                    ));
                }
                foreach ($stored as $file) {
                    $this->em->persist(new AudienceAttachment($request, $file->originalName, $file->storedName, $file->mimeType));
                }
            });
        } catch (\Throwable $exception) {
            foreach ($moved as $path) {
                if (is_file($path) && !unlink($path)) {
                    $this->logger->error('Impossible de supprimer une pièce jointe après échec du dépôt.', ['path' => $path]);
                }
            }
            throw $exception;
        }
    }
}
