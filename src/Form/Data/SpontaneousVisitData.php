<?php

namespace App\Form\Data;

use App\Entity\Employee;
use Symfony\Component\Validator\Constraints as Assert;

final class SpontaneousVisitData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    public ?string $subject = null;

    #[Assert\NotNull]
    public ?Employee $host = null;

    #[Assert\Valid]
    public ReceptionVisitorData $visitor;

    public function __construct()
    {
        $this->visitor = new ReceptionVisitorData();
    }
}
