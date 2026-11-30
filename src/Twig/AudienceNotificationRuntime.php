<?php

namespace App\Twig;

use App\Entity\Employee;
use App\Repository\AudienceNotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * Compteur de notifications d'audience non lues, affiché sur la cloche de l'en-tête.
 */
final class AudienceNotificationRuntime
{
    private ?int $unread = null;

    public function __construct(
        private readonly AudienceNotificationRepository $notifications,
        private readonly Security $security,
    ) {
    }

    #[AsTwigFunction('audience_unread_count')]
    public function unreadCount(): int
    {
        $user = $this->security->getUser();
        if (!$user instanceof Employee) {
            return 0;
        }

        // Une seule requête par rendu, même si l'en-tête est inclus plusieurs fois.
        return $this->unread ??= $this->notifications->countUnread($user);
    }
}
