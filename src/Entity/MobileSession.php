<?php

namespace App\Entity;

use App\Repository\MobileSessionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Session de l'application mobile de scan : un agent connecté dans une zone
 * (point de contrôle).
 *
 * Porte le jeton de rafraîchissement, dont seule l'empreinte SHA-256 est
 * conservée. Chaque rafraîchissement remplace le jeton (usage unique) ; une
 * session révoquée ou expirée ne peut plus en délivrer.
 */
#[ORM\Entity(repositoryClass: MobileSessionRepository::class)]
#[ORM\Index(name: 'idx_mobile_session_user', columns: ['user_id'])]
class MobileSession
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Checkpoint::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Checkpoint $zone;

    /** Empreinte SHA-256 (hexadécimale) du jeton de rafraîchissement en cours. */
    #[ORM\Column(length: 64, unique: true)]
    private string $refreshTokenHash;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastRefreshedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    /** Appareil déclaré par l'application (facultatif, pour le suivi). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $device = null;

    public function __construct(User $user, Checkpoint $zone, string $refreshTokenHash, \DateTimeImmutable $expiresAt, ?string $device = null)
    {
        $this->user = $user;
        $this->zone = $zone;
        $this->refreshTokenHash = $refreshTokenHash;
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $expiresAt;
        $this->device = $device;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getZone(): Checkpoint { return $this->zone; }
    public function getRefreshTokenHash(): string { return $this->refreshTokenHash; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getLastRefreshedAt(): ?\DateTimeImmutable { return $this->lastRefreshedAt; }
    public function getRevokedAt(): ?\DateTimeImmutable { return $this->revokedAt; }
    public function getDevice(): ?string { return $this->device; }

    public function isUsable(\DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null && $this->expiresAt > $now;
    }

    /** Remplace le jeton de rafraîchissement (rotation à chaque usage). */
    public function rotate(string $refreshTokenHash, \DateTimeImmutable $now): void
    {
        $this->refreshTokenHash = $refreshTokenHash;
        $this->lastRefreshedAt = $now;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }
}
