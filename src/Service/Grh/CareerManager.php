<?php

namespace App\Service\Grh;

use App\Entity\CareerEvent;
use Doctrine\ORM\EntityManagerInterface;

class CareerManager
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Pré-remplit la situation « avant » à partir du dossier de l'employé. */
    public function snapshot(CareerEvent $event): void
    {
        $employee = $event->getEmployee();
        if (!$employee) {
            return;
        }

        $event->setFromPosition($event->getFromPosition() ?: $employee->getPosition())
            ->setFromDepartment($event->getFromDepartment() ?? $employee->getDepartment());
    }

    /** Enregistre l'événement et, si demandé, reporte le nouveau poste / département dans le dossier. */
    public function record(CareerEvent $event, bool $applyToEmployee): void
    {
        $this->snapshot($event);

        if ($applyToEmployee && $employee = $event->getEmployee()) {
            if ($event->getToPosition()) {
                $employee->setPosition($event->getToPosition());
            }
            if ($event->getToDepartment()) {
                $employee->setDepartment($event->getToDepartment());
            }
        }

        $this->em->persist($event);
        $this->em->flush();
    }
}
