<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'UNIQ_VISIT_PARTICIPANT', columns: ['visit_id', 'person_id'])]
class VisitParticipant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Visit $visit;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Person $person;

    #[ORM\Column(length: 60)]
    private string $firstName;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $createdBy;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?BadgeAssignment $badgeAssignment = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedInAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedOutAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $checkedOutBy = null;

    public function __construct(Visit $visit, Person $person, string $firstName, Employee $createdBy)
    {
        $this->visit = $visit;
        $this->person = $person;
        $this->firstName = $firstName;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getVisit(): Visit { return $this->visit; }
    public function getPerson(): Person { return $this->person; }
    public function getFirstName(): string { return $this->firstName; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreatedBy(): ?Employee { return $this->createdBy; }
    public function getBadgeAssignment(): ?BadgeAssignment { return $this->badgeAssignment; }
    public function getCheckedInAt(): ?\DateTimeImmutable { return $this->checkedInAt; }
    public function getCheckedOutAt(): ?\DateTimeImmutable { return $this->checkedOutAt; }
    public function getCheckedOutBy(): ?Employee { return $this->checkedOutBy; }

    public function checkIn(BadgeAssignment $assignment, \DateTimeImmutable $time): void
    {
        $this->badgeAssignment = $assignment;
        $this->checkedInAt = $time;
    }

    public function checkOut(Employee $actor, \DateTimeImmutable $time): void
    {
        $this->checkedOutBy = $actor;
        $this->checkedOutAt = $time;
    }
}
