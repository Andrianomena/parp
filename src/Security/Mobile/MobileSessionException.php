<?php

namespace App\Security\Mobile;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Session mobile inutilisable (jeton inconnu, expiré, révoqué, compte ou zone
 * inactif). Le message est destiné à l'agent ; la réponse HTTP est 401.
 */
final class MobileSessionException extends CustomUserMessageAuthenticationException
{
}
