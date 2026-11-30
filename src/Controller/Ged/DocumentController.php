<?php

namespace App\Controller\Ged;

use App\Entity\Department;
use App\Entity\Document;
use App\Entity\DocumentShare;
use App\Entity\DocumentStep;
use App\Enum\CircuitTypeEnum;
use App\Enum\DocumentStatusEnum;
use App\Enum\MailActionEnum;
use App\Enum\ValidationActionEnum;
use App\Enum\DocumentTypeEnum;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\DocumentFiles;
use App\Service\Ged\GedConfig;
use App\Service\Ged\DocumentFileStorage;
use App\Service\Ged\DocumentNumberGenerator;
use App\Service\Ged\DocumentPageData;
use App\Service\Ged\DocumentQuery;
use App\Service\Ged\DocumentWorkflow;
use App\Service\Ged\XlsxWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ged/documents', name: 'ged_documents_')]
#[IsGranted('ROLE_USER')]
final class DocumentController extends AbstractController
{
    private const FORM_TOKEN = 'ged_document_form';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentWorkflow $workflow,
        private readonly DocumentQuery $query,
        private readonly DocumentFileStorage $storage,
        private readonly DocumentFiles $files,
        private readonly DocumentPageData $pageData,
        private readonly DocumentAiQueue $aiQueue,
        private readonly GedConfig $config,
    ) {
    }

    // ================================================================ Listes

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderSearch($request, 'Tous les documents', 'fa-folder-open', 'ged_documents_index');
    }

    #[Route('/search', name: 'search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        return $this->renderSearch($request, 'Recherche documentaire', 'fa-magnifying-glass', 'ged_documents_search');
    }

    // ================================================================ Partages

    /** Interface « Partagés avec moi » : documents partagés avec mon département. */
    #[Route('/shared', name: 'shared', methods: ['GET'])]
    public function shared(Request $request): Response
    {
        return $this->renderShares($request, 'with');
    }

    /** Interface « Partagés par moi » : documents que j'ai partagés avec d'autres départements. */
    #[Route('/shared-by-me', name: 'shared_by_me', methods: ['GET'])]
    public function sharedByMe(Request $request): Response
    {
        return $this->renderShares($request, 'by');
    }

    private function renderShares(Request $request, string $mode): Response
    {
        $q = trim((string) $request->query->get('q', ''));

        return $this->render('ged/shares.html.twig', [
            'mode' => $mode,
            'search' => $q, // (« q » est déjà utilisé par la recherche du header commun)
            'department' => $this->workflow->userDepartment(),
            'result' => $this->query->shareRows($mode, $this->workflow->user(), $this->workflow->userDepartment(), $q, $request->query->getInt('page', 1)),
            'route' => $mode === 'by' ? 'ged_documents_shared_by_me' : 'ged_documents_shared',
            'filters' => $q !== '' ? ['q' => $q] : [],
        ]);
    }

    private function renderSearch(Request $request, string $title, string $icon, string $route): Response
    {
        $filters = $this->query->filtersFromRequest($request);

        return $this->render('ged/document/list.html.twig', [
            'title' => $title,
            'icon' => $icon,
            'subtitle' => 'Recherche par titre, numéro, objet, mots-clés ou description.',
            'result' => $this->query->search($filters, $request->query->getInt('page', 1)),
            'filters' => $filters,
            'route' => $route,
            'showFilters' => true,
            'showArchivedFilter' => true,
        ]);
    }

    // ================================================================ Création / modification

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, DocumentNumberGenerator $numbers): Response
    {
        $document = new Document();
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::FORM_TOKEN, (string) $request->request->get('_token'))) {
                $errors['_form'] = 'Le formulaire a expiré, veuillez réessayer.';
            }

            $this->hydrate($document, $request, $errors);
            if ($this->workflow->isMail($document) && $this->workflow->sgDepartment() === null) {
                $errors['circuit_type'] = sprintf('Le département « %s » (Secrétariat Général de la Présidence) est introuvable.', $this->config->sgAbbreviation());
            }

            $file = $request->files->get('file');
            if ($fileError = $this->storage->validate($file)) {
                $errors['file'] = $fileError;
            }

            if (!$errors) {
                $stored = $this->storage->store($file);
                $now = new \DateTimeImmutable();

                $document
                    ->setNumber($numbers->next())
                    ->setFilePath($stored['path'])
                    ->setFileSize($stored['size'])
                    ->setIsImage($stored['isImage'])
                    ->setAuthor($this->workflow->user())
                    ->setStatus(DocumentStatusEnum::DRAFT)
                    ->setStepIndex(0)
                    ->setCreatedAt($now);

                $this->em->persist($document);

                // Circuit courrier : étape 1 = SGP. Sinon, étape initiale optionnelle choisie dans le formulaire.
                if ($this->workflow->isMail($document)) {
                    $this->workflow->prepareCircuit($document);
                } elseif ($firstDepartment = $this->findDepartment($this->intField($request, 'first_step'))) {
                    $this->workflow->addStep($document, $firstDepartment);
                }

                $this->workflow->log($document, ValidationActionEnum::CREATE);
                $this->em->flush();

                // Annexes éventuelles
                $annexes = $this->files->addAttachments($document, $this->uploadedList($request, 'attachments'));
                foreach ($annexes['errors'] as $annexError) {
                    $this->addFlash('error', 'Annexe refusée — '.$annexError);
                }

                // Lecture du texte (PDF, scan, Word...) et analyse IA
                if ($this->aiQueue->isAsync()) {
                    $autoAi = $this->config->aiAuto() && $this->config->aiEnabled();
                    $this->aiQueue->schedule($document, $autoAi, $this->workflow->user());
                    $this->addFlash('success', $autoAi
                        ? 'Lecture du texte et analyse IA lancées en arrière-plan : vous serez notifié à la fin.'
                        : 'Lecture du texte lancée en arrière-plan.');
                } else {
                    $extraction = $this->files->extractText($document);
                    $this->em->flush();
                    if ($extraction['text'] === null) {
                        $this->addFlash('warning', 'Texte non extrait : '.$extraction['error']);
                    }
                }

                $this->addFlash('success', $this->workflow->isMail($document)
                    ? sprintf('Document %s enregistré. Soumettez-le : il sera adressé au Secrétariat Général de la Présidence.', $document->getNumber())
                    : sprintf('Document %s enregistré. Définissez son circuit puis soumettez-le.', $document->getNumber()));

                return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('ged/document/new.html.twig', [
            'doc' => $document,
            'errors' => $errors,
        ], new Response(null, $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Document $document, Request $request): Response
    {
        if (!$this->workflow->canEdit($document)) {
            $this->addFlash('error', 'Seuls les brouillons peuvent être modifiés, par leur auteur ou un administrateur.');

            return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
        }

        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::FORM_TOKEN, (string) $request->request->get('_token'))) {
                $errors['_form'] = 'Le formulaire a expiré, veuillez réessayer.';
            }

            $this->hydrate($document, $request, $errors);

            $file = $request->files->get('file');
            $replaceFile = $file !== null;
            if ($replaceFile && ($fileError = $this->storage->validate($file))) {
                $errors['file'] = $fileError;
            }
            if (!$errors && ($circuitError = $this->workflow->prepareCircuit($document))) {
                $errors['circuit_type'] = $circuitError;
            }

            if (!$errors) {
                $document->setUpdatedAt(new \DateTimeImmutable());
                $this->workflow->log($document, ValidationActionEnum::UPDATE);
                $this->em->flush();

                if ($replaceFile) {
                    $extraction = $this->files->replaceFile($document, $file, $this->text($request, 'version_comment'));
                    $this->em->flush();
                    if ($extraction['text'] === null) {
                        $this->addFlash('warning', 'Texte non extrait : '.$extraction['error']);
                    }
                    $this->scheduleAutoAnalysis($document);
                }

                $this->addFlash('success', 'Document mis à jour.');

                return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
            }

            // En cas d'erreur, rien n'est enregistré (aucun flush) : le formulaire est réaffiché.
        }

        return $this->render('ged/document/edit.html.twig', [
            'doc' => $document,
            'errors' => $errors,
        ], new Response(null, $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    // ================================================================ Consultation

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(Document $document): Response
    {
        return $this->render('ged/document/show.html.twig', $this->pageData->build($document));
    }

    #[Route('/{id<\d+>}/print', name: 'print', methods: ['GET'])]
    public function printView(Document $document): Response
    {
        return $this->render('ged/document/print.html.twig', $this->pageData->build($document));
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    public function export(Request $request, XlsxWriter $xlsx): Response
    {
        $filters = $this->query->filtersFromRequest($request);
        $qb = $this->query->applyFilters($this->query->base(), $filters)->setMaxResults(5000);

        $rows = [];
        foreach ($qb->getQuery()->getResult() as $doc) {
            /** @var Document $doc */
            $rows[] = [
                $doc->getNumber(),
                (string) $doc->getReference(),
                $doc->getDocumentDate()?->format('d/m/Y') ?? '',
                $doc->getTitle(),
                $doc->getTypeLabel(),
                $doc->getDepartment()?->getName() ?? '',
                $doc->getStatus()->label(),
                $doc->getMailAction()?->label() ?? '',
                $doc->isArchived() ? 'Oui' : 'Non',
                $doc->getAuthor()?->getEmail() ?? '',
                $doc->getCreatedAt()?->format('d/m/Y H:i') ?? '',
                $doc->getUpdatedAt()?->format('d/m/Y H:i') ?? '',
                (string) $doc->getSubject(),
                (string) $doc->getKeywords(),
                (string) $doc->getAiSummary(),
                (string) $doc->getPhysicalLocation(),
                (string) $doc->getStorageReference(),
            ];
        }

        $path = $xlsx->write(
            ['N°', 'Référence', 'Date du document', 'Titre', 'Type', 'Entité', 'Statut', 'Destination', 'Archivé', 'Auteur', 'Créé le', 'Modifié le', 'Objet', 'Mots-clés', 'Résumé IA', 'Emplacement physique', 'Référence de classement'],
            $rows
        );

        $extension = $xlsx->available() ? 'xlsx' : 'csv';
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $extension === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, sprintf('documents-ged-%s.%s', date('Y-m-d'), $extension));
        $response->deleteFileAfterSend(true);

        return $response;
    }

    #[Route('/{id<\d+>}/file', name: 'file', methods: ['GET'])]
    public function serveFile(Document $document, Request $request): Response
    {
        if (!$this->storage->exists($document->getFilePath())) {
            throw $this->createNotFoundException('Le fichier de ce document est introuvable sur le serveur.');
        }

        $path = $this->storage->absolutePath($document->getFilePath());
        $ext = strtolower(pathinfo($path, \PATHINFO_EXTENSION));

        $download = $request->query->getBoolean('download');
        if ($download) {
            $this->workflow->log($document, ValidationActionEnum::DOWNLOAD, null, null, sprintf('Fichier principal (v%d)', $this->files->currentVersionNumber($document)));
            $this->em->flush();
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $this->storage->mimeType($document->getFilePath()));
        $response->setContentDisposition(
            $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            $document->getNumber().'.'.$ext
        );

        return $response;
    }

    // ================================================================ Circuit

    #[Route('/{id<\d+>}/steps/add', name: 'step_add', methods: ['POST'])]
    public function addStep(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canAddStep($document));

        $department = $this->findDepartment($this->intField($request, 'department'));
        if (!$department) {
            $this->addFlash('error', 'Veuillez choisir un département.');
        } else {
            $this->workflow->addStep($document, $department);
            $this->em->flush();
            $this->addFlash('success', sprintf('Étape « %s » ajoutée au circuit.', $department->getName()));
        }

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/steps/{stepId<\d+>}/remove', name: 'step_remove', methods: ['POST'])]
    public function removeStep(Document $document, int $stepId, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canEditSteps($document));

        $step = $this->em->find(DocumentStep::class, $stepId);
        if (!$step || $step->getDocument()?->getId() !== $document->getId()) {
            throw $this->createNotFoundException('Étape introuvable.');
        }

        $this->workflow->removeStep($document, $step);
        $this->em->flush();
        $this->addFlash('success', 'Étape retirée du circuit.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/submit', name: 'submit', methods: ['POST'])]
    public function submit(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canSubmit($document));

        $due = null;
        $raw = trim((string) $request->request->get('response_due_at', ''));
        if ($raw !== '') {
            $due = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw) ?: null;
            if ($due === null || $due < new \DateTimeImmutable('today')) {
                $this->addFlash('error', 'La date de réponse souhaitée doit être aujourd\'hui ou plus tard.');

                return $this->back($document);
            }
        }

        $this->workflow->submit($document, $due);
        $this->em->flush();
        $this->addFlash('success', $due
            ? sprintf('Document soumis. Réponse souhaitée avant le %s : l\'entité concernée sera prévenue avant l\'échéance.', $due->format('d/m/Y'))
            : 'Document soumis au circuit de validation.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/validate', name: 'validate', methods: ['POST'])]
    public function validate(Document $document, Request $request): Response
    {
        $role = $this->workflow->actionRole($document);
        $this->guard($request, $document, \in_array($role, [DocumentWorkflow::ROLE_VALIDATION, DocumentWorkflow::ROLE_SIGNATURE, DocumentWorkflow::ROLE_EXECUTION], true));

        $this->workflow->validate($document, $this->text($request, 'comment'));
        $this->em->flush();

        $this->addFlash('success', match (true) {
            $role === DocumentWorkflow::ROLE_SIGNATURE => 'Document signé : le circuit est terminé.',
            $role === DocumentWorkflow::ROLE_EXECUTION => 'Exécution enregistrée : le circuit est terminé, le SGP et l\'auteur sont prévenus.',
            $document->getStatus() === DocumentStatusEnum::VALIDATED => 'Dernière étape approuvée : le document est entièrement approuvé.',
            default => 'Étape approuvée. Le document passe à l\'étape suivante.',
        });

        return $this->back($document);
    }

    /**
     * Circuit courrier : le Secrétariat Général de la Présidence oriente le courrier.
     */
    #[Route('/{id<\d+>}/dispatch', name: 'dispatch', methods: ['POST'])]
    public function dispatch(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->actionRole($document) === DocumentWorkflow::ROLE_DISPATCH);

        $decision = (string) $request->request->get('decision', '');
        $ids = match ($decision) {
            MailActionEnum::ADVISORY->value => $request->request->all('advisory_departments'),
            MailActionEnum::EXECUTION->value => [$request->request->get('execution_department')],
            default => [],
        };
        $departments = [];
        foreach ($ids as $id) {
            if (\is_scalar($id) && ctype_digit((string) $id) && ($department = $this->findDepartment((int) $id))) {
                $departments[] = $department;
            }
        }

        if ($error = $this->workflow->dispatch($document, $decision, $departments, $this->text($request, 'comment'))) {
            $this->addFlash('error', $error);

            return $this->back($document);
        }

        $this->em->flush();
        $this->addFlash('success', match ($decision) {
            MailActionEnum::SIGN->value => 'Courrier signé : le circuit est terminé.',
            MailActionEnum::ADVISORY->value => sprintf('Courrier envoyé pour avis à %d département(s). Il vous reviendra pour signature quand tous auront répondu.', \count($departments)),
            default => 'Courrier envoyé pour exécution.',
        });

        return $this->back($document);
    }

    /**
     * Circuit courrier : un département consulté donne son avis.
     */
    #[Route('/{id<\d+>}/opinion', name: 'opinion', methods: ['POST'])]
    public function opinion(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->actionRole($document) === DocumentWorkflow::ROLE_OPINION);

        $text = $this->text($request, 'opinion');
        if ($text === null) {
            $this->addFlash('error', 'Rédigez votre avis avant de l\'envoyer.');

            return $this->back($document);
        }

        if ($error = $this->workflow->giveOpinion($document, (string) $request->request->get('sense', ''), $text)) {
            $this->addFlash('error', $error);

            return $this->back($document);
        }

        $this->em->flush();
        $this->addFlash('success', $document->getStepIndex() > 1
            ? 'Avis envoyé. Tous les avis sont reçus : le document retourne au SGP pour signature.'
            : 'Avis envoyé. Le SGP signera quand tous les départements consultés auront répondu.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/reject', name: 'reject', methods: ['POST'])]
    public function reject(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canReject($document));

        $reason = $this->text($request, 'reason');
        if ($reason === null) {
            $this->addFlash('error', 'Le motif du rejet est obligatoire.');

            return $this->back($document);
        }

        $this->workflow->reject($document, $reason, $this->text($request, 'comment'));
        $this->em->flush();
        $this->addFlash('success', 'Document rejeté. L\'auteur pourra le corriger et le soumettre à nouveau.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/reset', name: 'reset', methods: ['POST'])]
    public function reset(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canReset($document));

        $this->workflow->reset($document);
        $this->em->flush();
        $this->addFlash('success', 'Document remis en brouillon : vous pouvez le modifier et le soumettre à nouveau.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/archive', name: 'archive', methods: ['POST'])]
    public function archive(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canArchive($document));

        $errors = [];
        $location = $this->limited($request, 'physical_location', 255, 'L\'emplacement physique', $errors);
        $reference = $this->limited($request, 'storage_reference', 150, 'La référence de classement', $errors);
        if ($errors) {
            $this->addFlash('error', implode(' ', $errors));

            return $this->back($document);
        }

        $this->workflow->archive($document, $location, $reference);
        $this->em->flush();
        $this->addFlash('success', 'Document archivé.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/unarchive', name: 'unarchive', methods: ['POST'])]
    public function unarchive(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canUnarchive($document));

        $this->workflow->unarchive($document);
        $this->em->flush();
        $this->addFlash('success', 'Document sorti des archives.');

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/comment', name: 'comment', methods: ['POST'])]
    public function comment(Document $document, Request $request): Response
    {
        $this->guard($request, $document, true);

        $comment = $this->text($request, 'comment');
        if ($comment === null) {
            $this->addFlash('error', 'Le commentaire est vide.');
        } else {
            $this->workflow->comment($document, $comment);
            $this->em->flush();
            $this->addFlash('success', 'Commentaire ajouté.');
        }

        return $this->back($document);
    }

    // ================================================================ Partage

    /**
     * Partage le document avec un ou plusieurs départements (auteur ou administrateur).
     */
    #[Route('/{id<\d+>}/share', name: 'share', methods: ['POST'])]
    public function share(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canShare($document));

        $departments = [];
        foreach ($request->request->all('departments') as $id) {
            if (\is_scalar($id) && ctype_digit((string) $id) && ($department = $this->findDepartment((int) $id))) {
                $departments[] = $department;
            }
        }
        if ($departments === []) {
            $this->addFlash('error', 'Choisissez au moins un département.');

            return $this->back($document);
        }

        $added = $this->workflow->share($document, $departments);
        $this->em->flush();
        $this->addFlash('success', $added === []
            ? 'Le document était déjà partagé avec ces départements.'
            : sprintf('Document partagé avec : %s. Leurs agents peuvent le consulter et le commenter.', implode(', ', array_map(static fn (Department $d) => $d->getName(), $added))));

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/shares/{shareId<\d+>}/remove', name: 'unshare', methods: ['POST'])]
    public function unshare(Document $document, int $shareId, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canShare($document));

        $share = $this->em->find(DocumentShare::class, $shareId);
        if (!$share || $share->getDocument()?->getId() !== $document->getId()) {
            throw $this->createNotFoundException('Partage introuvable.');
        }

        $this->workflow->unshare($document, $share);
        $this->em->flush();
        $this->addFlash('success', sprintf('Partage retiré : %s n\'a plus accès au document (sauf s\'il intervient dans son circuit).', $share->getDepartment()?->getName() ?? 'le département'));

        return $this->back($document);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canDelete($document));

        $number = $document->getNumber();
        $paths = $this->files->allFilePaths($document);

        $this->workflow->delete($document);
        $this->em->flush();
        foreach ($paths as $path) {
            $this->storage->delete($path);
        }

        $this->addFlash('success', sprintf('Document %s supprimé.', $number));

        return $this->redirectToRoute('ged_documents_index', [], Response::HTTP_SEE_OTHER);
    }

    // ================================================================ Outils

    /**
     * Copie les champs du formulaire dans le document et remplit $errors.
     *
     * @param array<string, string> $errors
     */
    private function hydrate(Document $document, Request $request, array &$errors): void
    {
        $title = $this->text($request, 'title') ?? '';
        if ($title === '') {
            $errors['title'] = 'Le titre est obligatoire.';
        } elseif (mb_strlen($title) > 255) {
            $errors['title'] = 'Le titre ne doit pas dépasser 255 caractères.';
        }
        $document->setTitle(mb_substr($title, 0, 255));

        $type = (string) $request->request->get('type', '');
        if (!DocumentTypeEnum::isValid($type)) {
            $errors['type'] = 'Veuillez choisir un type de document.';
        } else {
            $document->setType($type);
        }

        // « Autre » : le type doit être précisé (on reprend l'orthographe d'un type déjà saisi)
        $typeOther = $this->text($request, 'type_other');
        if ($type === DocumentTypeEnum::OTHER->value) {
            if ($typeOther === null) {
                $errors['type_other'] = 'Précisez le type de document.';
            } elseif (mb_strlen($typeOther) > 100) {
                $errors['type_other'] = 'Le type précisé ne doit pas dépasser 100 caractères.';
            } else {
                $document->setTypeOther($this->query->canonicalTypeOther($typeOther));
            }
        } else {
            $document->setTypeOther(null);
        }

        $document->setCircuitType(CircuitTypeEnum::tryFrom((string) $request->request->get('circuit_type', '')));
        $document->setDepartment(match ($document->getCircuitType()) {
            // Courrier : il concerne le Secrétariat Général de la Présidence (champ masqué).
            CircuitTypeEnum::MAIL => $this->workflow->sgDepartment(),
            // Rapide : le département concerné est celui qui traite le document (champ masqué).
            CircuitTypeEnum::FAST => $this->findDepartment($this->intField($request, 'first_step'))
                ?? ($this->workflow->sortedSteps($document)[0] ?? null)?->getDepartment(),
            default => $this->findDepartment($this->intField($request, 'department')),
        });
        // Circuit courrier : la destination (signature / avis / exécution) est décidée par le SGP.
        $document->setMailAction($document->getCircuitType() === CircuitTypeEnum::MAIL
            ? null
            : MailActionEnum::tryFrom((string) $request->request->get('mail_action', '')));

        $document->setReference($this->limited($request, 'reference', 100, 'La référence', $errors));
        $documentDate = trim((string) $request->request->get('document_date', ''));
        if ($documentDate === '') {
            $document->setDocumentDate(null);
        } elseif ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $documentDate)) {
            $document->setDocumentDate($date);
        } else {
            $errors['document_date'] = 'La date du document n\'est pas valide.';
        }
        $document->setSubject($this->text($request, 'subject'));
        $document->setDescription($this->text($request, 'description'));
        $document->setKeywords($this->limited($request, 'keywords', 255, 'Les mots-clés', $errors));
        $document->setPhysicalLocation($this->limited($request, 'physical_location', 255, 'L\'emplacement physique', $errors));
        $document->setStorageReference($this->limited($request, 'storage_reference', 150, 'La référence de classement', $errors));
    }

    /**
     * @param array<string, string> $errors
     */
    private function limited(Request $request, string $field, int $max, string $label, array &$errors): ?string
    {
        $value = $this->text($request, $field);
        if ($value !== null && mb_strlen($value) > $max) {
            $errors[$field] = sprintf('%s ne doit pas dépasser %d caractères.', $label, $max);

            return mb_substr($value, 0, $max);
        }

        return $value;
    }

    private function text(Request $request, string $field): ?string
    {
        $value = $request->request->get($field);
        if (!\is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @return \Symfony\Component\HttpFoundation\File\UploadedFile[]
     */
    private function uploadedList(Request $request, string $field): array
    {
        $files = $request->files->get($field);
        if ($files === null) {
            return [];
        }

        return array_values(array_filter(\is_array($files) ? $files : [$files]));
    }

    /**
     * Relance l'analyse IA en arrière-plan après un changement de fichier (si activé).
     */
    private function scheduleAutoAnalysis(Document $document): void
    {
        if ($this->aiQueue->isAsync() && $this->config->aiAuto() && $this->config->aiEnabled()) {
            $this->aiQueue->schedule($document, true, $this->workflow->user());
        }
    }

    /**
     * Lit un champ numérique facultatif : vide ou invalide => 0 (au lieu d'une erreur 400).
     */
    private function intField(Request $request, string $field): int
    {
        $value = $request->request->all()[$field] ?? null;

        return \is_scalar($value) && ctype_digit(trim((string) $value)) ? (int) trim((string) $value) : 0;
    }

    private function findDepartment(int $id): ?Department
    {
        return $id > 0 ? $this->em->find(Department::class, $id) : null;
    }

    private function guard(Request $request, Document $document, bool $allowed): void
    {
        if (!$this->isCsrfTokenValid('ged'.$document->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide. Rechargez la page et réessayez.');
        }
        if (!$allowed) {
            throw $this->createAccessDeniedException('Vous n\'avez pas le droit d\'effectuer cette action sur ce document.');
        }
    }

    private function back(Document $document): Response
    {
        return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
    }
}
