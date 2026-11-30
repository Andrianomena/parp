<?php

namespace App\DTO\Api;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/** Corps de POST /api/token/refresh et /api/logout : {"refresh_token": "..."}. */
final readonly class RefreshTokenRequest
{
    public function __construct(
        #[SerializedName('refresh_token')]
        #[Assert\NotBlank(message: 'Le jeton de rafraîchissement est requis.')]
        #[Assert\Length(max: 128)]
        public string $refreshToken = '',
    ) {
    }
}
