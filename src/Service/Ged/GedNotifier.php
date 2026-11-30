<?php

namespace App\Service\Ged;

use App\Entity\Department;
use App\Entity\Document;
use App\Entity\Employee;
use App\Entity\GedNotification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Crée les notifications de la GED. Elles sont enregistrées au flush suivant.
 */
final class GedNotifier
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    /**
     * Notifie tous les employés d'un département (sauf l'auteur de l'action).
     */
    public function notifyDepartment(?Department $department, Document $document, string $type, string $message): void
    {
        if ($department === null) {
            return;
        }

        $employees = $this->em->createQueryBuilder()
            ->select('e')
            ->from(Employee::class, 'e')
            ->where('e.department = :department')
            ->setParameter('department', $department)
            ->getQuery()
            ->getResult();

        foreach ($employees as $employee) {
            $this->notifyUser($employee, $document, $type, $message);
        }
    }

    public function notifyUser(?User $recipient, Document $document, string $type, string $message): void
    {
        if ($recipient === null) {
            return;
        }

        $actor = $this->security->getUser();
        if ($actor instanceof User && $actor->getId() === $recipient->getId()) {
            return; // pas de notification pour sa propre action
        }

        $notification = (new GedNotification())
            ->setRecipient($recipient)
            ->setDocument($document)
            ->setType($type)
            ->setMessage(mb_substr($message, 0, 255))
            ->setIsRead(false)
            ->setCreatedAt(new \DateTimeImmutable());

        $this->em->persist($notification);
    }

    public function unreadCount(?User $user): int
    {
        if ($user === null || $user->getId() === null) {
            return 0;
        }

        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(n.id)')
            ->from(GedNotification::class, 'n')
            ->where('n.recipient = :user')
            ->andWhere('n.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return GedNotification[]
     */
    public function latest(User $user, int $limit = 100): array
    {
        return $this->em->createQueryBuilder()
            ->select('n', 'd')
            ->from(GedNotification::class, 'n')
            ->leftJoin('n.document', 'd')
            ->where('n.recipient = :user')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function markAllRead(User $user): void
    {
        $this->em->createQueryBuilder()
            ->update(GedNotification::class, 'n')
            ->set('n.isRead', 'true')
            ->where('n.recipient = :user')
            ->andWhere('n.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
