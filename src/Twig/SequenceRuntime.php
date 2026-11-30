<?php

namespace App\Twig;

use App\Service\Admin\SequenceAdministration;
use Twig\Attribute\AsTwigFunction;

/** Aperçu d'un code généré par une séquence (ex. EMP-%05d, 42 → EMP-00042). */
final class SequenceRuntime
{
    #[AsTwigFunction('sequence_preview')]
    public function preview(?string $format, int $number): string
    {
        return SequenceAdministration::preview($format, $number);
    }
}
