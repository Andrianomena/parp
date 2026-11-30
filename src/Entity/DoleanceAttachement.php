<?php

namespace App\Entity;

use App\Repository\DoleanceAttachementRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DoleanceAttachementRepository::class)]
#[ORM\Table(name: 'doleance_attachements')]
class DoleanceAttachement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'doleanceAttachements')]
    #[ORM\JoinColumn(name: 'doleance_id', referencedColumnName: 'id', nullable: false)]
    private ?Doleance $doleance = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le nom d\'origine est requis.')]
    private ?string $originalName = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le chemin du fichier est requis.')]
    private ?string $filePath = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le type du fichier est requis.')]
    private ?string $fileType = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDoleance(): ?Doleance
    {
        return $this->doleance;
    }
    public function setDoleance(?Doleance $doleance): static
    {
        $this->doleance = $doleance;
        return $this;
    }

    public function getOriginalName(): ?string
    {
        return $this->originalName;
    }
    public function setOriginalName(string $originalName): static
    {
        $this->originalName = $originalName;
        return $this;
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }
    public function setFilePath(string $filePath): static
    {
        $this->filePath = $filePath;
        return $this;
    }

    public function getFileType(): ?string
    {
        return $this->fileType;
    }
    public function setFileType(string $fileType): static
    {
        $this->fileType = $fileType;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}

