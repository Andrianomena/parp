<?php

namespace App\Controller\Api;

use App\DTO\Api\RefreshTokenRequest;
use App\DTO\Api\ScanRequest;
use App\Entity\Employee;
use App\Entity\MobileSession;
use App\Enum\AccessScanResultEnum;
use App\Repository\CheckpointRepository;
use App\Security\Mobile\MobilePresenter;
use App\Security\Mobile\MobileSessionException;
use App\Security\Mobile\MobileSessionManager;
use App\Security\Mobile\MobileTokenListener;
use App\Service\Access\BadgeScanner;
use App\Service\Access\BadgeScanResult;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API de l'application mobile de scan de badges.
 *
 * La connexion (POST /api/login) est traitée par
 * App\Security\Mobile\MobileLoginAuthenticator. Les autres routes, hors
 * zones et rafraîchissement, exigent l'en-tête « Authorization: Bearer <jeton> ».
 */
#[Route('/api', name: 'api_', format: 'json')]
final class MobileScanController extends AbstractController
{
    public function __construct(private readonly MobileSessionManager $sessions)
    {
    }

    /**
     * Connexion : {"email", "password", "zone", "device"?}. La requête est
     * entièrement traitée par MobileLoginAuthenticator (pare-feu api_login) ;
     * la route n'existe que pour que le routeur l'accepte.
     */
    #[Route('/login', name: 'login', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('Traité par le pare-feu api_login.');
    }

    /** Zones actives proposées à la connexion (public). */
    #[Route('/zones', name: 'zones', methods: ['GET'])]
    public function zones(CheckpointRepository $checkpoints): JsonResponse
    {
        $zones = $checkpoints->findBy(['status' => true], ['name' => 'ASC']);

        return $this->json(['zones' => array_map(MobilePresenter::zone(...), $zones)]);
    }

    /** Nouveau jeton d'accès à partir du jeton de rafraîchissement (public). */
    #[Route('/token/refresh', name: 'token_refresh', methods: ['POST'])]
    public function refresh(#[MapRequestPayload] RefreshTokenRequest $payload): JsonResponse
    {
        try {
            return $this->json($this->sessions->refresh($payload->refreshToken));
        } catch (MobileSessionException $exception) {
            return $this->json(['code' => Response::HTTP_UNAUTHORIZED, 'message' => $exception->getMessageKey()], Response::HTTP_UNAUTHORIZED);
        }
    }

    /** Agent connecté et zone de la session. */
    #[Route('/me', name: 'me', methods: ['GET'])]
    public function me(Request $request): JsonResponse
    {
        $session = $this->session($request);

        return $this->json([
            'agent' => MobilePresenter::agent($session->getUser()),
            'zone' => MobilePresenter::zone($session->getZone()),
            'session_expires_at' => $session->getExpiresAt()->format(\DATE_ATOM),
        ]);
    }

    /** Ferme la session : jeton d'accès et de rafraîchissement deviennent inutilisables. */
    #[Route('/logout', name: 'logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $this->sessions->close($this->session($request));

        return $this->json(['message' => 'Session fermée.']);
    }

    /** Scan d'un badge dans la zone de la session : résultat et enregistrement de l'accès. */
    #[Route('/scans', name: 'scan', methods: ['POST'])]
    public function scan(Request $request, #[MapRequestPayload] ScanRequest $payload, BadgeScanner $scanner): JsonResponse
    {
        $session = $this->session($request);
        $agent = $session->getUser();
        if (!$agent instanceof Employee) {
            return $this->json(['code' => Response::HTTP_FORBIDDEN, 'message' => 'Seul un employé peut enregistrer un scan.'], Response::HTTP_FORBIDDEN);
        }

        $result = $scanner->scan($payload->badgeCode, $session->getZone(), $agent, $payload->fireDetected, $payload->fireDetails);

        return $this->json(self::scanResult($result), Response::HTTP_CREATED);
    }

    /** @return array<string, mixed> */
    private static function scanResult(BadgeScanResult $result): array
    {
        $event = $result->event;
        $person = $event->getPerson();
        // Badge d'employé (code de l'employé) ou badge visiteur ; aucun si le code est inconnu.
        $employee = $result->employee;
        $visitorBadge = $event->getBadge();
        [$holder, $badge] = match (true) {
            $employee !== null => ['employee', [
                'code' => $employee->getCode(),
                // Numéro de série du badge de l'employé (ex. 0042).
                'number' => $employee->getSerialNumber(),
                'color' => $employee->getBadgeColor()?->value,
                'color_label' => $employee->getBadgeColor()?->label(),
                'status' => $employee->getBadgeStatus()?->value,
                'status_label' => $employee->getBadgeStatus()?->label(),
            ]],
            $visitorBadge !== null => ['visitor', [
                'code' => $visitorBadge->getCode(),
                'number' => $visitorBadge->getPhysicalNumber(),
                'color' => $visitorBadge->getColor()?->value,
                'color_label' => $visitorBadge->getColor()?->label(),
                'status' => $visitorBadge->getStatus()?->value,
                'status_label' => $visitorBadge->getStatus()?->label(),
            ]],
            default => [null, null],
        };

        return [
            'id' => $event->getId(),
            'result' => $event->getResult()->value,
            'result_label' => $event->getResult()->label(),
            'granted' => $event->getResult() === AccessScanResultEnum::ACCESS_GRANTED,
            'holder_type' => $holder,
            // Code, numéro (série pour un employé, physique pour un visiteur), couleur et statut du badge.
            'badge' => $badge,
            'person' => $person ? MobilePresenter::person($person) : null,
            'employee' => $result->employee ? MobilePresenter::employee($result->employee) : null,
            'zone' => $event->getLocation() ? MobilePresenter::zone($event->getLocation()) : null,
            'fire_detected' => $event->isFireDetected(),
            'scanned_at' => $event->getScannedAt()->format(\DATE_ATOM),
        ];
    }

    private function session(Request $request): MobileSession
    {
        return MobileTokenListener::session($request)
            ?? throw $this->createAccessDeniedException('Session mobile introuvable.');
    }
}
