<?php

namespace App\Service\Sms;

use App\Entity\Doctor;
use App\Entity\Employee;
use App\Repository\DoctorRepository;
use Symfony\Bundle\SecurityBundle\Security;

final class CurrentDoctor
{
    private bool $resolved = false;
    private ?Doctor $doctor = null;

    public function __construct(
        private readonly Security $security,
        private readonly DoctorRepository $doctors,
    ) {
    }

    public function get(): ?Doctor
    {
        if (!$this->resolved) {
            $this->resolved = true;
            $user = $this->security->getUser();

            if ($user instanceof Employee) {
                $doctor = $this->doctors->findOneBy(['employee' => $user]);
                $this->doctor = $doctor?->isActive() ? $doctor : null;
            }
        }

        return $this->doctor;
    }
}
