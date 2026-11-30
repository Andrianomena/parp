<?php

namespace App\Entity;

use App\Repository\EmployeeSkillRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EmployeeSkillRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_employee_skill', columns: ['employee_id', 'skill_id'])]
class EmployeeSkill
{
    public const LEVELS = [
        1 => 'Notions',
        2 => 'Débutant',
        3 => 'Intermédiaire',
        4 => 'Avancé',
        5 => 'Expert',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'employeeSkills')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Employee $employee = null;

    #[ORM\ManyToOne(inversedBy: 'employeeSkills')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Sélectionnez une compétence.')]
    private ?Skill $skill = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(min: 1, max: 5, notInRangeMessage: 'Le niveau doit être compris entre 1 et 5.')]
    private int $level = 1;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\LessThanOrEqual('today', message: 'La date d’évaluation ne peut pas être dans le futur.')]
    private ?\DateTimeImmutable $assessedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $comment = null;

    public function getLevelLabel(): string
    {
        return self::LEVELS[$this->level] ?? (string) $this->level;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(?Employee $employee): static
    {
        $this->employee = $employee;

        return $this;
    }

    public function getSkill(): ?Skill
    {
        return $this->skill;
    }

    public function setSkill(?Skill $skill): static
    {
        $this->skill = $skill;

        return $this;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): static
    {
        $this->level = $level;

        return $this;
    }

    public function getAssessedAt(): ?\DateTimeImmutable
    {
        return $this->assessedAt;
    }

    public function setAssessedAt(?\DateTimeImmutable $assessedAt): static
    {
        $this->assessedAt = $assessedAt;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }
}
