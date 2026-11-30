<?php

namespace App\Service\Doleance;

use App\Repository\DoleanceRepository;

class CodeGeneratorService
{
    public function __construct(private DoleanceRepository $doleanceRepository) {}

    /**
     * Génère un code de suivi unique au format DOL-YYYYMMDD-XXXXXX,
     * attendu par la regex de suivi (TrackingCode::PATTERN).
     */
    public function generateTrackingCode(): string
    {
        do {
            $code = sprintf('DOL-%s-%s', date('Ymd'), strtoupper(bin2hex(random_bytes(3))));
        } while ($this->doleanceRepository->findOneBy(['trackingCode' => $code]) !== null);

        return $code;
    }
}
