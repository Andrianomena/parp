<?php

namespace App\DTO\Api;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps de POST /api/scans :
 * {"badge_code": "...", "fire_detected": false, "fire_details": null}.
 */
final readonly class ScanRequest
{
    public function __construct(
        #[SerializedName('badge_code')]
        #[Assert\NotBlank(message: 'Le code du badge est requis.', normalizer: 'trim')]
        #[Assert\Length(max: 100)]
        public string $badgeCode = '',
        #[SerializedName('fire_detected')]
        public bool $fireDetected = false,
        #[SerializedName('fire_details')]
        #[Assert\Length(max: 2000)]
        public ?string $fireDetails = null,
    ) {
    }
}
