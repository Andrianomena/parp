<?php

namespace App\Twig;

use App\Enum\CircuitTypeEnum;
use App\Enum\DocumentStatusEnum;
use App\Enum\MailActionEnum;
use App\Enum\DocumentTypeEnum;
use App\Entity\User;
use App\Service\Ged\DocumentQuery;
use App\Service\Ged\GedConfig;
use App\Service\Ged\GedNotifier;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Filtres et fonctions Twig de la GED.
 */
final class GedExtension extends AbstractExtension
{
    private ?int $unread = null;

    public function __construct(
        private readonly DocumentQuery $query,
        private readonly GedNotifier $notifier,
        private readonly GedConfig $config,
        private readonly Security $security,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('ged_type', [DocumentTypeEnum::class, 'labelOf']),
            new TwigFilter('ged_size', [$this, 'formatSize']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ged_types', static fn (): array => DocumentTypeEnum::choices()),
            new TwigFunction('ged_type_other_suggestions', fn (): array => $this->query->typeOtherSuggestions()),
            new TwigFunction('ged_statuses', static fn (): array => DocumentStatusEnum::cases()),
            new TwigFunction('ged_circuit_types', static fn (): array => CircuitTypeEnum::cases()),
            new TwigFunction('ged_mail_actions', static fn (): array => MailActionEnum::cases()),
            new TwigFunction('ged_departments', fn (): array => $this->query->departments()),
            new TwigFunction('ged_unread_count', [$this, 'unreadCount']),
            new TwigFunction('ged_ai_enabled', fn (): bool => $this->config->aiEnabled()),
        ];
    }

    public function unreadCount(): int
    {
        if ($this->unread === null) {
            $user = $this->security->getUser();
            $this->unread = $user instanceof User ? $this->notifier->unreadCount($user) : 0;
        }

        return $this->unread;
    }

    public function formatSize(?int $bytes): string
    {
        $bytes = (int) $bytes;
        if ($bytes < 1024) {
            return $bytes.' o';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, ',', ' ').' Ko';
        }

        return number_format($bytes / (1024 * 1024), 1, ',', ' ').' Mo';
    }
}
