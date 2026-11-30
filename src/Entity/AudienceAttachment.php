<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class AudienceAttachment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AudienceRequest::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AudienceRequest $audienceRequest;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 255)]
    private string $filePath;

    #[ORM\Column(length: 100)]
    private string $mimeType;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(AudienceRequest $request, string $originalName, string $filePath, string $mimeType)
    {
        $this->audienceRequest = $request;
        $this->originalName = $originalName;
        $this->filePath = $filePath;
        $this->mimeType = $mimeType;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAudienceRequest(): AudienceRequest
    {
        return $this->audienceRequest;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
