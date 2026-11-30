<?php

namespace App\Service\Ged;

use App\Entity\Document;
use App\Entity\User;
use App\Entity\ValidationLog;
use App\Enum\ValidationActionEnum;
use App\Message\Ged\AnalyzeDocumentMessage;
use App\Message\Ged\CorrectDocumentTextMessage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * File d'attente des traitements IA / OCR.
 *  - GED_AI_ASYNC=1 (défaut) : le traitement part en arrière-plan (worker Messenger) ;
 *  - GED_AI_ASYNC=0 : traitement immédiat, comme avant (la page attend).
 * L'état « en cours » et la dernière erreur sont gardés dans le cache de Symfony
 * (partagé entre le site et le worker), sans table supplémentaire.
 */
final class DocumentAiQueue
{
    private const PENDING_TTL = 7200;
    private const ERROR_TTL = 86400;

    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly CacheItemPoolInterface $cache,
        private readonly EntityManagerInterface $em,
        private readonly GedConfig $config,
        private readonly DocumentAi $ai,
        private readonly DocumentFiles $files,
    ) {
    }

    public function isAsync(): bool
    {
        return $this->config->aiAsync();
    }

    /**
     * Met le document en file d'attente.
     */
    public function schedule(Document $document, bool $analyze, ?User $requester): void
    {
        if ($document->getId() === null) {
            throw new \LogicException('Le document doit être enregistré avant d\'être mis en file d\'attente.');
        }

        $this->clearError($document);
        $this->save('ged_ai_pending_'.$document->getId(), (new \DateTimeImmutable())->format(\DATE_ATOM), self::PENDING_TTL);
        $this->bus->dispatch(new AnalyzeDocumentMessage($document->getId(), $analyze && $this->config->aiEnabled(), $requester?->getId()));
    }

    /**
     * Traitement complet (utilisé par le worker, et directement si GED_AI_ASYNC=0).
     *
     * @throws \RuntimeException si l'extraction ou l'IA échoue
     */
    public function runNow(Document $document, ?User $requester, bool $analyze = true): void
    {
        if (\PHP_SAPI !== 'cli') {
            @set_time_limit(900); // pages web uniquement : ne jamais limiter le worker
        }

        if (trim((string) $document->getOcrContent()) === '') {
            $result = $this->files->extractText($document);
            $this->em->flush();
            if ($result['text'] === null && $analyze) {
                throw new \RuntimeException('Texte non extrait : '.$result['error']);
            }

            // Scan de mauvaise qualité : correction par l'IA avant l'analyse (worker uniquement, car c'est long)
            if ($this->needsCorrection($document) && \PHP_SAPI === 'cli') {
                try {
                    $stats = $this->ai->correctText($document);
                    $this->em->flush();
                    $this->log($document, $requester ?? $document->getAuthor(), sprintf(
                        'Texte OCR corrigé par l\'IA (lisibilité %d %% → %d %%)', round($stats['before'] * 100), round($stats['after'] * 100)
                    ));
                } catch (\RuntimeException) {
                    // la correction est un plus : son échec n'empêche pas l'analyse
                }
            }
        }

        if ($analyze) {
            $insight = $this->ai->analyze($document);
            $this->log($document, $requester ?? $document->getAuthor(), sprintf(
                'Analyse par %s (confiance %s %%)', $insight->getModel(), $insight->getConfidence() ?? '?'
            ));
        }

        $this->em->flush();
    }

    // ---------------------------------------------------------------- Correction du texte

    /** Le texte est-il assez mauvais pour mériter une correction par l'IA ? */
    public function needsCorrection(Document $document): bool
    {
        $text = (string) $document->getOcrContent();

        return $this->config->aiEnabled() && $this->config->aiCorrect()
            && trim($text) !== '' && $document->getCorrectedContent() === null
            && TextQuality::score($text) < TextQuality::GOOD;
    }

    /**
     * Lance la correction du texte par l'IA (en arrière-plan si GED_AI_ASYNC=1).
     *
     * @return bool true si mise en file d'attente, false si faite immédiatement
     */
    public function scheduleCorrection(Document $document, ?User $requester): bool
    {
        $this->clearError($document);
        if (!$this->isAsync()) {
            if (\PHP_SAPI !== 'cli') {
                @set_time_limit(1800);
            }
            $this->runCorrection($document, $requester);

            return false;
        }

        $this->save('ged_ai_correct_'.$document->getId(), (new \DateTimeImmutable())->format(\DATE_ATOM), self::PENDING_TTL);
        $this->bus->dispatch(new CorrectDocumentTextMessage($document->getId(), $requester?->getId()));

        return true;
    }

    /**
     * @return array{chunks: int, corrected: int, unchanged: int, illegible: int, before: float, after: float}
     */
    public function runCorrection(Document $document, ?User $requester): array
    {
        $stats = $this->ai->correctText($document);
        $this->ai->embedDocument($document); // la recherche par le sens utilise le texte corrigé
        $this->log($document, $requester ?? $document->getAuthor(), sprintf(
            'Texte OCR corrigé par l\'IA (lisibilité %d %% → %d %%, %d passage(s) corrigé(s), %d illisible(s))',
            round($stats['before'] * 100), round($stats['after'] * 100), $stats['corrected'], $stats['illegible']
        ));
        $this->em->flush();

        return $stats;
    }

    public function correctionPendingSince(Document $document): ?\DateTimeImmutable
    {
        $value = $this->read('ged_ai_correct_'.$document->getId());

        return \is_string($value) ? (new \DateTimeImmutable($value)) : null;
    }

    public function clearCorrectionPending(Document $document): void
    {
        $this->cache->deleteItem('ged_ai_correct_'.$document->getId());
    }

    // ---------------------------------------------------------------- État

    public function pendingSince(Document $document): ?\DateTimeImmutable
    {
        $value = $this->read('ged_ai_pending_'.$document->getId());

        return \is_string($value) ? (new \DateTimeImmutable($value)) : null;
    }

    public function clearPending(Document $document): void
    {
        $this->cache->deleteItem('ged_ai_pending_'.$document->getId());
    }

    public function lastError(Document $document): ?string
    {
        $value = $this->read('ged_ai_error_'.$document->getId());

        return \is_string($value) ? $value : null;
    }

    public function setError(Document $document, string $message): void
    {
        $this->save('ged_ai_error_'.$document->getId(), mb_substr($message, 0, 1000), self::ERROR_TTL);
    }

    public function clearError(Document $document): void
    {
        $this->cache->deleteItem('ged_ai_error_'.$document->getId());
    }

    /**
     * Messages en attente dans la file (null si la table n'est pas lisible).
     *
     * @return array{waiting: ?int, failed: ?int}
     */
    public function queueStats(): array
    {
        try {
            $connection = $this->em->getConnection();

            return [
                'waiting' => (int) $connection->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default' AND delivered_at IS NULL"),
                'failed' => (int) $connection->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'"),
            ];
        } catch (\Throwable) {
            return ['waiting' => null, 'failed' => null];
        }
    }

    // ---------------------------------------------------------------- Outils

    private function log(Document $document, ?User $validator, string $comment): void
    {
        if ($validator === null) {
            return; // le journal exige un utilisateur
        }

        $log = (new ValidationLog())
            ->setValidator($validator)
            ->setAction(ValidationActionEnum::AI)
            ->setComment($comment)
            ->setCreatedAt(new \DateTimeImmutable());
        $document->addValidationLog($log);
        $this->em->persist($log);
    }

    private function save(string $key, string $value, int $ttl): void
    {
        $item = $this->cache->getItem($key);
        $item->set($value);
        $item->expiresAfter($ttl);
        $this->cache->save($item);
    }

    private function read(string $key): mixed
    {
        $item = $this->cache->getItem($key);

        return $item->isHit() ? $item->get() : null;
    }
}
