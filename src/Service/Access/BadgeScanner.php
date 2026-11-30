<?php

namespace App\Service\Access;

use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Entity\Checkpoint;
use App\Entity\Employee;
use App\Enum\AccessScanResultEnum;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeColorEnum;
use App\Enum\BadgeStatusEnum;
use App\Enum\UserStatusEnum;
use App\Repository\BadgeAssignmentRepository;
use App\Repository\BadgeRepository;
use App\Repository\EmployeeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Contrôle d'un code scanné dans une zone (point de contrôle) et
 * enregistrement de l'événement d'accès.
 *
 * 1. Le code est d'abord cherché parmi les employés :
 *    - employé qui ne travaille plus à la Présidence (compte non actif) → refusé ;
 *    - badge déclaré perdu → badge perdu ;
 *    - badge inactif, en maintenance ou hors service → refusé ;
 *    - couleur du badge insuffisante pour la zone → refusé, sinon autorisé.
 * 2. Sinon, il est cherché parmi les badges (visiteurs) :
 *    - inconnu → badge inconnu ;
 *    - déclaré perdu → badge perdu ;
 *    - inactif, en maintenance ou hors service → refusé ;
 *    - aucune attribution en cours → non attribué ;
 *    - couleur insuffisante pour la zone → refusé, sinon autorisé.
 *
 * Couleurs hiérarchisées rouge > bleu > vert : un badge ouvre les zones de sa
 * couleur et des couleurs inférieures.
 */
final class BadgeScanner
{
    /** Niveau d'accès par couleur : un badge ouvre les zones de niveau inférieur ou égal. */
    private const LEVELS = [
        BadgeColorEnum::GREEN->value => 1,
        BadgeColorEnum::BLUE->value => 2,
        BadgeColorEnum::RED->value => 3,
    ];

    /** Statuts de badge qui ne permettent aucun accès. */
    private const UNUSABLE = [BadgeStatusEnum::INACTIVE, BadgeStatusEnum::MAINTENANCE, BadgeStatusEnum::OUT_OF_SERVICE];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EmployeeRepository $employees,
        private readonly BadgeRepository $badges,
        private readonly BadgeAssignmentRepository $assignments,
    ) {
    }

    public static function colorAllows(?BadgeColorEnum $badge, ?BadgeColorEnum $zone): bool
    {
        if ($badge === null || $zone === null) {
            return false;
        }

        return self::LEVELS[$badge->value] >= self::LEVELS[$zone->value];
    }

    public function scan(string $code, Checkpoint $zone, Employee $agent, bool $fireDetected = false, ?string $fireDetails = null): BadgeScanResult
    {
        $code = trim($code);
        $event = (new AccessEvent())
            ->setScannedBadgeCode(mb_substr($code, 0, 100))
            ->setScannedBy($agent)
            ->setLocation($zone)
            ->setFireDetected($fireDetected);

        // 1. Code d'un employé ; 2. sinon, badge visiteur.
        $employee = $code !== '' ? $this->employees->findOneBy(['code' => $code]) : null;
        if ($employee instanceof Employee) {
            $event->setPerson($employee->getPerson())
                ->setResult($this->decideForEmployee($employee, $zone));
        } else {
            $badge = $code !== '' ? $this->badges->findOneBy(['code' => $code]) : null;
            $assignment = $badge instanceof Badge ? $this->currentAssignment($badge) : null;
            $event->setBadge($badge)
                ->setBadgeAssignment($assignment)
                ->setPerson($assignment?->getPerson())
                ->setResult($this->decideForBadge($badge, $assignment, $zone));
        }

        if ($fireDetected) {
            $event->setFireDetails($fireDetails !== null && trim($fireDetails) !== '' ? trim($fireDetails) : null)
                ->setReportRequired(true);
        }
        $this->em->persist($event);
        $this->em->flush();

        return new BadgeScanResult($event, $employee instanceof Employee ? $employee : null);
    }

    private function decideForEmployee(Employee $employee, Checkpoint $zone): AccessScanResultEnum
    {
        if ($employee->getStatus() !== UserStatusEnum::ACTIVE) {
            return AccessScanResultEnum::FORMER_EMPLOYEE;
        }
        if ($employee->getBadgeStatus() === BadgeStatusEnum::LOST) {
            return AccessScanResultEnum::LOST_BADGE;
        }
        if (in_array($employee->getBadgeStatus(), self::UNUSABLE, true)) {
            return AccessScanResultEnum::ACCESS_DENIED;
        }

        return self::colorAllows($employee->getBadgeColor(), $zone->getColor())
            ? AccessScanResultEnum::ACCESS_GRANTED
            : AccessScanResultEnum::ACCESS_DENIED;
    }

    private function decideForBadge(?Badge $badge, ?BadgeAssignment $assignment, Checkpoint $zone): AccessScanResultEnum
    {
        if (!$badge instanceof Badge) {
            return AccessScanResultEnum::UNKNOWN_BADGE;
        }
        if ($badge->getStatus() === BadgeStatusEnum::LOST) {
            return AccessScanResultEnum::LOST_BADGE;
        }
        if (in_array($badge->getStatus(), self::UNUSABLE, true)) {
            return AccessScanResultEnum::ACCESS_DENIED;
        }
        if (!$assignment instanceof BadgeAssignment) {
            return AccessScanResultEnum::BADGE_NOT_ASSIGNED;
        }

        return self::colorAllows($badge->getColor(), $zone->getColor())
            ? AccessScanResultEnum::ACCESS_GRANTED
            : AccessScanResultEnum::ACCESS_DENIED;
    }

    /** Attribution en cours : non restituée, non perdue. */
    private function currentAssignment(Badge $badge): ?BadgeAssignment
    {
        return $this->assignments->findOneBy(
            ['badge' => $badge, 'status' => BadgeAssignmentStatusEnum::ASSIGNED, 'returnedAt' => null],
            ['assignedAt' => 'DESC'],
        );
    }
}
