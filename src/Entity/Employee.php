<?php

namespace App\Entity;

use App\Enum\BadgeColorEnum;
use App\Enum\BadgeStatusEnum;
use App\Enum\EducationLevelEnum;
use App\Enum\MaritalStatusEnum;
use App\Repository\EmployeeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: EmployeeRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Employee extends User
{
    #[Assert\Callback]
    public function validateEntryDates(ExecutionContextInterface $context): void
    {
        if (
            $this->administrationEntryDate
            && $this->prmEntryDate
            && $this->prmEntryDate < $this->administrationEntryDate
        ) {
            $context->buildViolation('La date d’entrée à la PRM ne peut pas précéder l’entrée dans l’administration.')
                ->atPath('prmEntryDate')
                ->addViolation();
        }

        if ($this->supervisor === $this) {
            $context->buildViolation('Un employé ne peut pas être son propre supérieur.')
                ->atPath('supervisor')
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

    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Les informations personnelles sont obligatoires.')]
    #[Assert\Valid]
    private ?Person $person = null;
    
    #[ORM\Column(length: 40, unique: true)]
    private ?string $code = null;

    #[ORM\Column(type: Types::BLOB, nullable: true)]
    private mixed $qr = null;

    /** Numéro de série du badge (séquence « employee_serial_number », ex. 0042). */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $serialNumber = null;

    #[ORM\Column(enumType: BadgeColorEnum::class)]
    private BadgeColorEnum $badgeColor = BadgeColorEnum::GREEN;

    #[ORM\Column(enumType: BadgeStatusEnum::class)]
    private BadgeStatusEnum $badgeStatus = BadgeStatusEnum::ASSIGNED;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $position = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $administrationEntryDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $prmEntryDate = null;

    #[ORM\Column(enumType: EducationLevelEnum::class, nullable: true)]
    private ?EducationLevelEnum $educationLevel = null;

    #[ORM\Column(enumType: MaritalStatusEnum::class, nullable: true)]
    private ?MaritalStatusEnum $maritalStatus = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $emergencyContact = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $spouseEmployee = false;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $notes = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne(inversedBy: 'employees')]
    private ?Department $department = null;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'subordinates')]
    private ?self $supervisor = null;

    /**
     * @var Collection<int, self>
     */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'supervisor')]
    private Collection $subordinates;

    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    private ?Person $spouse = null;

    /**
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class, inversedBy: 'employees')]
    private Collection $children;

    /**
     * @var Collection<int, EmployeeSkill>
     */
    #[ORM\OneToMany(targetEntity: EmployeeSkill::class, mappedBy: 'employee')]
    #[ORM\OrderBy(['level' => 'DESC'])]
    private Collection $employeeSkills;

    public function __construct()
    {
        parent::__construct();
        $this->subordinates = new ArrayCollection();
        $this->children = new ArrayCollection();
        $this->employeeSkills = new ArrayCollection();
    }

    /**
     * @return Collection<int, EmployeeSkill>
     */
    public function getEmployeeSkills(): Collection
    {
        return $this->employeeSkills;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getQr(): mixed
    {
        return $this->qr;
    }

    public function setQr(mixed $qr): static
    {
        $this->qr = $qr;

        return $this;
    }

    public function getSerialNumber(): ?string
    {
        return $this->serialNumber;
    }

    public function setSerialNumber(?string $serialNumber): static
    {
        $this->serialNumber = $serialNumber;

        return $this;
    }

    public function getBadgeColor(): ?BadgeColorEnum
    {
        return $this->badgeColor;
    }

    public function setBadgeColor(BadgeColorEnum $badgeColor): static
    {
        $this->badgeColor = $badgeColor;

        return $this;
    }

    public function getBadgeStatus(): ?BadgeStatusEnum
    {
        return $this->badgeStatus;
    }

    public function setBadgeStatus(BadgeStatusEnum $badgeStatus): static
    {
        $this->badgeStatus = $badgeStatus;

        return $this;
    }

    public function getPosition(): ?string
    {
        return $this->position;
    }

    public function setPosition(?string $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getAdministrationEntryDate(): ?\DateTimeImmutable
    {
        return $this->administrationEntryDate;
    }

    public function setAdministrationEntryDate(?\DateTimeImmutable $administrationEntryDate): static
    {
        $this->administrationEntryDate = $administrationEntryDate;

        return $this;
    }

    public function getPrmEntryDate(): ?\DateTimeImmutable
    {
        return $this->prmEntryDate;
    }

    public function setPrmEntryDate(?\DateTimeImmutable $prmEntryDate): static
    {
        $this->prmEntryDate = $prmEntryDate;

        return $this;
    }

    public function getEducationLevel(): ?EducationLevelEnum
    {
        return $this->educationLevel;
    }

    public function setEducationLevel(?EducationLevelEnum $educationLevel): static
    {
        $this->educationLevel = $educationLevel;

        return $this;
    }

    public function getMaritalStatus(): ?MaritalStatusEnum
    {
        return $this->maritalStatus;
    }

    public function setMaritalStatus(?MaritalStatusEnum $maritalStatus): static
    {
        $this->maritalStatus = $maritalStatus;

        return $this;
    }

    public function getEmergencyContact(): ?string
    {
        return $this->emergencyContact;
    }

    public function setEmergencyContact(?string $emergencyContact): static
    {
        $this->emergencyContact = $emergencyContact;

        return $this;
    }

    public function isSpouseEmployee(): ?bool
    {
        return $this->spouseEmployee;
    }

    public function setSpouseEmployee(bool $spouseEmployee): static
    {
        $this->spouseEmployee = $spouseEmployee;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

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

    public function getDepartment(): ?Department
    {
        return $this->department;
    }

    public function setDepartment(?Department $department): static
    {
        $this->department = $department;

        return $this;
    }

    public function getSupervisor(): ?self
    {
        return $this->supervisor;
    }

    public function setSupervisor(?self $supervisor): static
    {
        $this->supervisor = $supervisor;

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getSubordinates(): Collection
    {
        return $this->subordinates;
    }

    public function addSubordinate(self $subordinate): static
    {
        if (!$this->subordinates->contains($subordinate)) {
            $this->subordinates->add($subordinate);
            $subordinate->setSupervisor($this);
        }

        return $this;
    }

    public function removeSubordinate(self $subordinate): static
    {
        if ($this->subordinates->removeElement($subordinate)) {
            // set the owning side to null (unless already changed)
            if ($subordinate->getSupervisor() === $this) {
                $subordinate->setSupervisor(null);
            }
        }

        return $this;
    }

    public function getPerson(): ?Person
    {
        return $this->person;
    }

    public function setPerson(Person $person): static
    {
        $this->person = $person;

        return $this;
    }

    public function getSpouse(): ?Person
    {
        return $this->spouse;
    }

    public function setSpouse(?Person $spouse): static
    {
        $this->spouse = $spouse;

        return $this;
    }
    
    /**
     * @return Collection<int, Person>
     */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    public function addChild(?Person $child): static
    {
        if (!$this->children->contains($child)) {
            $this->children->add($child);
        }

        return $this;
    }

    public function removeChild(Person $child): static
    {
        $this->children->removeElement($child);

        return $this;
    }

    public function __toString(): string
    {
        return $this->person !== null
            ? sprintf(
                '%s %s',
                $this->person->getLastName(),
                $this->person->getFirstName(),
            )
            : sprintf('Employé #%d (personne non associée)', $this->getId());
    }

    public function getUserIdentifier(): string
    {
        if ($this->getEmail() !== null && $this->getEmail() !== '') {
            return $this->getEmail();
        }

        if (
            $this instanceof Employee
            && $this->getPerson()?->getIdentityDocumentNumber()
        ) {
            return $this->getPerson()->getIdentityDocumentNumber();
        }

        throw new \LogicException(
            'Le compte doit avoir un identifiant valide.'
        );
    }
}