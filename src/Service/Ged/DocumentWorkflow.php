<?php

namespace App\Service\Ged;

use App\Entity\Department;
use App\Entity\Document;
use App\Entity\DocumentShare;
use App\Entity\DocumentStep;
use App\Entity\Employee;
use App\Entity\User;
use App\Entity\ValidationLog;
use App\Enum\CircuitTypeEnum;
use App\Enum\DocumentStatusEnum;
use App\Enum\MailActionEnum;
use App\Enum\StepStatusEnum;
use App\Enum\ValidationActionEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Règles métier du circuit de validation et droits sur les documents.
 *
 * Fonctionnement :
 *  - un document est créé en brouillon (DRAFT) ;
 *  - on lui ajoute des étapes, chacune attribuée à un département (ordre 1, 2, 3...) ;
 *  - "Soumettre" le passe en circuit (IN_CIRCUIT), l'étape 1 devient l'étape en cours ;
 *  - un membre du département de l'étape en cours (ou un admin) valide ou rejette ;
 *  - toutes les étapes validées => VALIDATED ; un rejet => REJECTED ;
 *  - un document rejeté peut être remis en brouillon ; un document validé peut être archivé.
 *
 * Types de circuit :
 *  - rapide   : un seul département ;
 *  - standard : plusieurs départements, l'un après l'autre (aussi quand le type n'est pas précisé) ;
 *  - courrier : étape 1 = Secrétariat Général de la Présidence (SGP), qui choisit :
 *      · signer directement            -> document validé (signé) ;
 *      · pour avis (plusieurs dép.)    -> étape 2 = avis donnés EN PARALLÈLE, étape 3 = retour au SGP pour signature ;
 *      · pour exécution (un dép.)      -> étape 2 = exécution, puis fin du circuit.
 *    Des étapes qui ont le même numéro d'ordre se traitent en parallèle.
 */
final class DocumentWorkflow
{
    public const ROLE_VALIDATION = 'validation';
    public const ROLE_DISPATCH = 'dispatch';
    public const ROLE_OPINION = 'opinion';
    public const ROLE_SIGNATURE = 'signature';
    public const ROLE_EXECUTION = 'execution';

    /** Sens possibles d'un avis. */
    public const OPINIONS = [
        'favorable' => 'Favorable',
        'reserve' => 'Favorable avec réserves',
        'defavorable' => 'Défavorable',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly GedNotifier $notifier,
        private readonly GedConfig $config,
    ) {
    }

    // ---------------------------------------------------------------- Utilisateur

    public function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    public function isAdmin(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    public function userDepartment(): ?Department
    {
        $user = $this->user();

        return $user instanceof Employee ? $user->getDepartment() : null;
    }

    public function isOwner(Document $document): bool
    {
        $user = $this->user();

        return $user !== null && $document->getAuthor() !== null && $document->getAuthor()->getId() === $user->getId();
    }

    // ---------------------------------------------------------------- Étapes

    /**
     * Étapes du groupe en cours (plusieurs étapes = traitement en parallèle).
     *
     * @return DocumentStep[]
     */
    public function currentSteps(Document $document): array
    {
        $order = $document->getStepIndex() + 1;

        return array_values(array_filter($this->sortedSteps($document), static fn (DocumentStep $s) => $s->getStepOrder() === $order));
    }

    /**
     * @return DocumentStep[] étapes du groupe en cours encore en attente
     */
    public function pendingCurrentSteps(Document $document): array
    {
        return array_values(array_filter($this->currentSteps($document), static fn (DocumentStep $s) => $s->getStatus() === StepStatusEnum::PENDING));
    }

    /**
     * Étape en cours : celle du département de l'utilisateur si elle attend, sinon la première en attente du groupe.
     */
    public function currentStep(Document $document): ?DocumentStep
    {
        $steps = $this->currentSteps($document);
        if ($steps === []) {
            return null;
        }

        return $this->myPendingStep($document) ?? ($this->pendingCurrentSteps($document)[0] ?? $steps[0]);
    }

    /**
     * Étape sur laquelle l'utilisateur courant peut agir maintenant (null = aucune).
     */
    public function actionableStep(Document $document): ?DocumentStep
    {
        if ($document->isArchived() || $document->getStatus() !== DocumentStatusEnum::IN_CIRCUIT) {
            return null;
        }

        return $this->myPendingStep($document) ?? ($this->isAdmin() ? ($this->pendingCurrentSteps($document)[0] ?? null) : null);
    }

    private function myPendingStep(Document $document): ?DocumentStep
    {
        $department = $this->userDepartment();
        if ($department === null) {
            return null;
        }
        foreach ($this->pendingCurrentSteps($document) as $step) {
            if ($step->getDepartment()?->getId() === $department->getId()) {
                return $step;
            }
        }

        return null;
    }

    public function maxOrder(Document $document): int
    {
        $max = 0;
        foreach ($document->getSteps() as $step) {
            $max = max($max, $step->getStepOrder());
        }

        return $max;
    }

    public function isMail(Document $document): bool
    {
        return $document->getCircuitType() === CircuitTypeEnum::MAIL;
    }

    public function isFast(Document $document): bool
    {
        return $document->getCircuitType() === CircuitTypeEnum::FAST;
    }

    /**
     * Rôle d'une étape : validation simple, ou (circuit courrier) orientation / avis / signature / exécution.
     */
    public function stepRole(Document $document, DocumentStep $step): string
    {
        if (!$this->isMail($document)) {
            return self::ROLE_VALIDATION;
        }

        return match ($step->getStepOrder()) {
            1 => self::ROLE_DISPATCH,
            2 => $this->maxOrder($document) >= 3 ? self::ROLE_OPINION : self::ROLE_EXECUTION,
            default => self::ROLE_SIGNATURE,
        };
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_DISPATCH => 'Orientation du courrier',
            self::ROLE_OPINION => 'Avis',
            self::ROLE_SIGNATURE => 'Signature',
            self::ROLE_EXECUTION => 'Exécution',
            default => 'Validation',
        };
    }

    /**
     * Département « Secrétariat Général de la Présidence » (abréviation GED_SG_ABBREVIATION, SGP par défaut).
     */
    public function sgDepartment(): ?Department
    {
        return $this->em->getRepository(Department::class)->findOneBy(['abbreviation' => $this->config->sgAbbreviation()]);
    }

    /**
     * Vérifie que le circuit d'un brouillon respecte son type et le met en forme
     * (courrier : une seule étape, le SGP). Retourne un message d'erreur ou null.
     */
    public function prepareCircuit(Document $document): ?string
    {
        if ($this->isFast($document) && $document->getSteps()->count() > 1) {
            return 'Le circuit rapide ne permet qu\'un seul département : retirez des étapes ou choisissez le circuit standard.';
        }

        if (!$this->isMail($document)) {
            return null;
        }

        $sg = $this->sgDepartment();
        if ($sg === null) {
            return sprintf('Circuit courrier impossible : le département « %s » (Secrétariat Général de la Présidence) est introuvable.', $this->config->sgAbbreviation());
        }

        $steps = $this->sortedSteps($document);
        if (\count($steps) === 1 && $steps[0]->getDepartment()?->getId() === $sg->getId()) {
            return null;
        }

        foreach ($steps as $step) {
            $this->detachStep($document, $step);
        }
        $this->addStep($document, $sg, 1);

        return null;
    }

    /**
     * Avis donnés sur le document (circuit courrier).
     *
     * @return ValidationLog[]
     */
    public function opinions(Document $document): array
    {
        $logs = array_values(array_filter(
            $document->getValidationLogs()->toArray(),
            static fn (ValidationLog $l) => $l->getAction() === ValidationActionEnum::OPINION
        ));
        usort($logs, static fn (ValidationLog $a, ValidationLog $b) => $a->getCreatedAt() <=> $b->getCreatedAt());

        return $logs;
    }

    /**
     * @return DocumentStep[] triées par ordre
     */
    public function sortedSteps(Document $document): array
    {
        $steps = $document->getSteps()->toArray();
        usort($steps, static fn (DocumentStep $a, DocumentStep $b) => $a->getStepOrder() <=> $b->getStepOrder());

        return $steps;
    }

    // ---------------------------------------------------------------- Droits

    /**
     * Droit de consulter un document (fiche, fichier, versions, annexes, IA).
     */
    public function canView(Document $document): bool
    {
        if (!$this->config->restrictRead() || $this->isAdmin() || $this->isOwner($document)) {
            return true;
        }

        $department = $this->userDepartment();
        if ($department === null) {
            return false;
        }

        if ($document->getDepartment()?->getId() === $department->getId()) {
            return true;
        }

        foreach ($document->getSteps() as $step) {
            if ($step->getDepartment()?->getId() === $department->getId()) {
                return true;
            }
        }

        return $this->isSharedWith($document, $department);
    }

    // ---------------------------------------------------------------- Partage

    /** Le document a-t-il été partagé avec ce département ? */
    public function isSharedWith(Document $document, ?Department $department): bool
    {
        if ($department === null || $document->getId() === null) {
            return false;
        }

        return $this->em->getRepository(DocumentShare::class)->count(['document' => $document, 'department' => $department]) > 0;
    }

    /** Partagé avec le département de l'utilisateur courant (accès en consultation et commentaire). */
    public function isSharedWithMe(Document $document): bool
    {
        return $this->isSharedWith($document, $this->userDepartment());
    }

    /** Seuls l'auteur et les administrateurs décident du partage. */
    public function canShare(Document $document): bool
    {
        return $this->isOwner($document) || $this->isAdmin();
    }

    /**
     * @return DocumentShare[] départements avec lesquels le document est partagé (par nom)
     */
    public function shares(Document $document): array
    {
        if ($document->getId() === null) {
            return [];
        }
        $shares = $this->em->getRepository(DocumentShare::class)->findBy(['document' => $document]);
        usort($shares, static fn (DocumentShare $a, DocumentShare $b) => strcmp((string) $a->getDepartment()?->getName(), (string) $b->getDepartment()?->getName()));

        return $shares;
    }

    /**
     * Partage le document avec des départements (ceux déjà partagés sont ignorés).
     *
     * @param Department[] $departments
     *
     * @return Department[] départements réellement ajoutés
     */
    public function share(Document $document, array $departments): array
    {
        $already = [];
        foreach ($this->shares($document) as $existing) {
            $already[(int) $existing->getDepartment()?->getId()] = true;
        }

        $added = [];
        foreach ($departments as $department) {
            $id = (int) $department->getId();
            if (isset($already[$id])) {
                continue;
            }
            $already[$id] = true;

            $this->em->persist((new DocumentShare())
                ->setDocument($document)
                ->setDepartment($department)
                ->setSharedBy($this->user())
                ->setCreatedAt(new \DateTimeImmutable()));
            $added[] = $department;

            $this->notifier->notifyDepartment($department, $document, 'shared', sprintf(
                'Document partagé avec votre département : %s — %s', $document->getNumber(), $document->getTitle()));
        }

        if ($added !== []) {
            $this->log($document, ValidationActionEnum::SHARE, null, null,
                'Partagé avec : '.implode(', ', array_map(static fn (Department $d) => $d->getName(), $added)));
        }

        return $added;
    }

    public function unshare(Document $document, DocumentShare $share): void
    {
        $name = $share->getDepartment()?->getName() ?? '';
        $this->em->remove($share);
        $this->log($document, ValidationActionEnum::UNSHARE, null, null, 'Partage retiré : '.$name);
    }

    /**
     * Vrai si les listes doivent être filtrées pour l'utilisateur courant.
     */
    public function mustFilterLists(): bool
    {
        return $this->config->restrictRead() && !$this->isAdmin();
    }

    public function canEdit(Document $document): bool
    {
        return !$document->isArchived()
            && $document->getStatus() === DocumentStatusEnum::DRAFT
            && ($this->isOwner($document) || $this->isAdmin());
    }

    public function canSubmit(Document $document): bool
    {
        $count = $document->getSteps()->count();

        return $this->canEdit($document) && $count > 0 && (($this->isFast($document) || $this->isMail($document)) ? $count === 1 : true);
    }

    /** Ajout / retrait manuel d'étapes (pas pour le circuit courrier, dont le circuit est fixé par le SGP). */
    public function canEditSteps(Document $document): bool
    {
        return $this->canEdit($document) && !$this->isMail($document);
    }

    public function canAddStep(Document $document): bool
    {
        return $this->canEditSteps($document) && !($this->isFast($document) && $document->getSteps()->count() >= 1);
    }

    public function canAct(Document $document): bool
    {
        return $this->actionableStep($document) !== null;
    }

    /** Rôle de l'étape sur laquelle l'utilisateur peut agir (null = aucune). */
    public function actionRole(Document $document): ?string
    {
        $step = $this->actionableStep($document);

        return $step ? $this->stepRole($document, $step) : null;
    }

    /** Rejet possible partout sauf aux étapes d'avis (on y donne un avis défavorable). */
    public function canReject(Document $document): bool
    {
        $role = $this->actionRole($document);

        return $role !== null && $role !== self::ROLE_OPINION;
    }

    public function canReset(Document $document): bool
    {
        return !$document->isArchived()
            && $document->getStatus() === DocumentStatusEnum::REJECTED
            && ($this->isOwner($document) || $this->isAdmin());
    }

    public function canArchive(Document $document): bool
    {
        return !$document->isArchived()
            && $document->getStatus() === DocumentStatusEnum::VALIDATED
            && ($this->isOwner($document) || $this->isAdmin());
    }

    public function canUnarchive(Document $document): bool
    {
        return $document->isArchived() && $this->isAdmin();
    }

    /**
     * Suppression : seulement un brouillon qui n'a JAMAIS été soumis au circuit,
     * pour garantir un historique permanent et non modifiable (cahier des charges §6).
     */
    public function canDelete(Document $document): bool
    {
        if ($document->isArchived() || $document->getStatus() !== DocumentStatusEnum::DRAFT || $this->hasBeenSubmitted($document)) {
            return false;
        }

        return $this->isAdmin() || $this->isOwner($document);
    }

    public function hasBeenSubmitted(Document $document): bool
    {
        foreach ($document->getValidationLogs() as $log) {
            if ($log->getAction() === ValidationActionEnum::SUBMIT) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, bool>
     */
    public function permissions(Document $document): array
    {
        return [
            'edit' => $this->canEdit($document),
            'submit' => $this->canSubmit($document),
            'act' => $this->canAct($document),
            'reject' => $this->canReject($document),
            'editSteps' => $this->canEditSteps($document),
            'addStep' => $this->canAddStep($document),
            'reset' => $this->canReset($document),
            'archive' => $this->canArchive($document),
            'unarchive' => $this->canUnarchive($document),
            'delete' => $this->canDelete($document),
            'comment' => $this->user() !== null,
            'share' => $this->canShare($document),
        ];
    }

    // ---------------------------------------------------------------- Actions

    public function log(Document $document, ValidationActionEnum $action, ?DocumentStep $step = null, ?string $reason = null, ?string $comment = null): void
    {
        $log = (new ValidationLog())
            ->setValidator($this->user())
            ->setAction($action)
            ->setStep($step)
            ->setReason($reason !== null && $reason !== '' ? mb_substr($reason, 0, 255) : null)
            ->setComment($comment !== null && $comment !== '' ? $comment : null)
            ->setCreatedAt(new \DateTimeImmutable());

        $document->addValidationLog($log);
        $this->em->persist($log);
    }

    public function addStep(Document $document, Department $department, ?int $order = null): DocumentStep
    {
        $step = (new DocumentStep())
            ->setDepartment($department)
            ->setStepOrder($order ?? $this->maxOrder($document) + 1)
            ->setStatus(StepStatusEnum::PENDING)
            ->setCreatedAt(new \DateTimeImmutable());

        $document->addStep($step);
        $this->em->persist($step);

        // Circuit rapide : le département concerné est celui qui traite le document.
        if ($this->isFast($document)) {
            $document->setDepartment($department);
        }

        return $step;
    }

    public function removeStep(Document $document, DocumentStep $step): void
    {
        $this->detachStep($document, $step);

        // Renumérotation 1..n
        $order = 1;
        foreach ($this->sortedSteps($document) as $remaining) {
            $remaining->setStepOrder($order++);
        }
    }

    private function detachStep(Document $document, DocumentStep $step): void
    {
        // Les entrées d'historique qui pointent vers cette étape sont conservées, sans lien.
        if ($step->getId() !== null) {
            $this->em->createQuery('UPDATE '.ValidationLog::class.' l SET l.step = NULL WHERE l.step = :step')
                ->setParameter('step', $step)
                ->execute();
            foreach ($document->getValidationLogs() as $log) {
                if ($log->getStep() === $step) {
                    $log->setStep(null);
                }
            }
        }

        $document->getSteps()->removeElement($step);
        $this->em->remove($step);
    }

    public function submit(Document $document, ?\DateTimeImmutable $responseDueAt = null): void
    {
        $document->setResponseDueAt($responseDueAt);

        foreach ($document->getSteps() as $step) {
            $step->setStatus(StepStatusEnum::PENDING);
        }

        $document->setStepIndex(0)
            ->setStatus(DocumentStatusEnum::IN_CIRCUIT)
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->startReminders($document);
        $this->log($document, ValidationActionEnum::SUBMIT, $this->currentSteps($document)[0] ?? null, null,
            $responseDueAt ? 'Réponse souhaitée avant le '.$responseDueAt->format('d/m/Y') : null);
        $this->notifyCurrentGroup($document);
    }

    /**
     * Valide l'étape de l'utilisateur. Selon le rôle : validation, signature (SGP) ou exécution.
     */
    public function validate(Document $document, ?string $comment): void
    {
        $step = $this->actionableStep($document);
        if ($step === null) {
            return;
        }

        $action = match ($this->stepRole($document, $step)) {
            self::ROLE_SIGNATURE, self::ROLE_DISPATCH => ValidationActionEnum::SIGN,
            self::ROLE_EXECUTION => ValidationActionEnum::EXECUTE,
            default => ValidationActionEnum::VALIDATE,
        };
        if ($action === ValidationActionEnum::SIGN) {
            $document->setMailAction(MailActionEnum::SIGN);
        }

        $step->setStatus(StepStatusEnum::VALIDATED);
        $this->log($document, $action, $step, null, $comment);
        $this->advance($document, $step);
    }

    /**
     * Circuit courrier, étape 1 : le SGP choisit la suite.
     *
     * @param string       $decision    'sign' | 'advisory' | 'execution'
     * @param Department[] $departments départements destinataires (avis : un ou plusieurs ; exécution : un seul)
     *
     * @return string|null message d'erreur
     */
    public function dispatch(Document $document, string $decision, array $departments, ?string $comment): ?string
    {
        $step = $this->actionableStep($document);
        if ($step === null || $this->stepRole($document, $step) !== self::ROLE_DISPATCH) {
            return 'Ce courrier n\'est pas à orienter.';
        }

        $unique = [];
        foreach ($departments as $department) {
            $unique[$department->getId()] = $department;
        }
        $departments = array_values($unique);

        if ($decision === MailActionEnum::SIGN->value) {
            $this->validate($document, $comment);

            return null;
        }

        if ($decision === MailActionEnum::ADVISORY->value) {
            if ($departments === []) {
                return 'Choisissez au moins un département à consulter pour avis.';
            }
            $sg = $this->sgDepartment() ?? $step->getDepartment();
            $document->setMailAction(MailActionEnum::ADVISORY);
            $step->setStatus(StepStatusEnum::VALIDATED);
            $this->log($document, ValidationActionEnum::DISPATCH, $step, null, $this->joinComment(
                'Pour avis : '.implode(', ', array_map(static fn (Department $d) => $d->getName(), $departments)), $comment));
            foreach ($departments as $department) {
                $this->addStep($document, $department, 2);
            }
            $this->addStep($document, $sg, 3);
            $this->advance($document, $step);

            return null;
        }

        if ($decision === MailActionEnum::EXECUTION->value) {
            if (\count($departments) !== 1) {
                return 'Choisissez le département chargé de l\'exécution.';
            }
            $document->setMailAction(MailActionEnum::EXECUTION);
            $step->setStatus(StepStatusEnum::VALIDATED);
            $this->log($document, ValidationActionEnum::DISPATCH, $step, null, $this->joinComment('Pour exécution : '.$departments[0]->getName(), $comment));
            $this->addStep($document, $departments[0], 2);
            $this->advance($document, $step);

            return null;
        }

        return 'Choisissez la suite à donner au courrier.';
    }

    /**
     * Circuit courrier : un département consulté donne son avis.
     *
     * @return string|null message d'erreur
     */
    public function giveOpinion(Document $document, string $sense, string $text): ?string
    {
        $step = $this->actionableStep($document);
        if ($step === null || $this->stepRole($document, $step) !== self::ROLE_OPINION) {
            return 'Aucun avis n\'est attendu de votre part sur ce document.';
        }
        if (!isset(self::OPINIONS[$sense])) {
            return 'Choisissez le sens de votre avis.';
        }

        $step->setStatus(StepStatusEnum::VALIDATED);
        $this->log($document, ValidationActionEnum::OPINION, $step, self::OPINIONS[$sense], $text);
        $this->advance($document, $step);

        return null;
    }

    /**
     * Après une étape terminée : attend les autres étapes parallèles, passe au groupe suivant ou termine.
     */
    private function advance(Document $document, DocumentStep $done): void
    {
        $document->setUpdatedAt(new \DateTimeImmutable());
        $role = $this->stepRole($document, $done);
        $department = $done->getDepartment()?->getName() ?? '';

        $waiting = $this->pendingCurrentSteps($document);
        if ($waiting !== []) {
            $total = \count($this->currentSteps($document));
            $this->notifier->notifyUser($document->getAuthor(), $document, 'progress', sprintf(
                '%s : avis de %s reçu (%d/%d).', $document->getNumber(), $department, $total - \count($waiting), $total));

            return;
        }

        $document->setStepIndex($document->getStepIndex() + 1);

        if ($document->getStepIndex() >= $this->maxOrder($document)) {
            $this->finish($document, $done);

            return;
        }

        $next = $this->currentSteps($document);
        if ($next !== [] && $this->stepRole($document, $next[0]) === self::ROLE_SIGNATURE) {
            $document->setMailAction(MailActionEnum::SIGN); // apparaît dans « Documents à signer »
        }
        $this->startReminders($document); // la nouvelle entité recevra ses propres rappels
        $this->notifyCurrentGroup($document);

        $this->notifier->notifyUser($document->getAuthor(), $document, 'progress', match ($role) {
            self::ROLE_DISPATCH => sprintf('%s : orienté par le SGP (%s).', $document->getNumber(), $document->getMailAction()?->label() ?? ''),
            self::ROLE_OPINION => sprintf('%s : tous les avis sont reçus, le document retourne au SGP pour signature.', $document->getNumber()),
            default => sprintf('%s : étape %d (%s) approuvée.', $document->getNumber(), $done->getStepOrder(), $department),
        });
    }

    private function finish(Document $document, DocumentStep $last): void
    {
        $document->setStatus(DocumentStatusEnum::VALIDATED);
        $role = $this->stepRole($document, $last);
        $department = $last->getDepartment()?->getName() ?? '';

        $this->notifier->notifyUser($document->getAuthor(), $document, 'validated', match ($role) {
            self::ROLE_DISPATCH, self::ROLE_SIGNATURE => sprintf('Votre document %s a été signé.', $document->getNumber()),
            self::ROLE_EXECUTION => sprintf('Votre document %s a été exécuté par %s.', $document->getNumber(), $department),
            default => sprintf('Votre document %s a été entièrement approuvé.', $document->getNumber()),
        });

        if ($role === self::ROLE_EXECUTION) {
            $this->notifier->notifyDepartment($this->sgDepartment(), $document, 'validated',
                sprintf('Courrier %s exécuté par %s.', $document->getNumber(), $department));
        }
    }

    /**
     * Prévient chaque département du groupe en cours (message adapté au rôle de l'étape).
     */
    private function notifyCurrentGroup(Document $document): void
    {
        $label = sprintf('%s — %s%s', $document->getNumber(), $document->getTitle(), $this->dueSuffix($document));
        foreach ($this->pendingCurrentSteps($document) as $step) {
            $prefix = match ($this->stepRole($document, $step)) {
                self::ROLE_DISPATCH => 'Courrier à orienter',
                self::ROLE_OPINION => 'Avis demandé',
                self::ROLE_SIGNATURE => 'À signer (avis reçus)',
                self::ROLE_EXECUTION => 'Pour exécution',
                default => 'À traiter',
            };
            $this->notifier->notifyDepartment($step->getDepartment(), $document, 'to_process', $prefix.' : '.$label);
        }
    }

    private function joinComment(string $first, ?string $comment): string
    {
        return $comment !== null && $comment !== '' ? $first."\n".$comment : $first;
    }

    /**
     * Nouvelle étape : la notification « À traiter » annonce déjà l'échéance, donc le rappel du niveau
     * actuel (ex. « dans 2 jours ») est considéré comme envoyé ; les suivants partiront à leur date.
     */
    private function startReminders(Document $document): void
    {
        $days = $document->getDaysUntilDue();
        $document->setReminderStep($document->getStepIndex())
            ->setReminderLevel($days === null ? 0 : GedDeadlineReminder::levelFor($days));
    }

    private function dueSuffix(Document $document): string
    {
        return $document->getResponseDueAt() ? ' (réponse souhaitée avant le '.$document->getResponseDueAt()->format('d/m/Y').')' : '';
    }

    public function reject(Document $document, string $reason, ?string $comment): void
    {
        $step = $this->actionableStep($document);
        $step?->setStatus(StepStatusEnum::REJECTED);

        $document->setStatus(DocumentStatusEnum::REJECTED)
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->log($document, ValidationActionEnum::REJECT, $step, $reason, $comment);
        $this->notifier->notifyUser($document->getAuthor(), $document, 'rejected',
            sprintf('Votre document %s a été rejeté : %s', $document->getNumber(), $reason));
    }

    public function reset(Document $document): void
    {
        // Circuit courrier : on revient à la seule étape SGP (le SGP réorientera le courrier).
        if ($this->isMail($document)) {
            foreach ($this->sortedSteps($document) as $step) {
                if ($step->getStepOrder() > 1) {
                    $this->detachStep($document, $step);
                }
            }
            $document->setMailAction(null);
        }

        foreach ($document->getSteps() as $step) {
            $step->setStatus(StepStatusEnum::PENDING);
        }

        $document->setStepIndex(0)
            ->setStatus(DocumentStatusEnum::DRAFT)
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->log($document, ValidationActionEnum::RESET);
    }

    public function archive(Document $document, ?string $physicalLocation = null, ?string $storageReference = null): void
    {
        if ($physicalLocation !== null) {
            $document->setPhysicalLocation($physicalLocation);
        }
        if ($storageReference !== null) {
            $document->setStorageReference($storageReference);
        }

        $document->setArchived(true)
            ->setArchivedAt(new \DateTimeImmutable())
            ->setUpdatedAt(new \DateTimeImmutable());

        $location = trim(implode(' — ', array_filter([$document->getPhysicalLocation(), $document->getStorageReference()])));
        $this->log($document, ValidationActionEnum::ARCHIVE, null, null, $location !== '' ? 'Emplacement physique : '.$location : null);
    }

    public function unarchive(Document $document): void
    {
        $document->setArchived(false)
            ->setArchivedAt(null)
            ->setUpdatedAt(new \DateTimeImmutable());

        $this->log($document, ValidationActionEnum::UNARCHIVE);
    }

    public function comment(Document $document, string $comment): void
    {
        $this->log($document, ValidationActionEnum::COMMENT, $this->currentStep($document), null, $comment);
        $this->notifier->notifyUser($document->getAuthor(), $document, 'comment',
            sprintf('Nouveau commentaire sur %s : %s', $document->getNumber(), mb_substr($comment, 0, 120)));
    }

    public function delete(Document $document): void
    {
        foreach ($document->getValidationLogs() as $log) {
            $this->em->remove($log);
        }
        foreach ($document->getSteps() as $step) {
            $this->em->remove($step);
        }
        $this->em->remove($document);
    }
}
