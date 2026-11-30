<?php

namespace App\Security\Mobile;

use App\Entity\Checkpoint;
use App\Entity\MobileSession;
use App\Entity\User;
use App\Enum\UserStatusEnum;
use App\Repository\MobileSessionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ouverture, renouvellement et fermeture des sessions de l'application mobile.
 *
 * Une session associe un agent à la zone (point de contrôle) choisie à la
 * connexion. Elle délivre :
 * - un jeton d'accès JWT (1 h, lexik_jwt_authentication.token_ttl) portant
 *   les revendications `zone` (point de contrôle) et `sid` (session) ;
 * - un jeton de rafraîchissement opaque, à usage unique, dont seule
 *   l'empreinte est conservée.
 */
final class MobileSessionManager
{
    public const CLAIM_ZONE = 'zone';
    public const CLAIM_SESSION = 'sid';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MobileSessionRepository $sessions,
        private readonly JWTTokenManagerInterface $jwt,
        #[Autowire('%mobile.session_ttl%')]
        private readonly int $sessionTtl,
        #[Autowire('%lexik_jwt_authentication.token_ttl%')]
        private readonly int $tokenTtl,
    ) {
    }

    /** @return array<string, mixed> réponse de connexion */
    public function open(User $user, Checkpoint $zone, ?string $device): array
    {
        $refreshToken = self::newRefreshToken();
        $now = new \DateTimeImmutable();
        $session = new MobileSession($user, $zone, self::hash($refreshToken), $now->modify('+'.$this->sessionTtl.' seconds'),
            $device !== null && trim($device) !== '' ? mb_substr(trim($device), 0, 120) : null);
        $this->em->persist($session);
        $this->em->flush();

        return $this->tokens($session, $refreshToken);
    }

    /**
     * Renouvelle le jeton d'accès et remplace le jeton de rafraîchissement.
     *
     * @return array<string, mixed>
     *
     * @throws MobileSessionException si le jeton est inconnu, déjà utilisé,
     *                                expiré, révoqué, ou si le compte ou la zone n'est plus actif
     */
    public function refresh(string $refreshToken): array
    {
        return $this->em->wrapInTransaction(function () use ($refreshToken): array {
            $session = $this->sessions->findOneByRefreshTokenHash(self::hash($refreshToken));
            if (!$session instanceof MobileSession) {
                throw new MobileSessionException('Jeton de rafraîchissement invalide ou déjà utilisé : reconnectez-vous.');
            }
            // Verrou : deux rafraîchissements simultanés du même jeton ne passent pas tous les deux.
            $this->em->refresh($session, LockMode::PESSIMISTIC_WRITE);
            if ($session->getRefreshTokenHash() !== self::hash($refreshToken)) {
                throw new MobileSessionException('Jeton de rafraîchissement invalide ou déjà utilisé : reconnectez-vous.');
            }
            $this->assertUsable($session);

            $newToken = self::newRefreshToken();
            $session->rotate(self::hash($newToken), new \DateTimeImmutable());

            return $this->tokens($session, $newToken);
        });
    }

    public function close(MobileSession $session): void
    {
        $session->revoke(new \DateTimeImmutable());
        $this->em->flush();
    }

    /**
     * Session d'un jeton d'accès, si elle est encore valable (non révoquée,
     * non expirée, compte et zone actifs).
     *
     * @throws MobileSessionException
     */
    public function activeSession(int $sessionId, string $userIdentifier): MobileSession
    {
        $session = $this->sessions->find($sessionId);
        if (!$session instanceof MobileSession || $session->getUser()->getUserIdentifier() !== $userIdentifier) {
            throw new MobileSessionException('Session inconnue : reconnectez-vous.');
        }
        $this->assertUsable($session);

        return $session;
    }

    /** @throws MobileSessionException */
    private function assertUsable(MobileSession $session): void
    {
        if (!$session->isUsable(new \DateTimeImmutable())) {
            throw new MobileSessionException('Session expirée ou fermée : reconnectez-vous.');
        }
        if ($session->getUser()->getStatus() !== UserStatusEnum::ACTIVE) {
            throw new MobileSessionException('Votre compte est désactivé. Contactez l’administrateur de l’application.');
        }
        if ($session->getZone()->isStatus() !== true) {
            throw new MobileSessionException('Cette zone n’est plus active : reconnectez-vous en choisissant une autre zone.');
        }
    }

    /** @return array<string, mixed> */
    private function tokens(MobileSession $session, string $refreshToken): array
    {
        $user = $session->getUser();

        return [
            'token' => $this->jwt->createFromPayload($user, [
                self::CLAIM_ZONE => $session->getZone()->getId(),
                self::CLAIM_SESSION => $session->getId(),
            ]),
            'token_type' => 'Bearer',
            'expires_in' => $this->tokenTtl,
            'refresh_token' => $refreshToken,
            'refresh_token_expires_at' => $session->getExpiresAt()->format(\DATE_ATOM),
            'agent' => MobilePresenter::agent($user),
            'zone' => MobilePresenter::zone($session->getZone()),
        ];
    }

    private static function newRefreshToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
