<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class AudienceDecision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AudienceRequest $audienceRequest;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $actor;

    #[ORM\Column(length: 20)]
    private string $action;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $scheduledAt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason;

    #[ORM\Column(length: 140, nullable: true)]
    private ?string $recipientEmail;

    #[ORM\Column(length: 20)]
    private string $emailStatus;

    public function __construct(AudienceRequest $request, Employee $actor, string $action, ?\DateTimeImmutable $scheduledAt, ?string $reason)
    {
        $this->audienceRequest = $request;
        $this->actor = $actor;
        $this->action = $action;
        $this->createdAt = new \DateTimeImmutable();
        $this->scheduledAt = $scheduledAt;
        $this->reason = $reason;
        $this->recipientEmail = $request->getRequesterEmail();
        $this->emailStatus = $this->recipientEmail ? 'pending' : 'no_email';
    }

    public function getId(): ?int { return $this->id; }
    public function getAudienceRequest(): AudienceRequest { return $this->audienceRequest; }
    public function getActor(): ?Employee { return $this->actor; }
    public function getAction(): string { return $this->action; }

    /** Libellé de la décision pour l'affichage. */
    public function getActionLabel(): string
    {
        return match ($this->action) {
            'accepted' => 'Acceptée',
            'rejected' => 'Refusée',
            'postponed' => 'Reportée',
            'cancelled' => 'Annulée',
            default => $this->action,
        };
    }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getScheduledAt(): ?\DateTimeImmutable { return $this->scheduledAt; }
    public function getReason(): ?string { return $this->reason; }
    public function getRecipientEmail(): ?string { return $this->recipientEmail; }
    public function getEmailStatus(): string { return $this->emailStatus; }
    public function setEmailStatus(string $status): void { $this->emailStatus = $status; }
}
