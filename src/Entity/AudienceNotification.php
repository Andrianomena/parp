<?php

namespace App\Entity;

use App\Repository\AudienceNotificationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AudienceNotificationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_audience_notification_recipient', columns: ['audience_request_id', 'recipient_id'])]
class AudienceNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AudienceRequest::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AudienceRequest $audienceRequest;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Employee $recipient;

    #[ORM\Column(length: 20)]
    private string $emailStatus = 'pending';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    /** Première consultation par le destinataire ; null tant qu'elle n'est pas lue. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(AudienceRequest $audienceRequest, Employee $recipient)
    {
        $this->audienceRequest = $audienceRequest;
        $this->recipient = $recipient;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getAudienceRequest(): AudienceRequest { return $this->audienceRequest; }
    public function getRecipient(): Employee { return $this->recipient; }
    public function getEmailStatus(): string { return $this->emailStatus; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getSentAt(): ?\DateTimeImmutable { return $this->sentAt; }
    public function getReadAt(): ?\DateTimeImmutable { return $this->readAt; }
    public function isRead(): bool { return $this->readAt !== null; }

    /** Marque la notification comme lue ; la date de première lecture est conservée. */
    public function markRead(): void
    {
        $this->readAt ??= new \DateTimeImmutable();
    }

    public function markFailed(): void
    {
        $this->emailStatus = 'failed';
    }

    public function markSent(): void
    {
        $this->emailStatus = 'sent';
        $this->sentAt = new \DateTimeImmutable();
    }
}
