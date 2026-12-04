<?php

namespace App\Service\Sms;

use App\Entity\MedicalAccessLog;
use App\Entity\Person;
use App\Enum\MedicalAccessAction;
use Doctrine\ORM\EntityManagerInterface;

final class MedicalAccessLogger
{
    public function __construct(
        private readonly CurrentDoctor $currentDoctor,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function log(MedicalAccessAction $action, ?Person $patient = null): void
    {
        $doctor = $this->currentDoctor->get();
        if ($doctor === null) {
            return;
        }

        $log = (new MedicalAccessLog())
            ->setDoctor($doctor)
            ->setAction($action)
            ->setPatient($patient);

        $this->em->persist($log);
        $this->em->flush();
    }
}
