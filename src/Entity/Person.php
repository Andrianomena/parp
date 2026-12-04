<?php

namespace App\Entity;

use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\PersonTypeEnum;
use App\Repository\PersonRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: PersonRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['identityDocumentNumber'], message: 'Ce numéro de pièce d’identité est déjà enregistré.', ignoreNull: true)]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse e-mail est déjà utilisée par une autre personne.', ignoreNull: true)]
#[UniqueEntity(fields: ['phone'], message: 'Ce numéro de téléphone est déjà utilisé par une autre personne.', ignoreNull: true)]
class Person
{
    #[Assert\Callback]
    public function validateIdentityDocumentDates(ExecutionContextInterface $context): void
    {
        if (
            $this->identityDocumentDate
            && $this->identityDocumentExpiryDate
            && $this->identityDocumentExpiryDate < $this->identityDocumentDate
        ) {
            $context->buildViolation('La date d’expiration doit être postérieure à la date de délivrance.')
                ->atPath('identityDocumentExpiryDate')
                ->addViolation();
        }
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;
    
    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 60)]
    private ?string $lastName = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $firstName = null;

    #[ORM\Column(enumType: GenderEnum::class, nullable: true)]
    private ?GenderEnum $gender = null;

    #[ORM\Column(length: 20, enumType: PersonTypeEnum::class, nullable: true)]
    private ?PersonTypeEnum $personType = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\LessThanOrEqual('today', message: 'La date de naissance ne peut pas être dans le futur.')]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $birthPlace = null;

    #[ORM\Column(enumType: IdentityDocumentTypeEnum::class, length: 50, nullable: true)]
    private ?IdentityDocumentTypeEnum $identityDocumentType = IdentityDocumentTypeEnum::NATIONAL_ID;

    #[ORM\Column(length: 100, nullable: true, unique: true)]
    private ?string $identityDocumentNumber = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $identityDocumentDate = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $identityDocumentPlace = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $duplicateIdentityDocumentDate = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $duplicateIdentityDocumentPlace = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $identityDocumentExpiryDate = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $identityDocumentIssuingAuthority = null;

    #[ORM\Column(length: 140, unique: true, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 140)]
    private ?string $email = null;

    #[ORM\Column(length: 30, unique: true, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $phone = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(type: Types::BLOB, nullable: true)]
    private mixed $photo = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $photoType = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, Employee>
     */
    #[ORM\ManyToMany(targetEntity: Employee::class, mappedBy: 'children')]
    private Collection $employees;

    public function __construct()
    {
        $this->employees = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getGender(): ?GenderEnum
    {
        return $this->gender;
    }

    public function setGender(?GenderEnum $gender): static
    {
        $this->gender = $gender;

        return $this;
    }

    public function getPersonType(): ?PersonTypeEnum
    {
        return $this->personType;
    }

    public function setPersonType(?PersonTypeEnum $personType): static
    {
        $this->personType = $personType;

        return $this;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getBirthPlace(): ?string
    {
        return $this->birthPlace;
    }

    public function setBirthPlace(?string $birthPlace): static
    {
        $this->birthPlace = $birthPlace;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getPhoto(): mixed
    {
        return $this->photo;
    }

    public function setPhoto(mixed $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    public function getPhotoType(): ?string
    {
        return $this->photoType;
    }

    public function setPhotoType(?string $photoType): static
    {
        $this->photoType = $photoType;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getIdentityDocumentType(): ?IdentityDocumentTypeEnum
    {
        return $this->identityDocumentType;
    }

    public function setIdentityDocumentType(?IdentityDocumentTypeEnum $identityDocumentType): static
    {
        $this->identityDocumentType = $identityDocumentType;

        return $this;
    }

    public function getIdentityDocumentNumber(): ?string
    {
        return $this->identityDocumentNumber;
    }

    public function setIdentityDocumentNumber(?string $identityDocumentNumber): static
    {
        $this->identityDocumentNumber = $identityDocumentNumber;

        return $this;
    }

    public function getIdentityDocumentDate(): ?\DateTimeImmutable
    {
        return $this->identityDocumentDate;
    }

    public function setIdentityDocumentDate(?\DateTimeImmutable $identityDocumentDate): static
    {
        $this->identityDocumentDate = $identityDocumentDate;

        return $this;
    }

    public function getIdentityDocumentPlace(): ?string
    {
        return $this->identityDocumentPlace;
    }

    public function setIdentityDocumentPlace(?string $identityDocumentPlace): static
    {
        $this->identityDocumentPlace = $identityDocumentPlace;

        return $this;
    }

    public function getDuplicateIdentityDocumentDate(): ?\DateTimeImmutable
    {
        return $this->duplicateIdentityDocumentDate;
    }

    public function setDuplicateIdentityDocumentDate(?\DateTimeImmutable $duplicateIdentityDocumentDate): static
    {
        $this->duplicateIdentityDocumentDate = $duplicateIdentityDocumentDate;

        return $this;
    }

    public function getDuplicateIdentityDocumentPlace(): ?string
    {
        return $this->duplicateIdentityDocumentPlace;
    }

    public function setDuplicateIdentityDocumentPlace(?string $duplicateIdentityDocumentPlace): static
    {
        $this->duplicateIdentityDocumentPlace = $duplicateIdentityDocumentPlace;

        return $this;
    }

    public function getIdentityDocumentExpiryDate(): ?\DateTimeImmutable
    {
        return $this->identityDocumentExpiryDate;
    }

    public function setIdentityDocumentExpiryDate(?\DateTimeImmutable $identityDocumentExpiryDate): static
    {
        $this->identityDocumentExpiryDate = $identityDocumentExpiryDate;

        return $this;
    }

    public function getIdentityDocumentIssuingAuthority(): ?string
    {
        return $this->identityDocumentIssuingAuthority;
    }

    public function setIdentityDocumentIssuingAuthority(?string $identityDocumentIssuingAuthority): static
    {
        $this->identityDocumentIssuingAuthority = $identityDocumentIssuingAuthority;

        return $this;
    }

    /**
     * @return Collection<int, Employee>
     */
    public function getEmployees(): Collection
    {
        return $this->employees;
    }

    public function addEmployee(Employee $employee): static
    {
        if (!$this->employees->contains($employee)) {
            $this->employees->add($employee);
        }

        return $this;
    }

    public function removeEmployee(?Employee $employee): static
    {
        $this->employees->removeElement($employee);

        return $this;
    }

    public function __toString(): string
    {
        return sprintf(
            "%s %s",
            $this->lastName,
            $this->firstName
        );
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getBase64(): string
    {
        if (empty($this->photo)) {
            return $this->getBase64FromDefaultImage();
        }

        if (is_resource($this->photo)) {
            // Repositionner le curseur au début du flux
            if (stream_get_meta_data($this->photo)['seekable']) {
                rewind($this->photo);
            }

            $photo = stream_get_contents($this->photo);
        } else {
            $photo = $this->photo;
        }

        if ($photo === false || $photo === '') {
            return $this->getBase64FromDefaultImage();
        }

        return sprintf(
            'data:%s;base64,%s',
            $this->photoType ?? 'image/jpeg',
            base64_encode($photo)
        );
    }

    private function getBase64FromDefaultImage(): string
    {
        $path = dirname(__DIR__, 2) . '/public/images/avatar.jpg';

        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException(
                'L’image par défaut est introuvable : ' . $path
            );
        }

        $imageData = file_get_contents($path);

        if ($imageData === false) {
            throw new \RuntimeException(
                'Impossible de lire l’image par défaut.'
            );
        }

        $mime = mime_content_type($path) ?: 'image/jpeg';

        return sprintf(
            'data:%s;base64,%s',
            $mime,
            base64_encode($imageData)
        );
    }
}
