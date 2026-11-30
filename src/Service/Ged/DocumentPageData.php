<?php

namespace App\Service\Ged;

use App\Entity\Document;

/**
 * Prépare toutes les données de la fiche document (utilisée par plusieurs contrôleurs).
 */
final class DocumentPageData
{
    public function __construct(
        private readonly DocumentWorkflow $workflow,
        private readonly DocumentQuery $query,
        private readonly DocumentFileStorage $storage,
        private readonly DocumentFiles $files,
        private readonly DocumentAi $ai,
        private readonly DocumentAiQueue $aiQueue,
    ) {
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    public function build(Document $document, array $extra = []): array
    {
        $can = $this->workflow->permissions($document);
        $can['attach'] = $this->canAttach($document);
        $can['ai'] = $this->ai->enabled();
        $can['removeAttachment'] = !$document->isArchived() && ($this->workflow->isOwner($document) || $this->workflow->isAdmin());

        $steps = $this->workflow->sortedSteps($document);
        $stepRoles = [];
        foreach ($steps as $step) {
            $stepRoles[(int) $step->getId()] = DocumentWorkflow::roleLabel($this->workflow->stepRole($document, $step));
        }
        $currentOrder = $document->getStepIndex() + 1;

        return $extra + [
            'doc' => $document,
            'steps' => $steps,
            'stepRoles' => $stepRoles,
            'currentOrder' => $currentOrder,
            'groupSizes' => array_count_values(array_map(static fn ($s) => $s->getStepOrder(), $steps)),
            'currentStep' => $this->workflow->currentStep($document),
            'waitingSteps' => $this->workflow->pendingCurrentSteps($document),
            'actionStep' => $this->workflow->actionableStep($document),
            'actionRole' => $this->workflow->actionRole($document),
            'opinions' => $this->workflow->opinions($document),
            'opinionChoices' => DocumentWorkflow::OPINIONS,
            'isMail' => $this->workflow->isMail($document),
            'isFast' => $this->workflow->isFast($document),
            'shares' => $can['share'] ? $this->workflow->shares($document) : [],
            'sharedWithMe' => !$can['share'] && $this->workflow->isSharedWithMe($document),
            'logs' => $this->query->logsFor($document),
            'can' => $can,
            'ext' => strtolower(pathinfo((string) $document->getFilePath(), \PATHINFO_EXTENSION)),
            'fileExists' => $this->storage->exists($document->getFilePath()),
            'versions' => $this->files->versions($document),
            'currentVersion' => $this->files->currentVersionNumber($document),
            'attachments' => $this->files->attachments($document),
            'insight' => $this->ai->insightFor($document),
            'aiPending' => $this->aiQueue->pendingSince($document),
            'aiLastError' => $this->aiQueue->lastError($document),
            'aiAsync' => $this->aiQueue->isAsync(),
            'textQuality' => trim((string) $document->getOcrContent()) !== '' ? TextQuality::score((string) $document->getOcrContent()) : null,
            'correctedQuality' => trim((string) $document->getCorrectedContent()) !== '' ? TextQuality::score((string) $document->getCorrectedContent()) : null,
            'correctionPending' => $this->aiQueue->correctionPendingSince($document),
            'similar' => array_values(array_filter(
                $this->ai->similarTo($document),
                fn (array $r) => $this->workflow->canView($r['document'])
            )),
            'aiQuestion' => null,
            'aiAnswer' => null,
            'aiAnswerInfo' => null,
            'aiError' => null,
        ];
    }

    /**
     * Annexes : auteur, admin, ou validateur de l'étape en cours, tant que le document n'est pas archivé.
     */
    public function canAttach(Document $document): bool
    {
        return !$document->isArchived()
            && ($this->workflow->isOwner($document) || $this->workflow->isAdmin() || $this->workflow->canAct($document));
    }
}
