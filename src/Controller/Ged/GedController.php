<?php

namespace App\Controller\Ged;

use App\Entity\DocumentVersion;
use App\Entity\GedNotification;
use App\Enum\MailActionEnum;
use App\Service\Ged\DocumentAi;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\DocumentQuery;
use App\Service\Ged\DocumentWorkflow;
use App\Service\Ged\GedConfig;
use App\Service\Ged\GedNotifier;
use App\Service\Ged\GedReport;
use App\Service\Ged\OllamaClient;
use Psr\Cache\CacheItemPoolInterface;
use App\Service\Ged\SmartSearch;
use App\Service\Ged\TextExtractor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/ged', name: 'ged_')]
final class GedController extends AbstractController
{
    public function __construct(
        private readonly DocumentQuery $query,
        private readonly DocumentWorkflow $workflow,
        private readonly GedNotifier $notifier,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        $department = $this->workflow->userDepartment();
        $admin = $this->workflow->isAdmin();

        return $this->render('ged/index.html.twig', [
            'stats' => $this->query->statusCounts(),
            'total' => $this->query->totalCount(),
            'archivedCount' => $this->query->archivedCount(),
            'storage' => $this->query->storageStats(),
            'pendingCount' => $this->query->countPending($department, $admin),
            'toSignCount' => $this->query->countPending($department, $admin, MailActionEnum::SIGN),
            'pending' => $this->query->paginate($this->query->pendingQb($department, $admin), 1)['items'],
            'recent' => $this->query->recent(8),
            'byType' => $this->query->countByType(),
            'byDepartment' => $this->query->countByDepartment(),
            'notifications' => $this->workflow->user() ? \array_slice($this->notifier->latest($this->workflow->user(), 6), 0, 6) : [],
        ]);
    }

    #[Route('/inbox', name: 'inbox', methods: ['GET'])]
    public function inbox(Request $request): Response
    {
        return $this->renderList(
            'Documents à traiter',
            'fa-inbox',
            'Documents dont l\'étape en cours est attribuée à votre département.',
            $this->query->paginate(
                $this->query->pendingQb($this->workflow->userDepartment(), $this->workflow->isAdmin()),
                $request->query->getInt('page', 1)
            ),
            'ged_inbox'
        );
    }

    #[Route('/transmitted', name: 'transmitted', methods: ['GET'])]
    public function transmitted(Request $request): Response
    {
        return $this->renderList(
            'Documents transmis',
            'fa-share-nodes',
            'Vos documents actuellement dans un circuit de validation.',
            $this->query->search(
                ['author' => $this->workflow->user(), 'status' => 'in_circuit'],
                $request->query->getInt('page', 1)
            ),
            'ged_transmitted'
        );
    }

    #[Route('/to-sign', name: 'to_sign', methods: ['GET'])]
    public function toSign(Request $request): Response
    {
        return $this->renderList(
            'Documents à signer',
            'fa-file-signature',
            'Documents « pour signature » en attente à votre étape.',
            $this->query->paginate(
                $this->query->pendingQb($this->workflow->userDepartment(), $this->workflow->isAdmin(), MailActionEnum::SIGN),
                $request->query->getInt('page', 1)
            ),
            'ged_to_sign'
        );
    }

    #[Route('/archives', name: 'archives', methods: ['GET'])]
    public function archives(Request $request): Response
    {
        $filters = $this->query->filtersFromRequest($request);
        $filters['archived'] = '1';

        return $this->render('ged/document/list.html.twig', [
            'title' => 'Archives documentaires',
            'icon' => 'fa-box-archive',
            'subtitle' => 'Documents validés et archivés.',
            'result' => $this->query->search($filters, $request->query->getInt('page', 1)),
            'filters' => array_diff_key($filters, ['archived' => true]),
            'route' => 'ged_archives',
            'showFilters' => true,
            'showArchivedFilter' => false,
        ]);
    }

    #[Route('/classification', name: 'classement', methods: ['GET'])]
    public function classement(): Response
    {
        return $this->render('ged/classement.html.twig', [
            'byType' => $this->query->countByType(),
            'byDepartment' => $this->query->countByDepartment(),
        ]);
    }

    #[Route('/history', name: 'history', methods: ['GET'])]
    public function history(): Response
    {
        return $this->render('ged/history.html.twig', [
            'logs' => $this->query->recentLogs(150),
        ]);
    }

    // ================================================================ Recherche intelligente (IA)

    #[Route('/smart-search', name: 'smart_search', methods: ['GET'])]
    public function smartSearch(Request $request, DocumentAi $ai, SmartSearch $search): Response
    {
        @set_time_limit(300);
        $q = trim((string) $request->query->get('q', ''));
        $data = null;
        $aiSuggestions = null;
        $aiError = null;

        if ($q !== '') {
            $data = $search->search($q);

            if ($request->query->getBoolean('ai_suggest')) {
                try {
                    $aiSuggestions = $search->aiSuggestions($q);
                } catch (\RuntimeException $e) {
                    $aiError = $e->getMessage();
                }
            }
        }

        return $this->render('ged/smart_search.html.twig', [
            'q' => $q,
            'data' => $data,
            'aiSuggestions' => $aiSuggestions,
            'aiError' => $aiError,
            'indexed' => $ai->countIndexed(),
            'total' => $this->query->totalCount(),
        ]);
    }

    // ================================================================ Rapports par période (5.12)

    #[Route('/reports', name: 'reports', methods: ['GET'])]
    public function reports(Request $request, GedReport $report, DocumentAi $ai, CacheItemPoolInterface $cache): Response
    {
        $period = $report->period((string) $request->query->get('type', 'month'), $request->query->get('date'));
        $stats = $report->build($period);

        // Synthèse IA : générée à la demande, puis gardée 24 h (par utilisateur, car les chiffres dépendent de ses droits)
        $cacheKey = sprintf('ged_report_%s_%s_%d', $period['type'], $period['start']->format('Ymd'), $this->workflow->user()?->getId() ?? 0);
        $item = $cache->getItem($cacheKey);
        $synthesis = $item->isHit() ? $item->get() : null;
        $synthesisError = null;

        if ($request->query->getBoolean('ai') && $stats['added'] + $stats['validated'] + $stats['rejected'] > 0) {
            @set_time_limit(900);
            try {
                $synthesis = [
                    'text' => $ai->periodSynthesis($report->summaryForAi($period['label'], $stats, $ai->reportDataBudget())),
                    'at' => (new \DateTimeImmutable())->format('d/m/Y H:i'),
                ];
                $item->set($synthesis);
                $item->expiresAfter(86400);
                $cache->save($item);
            } catch (\RuntimeException $e) {
                $synthesisError = $e->getMessage();
            }
        }

        return $this->render('ged/reports.html.twig', [
            'period' => $period,
            'stats' => $stats,
            'types' => GedReport::TYPES,
            'synthesis' => $synthesis,
            'synthesisError' => $synthesisError,
            'aiEnabled' => $ai->enabled(),
        ]);
    }

    // ================================================================ Notifications

    #[Route('/notifications', name: 'notifications', methods: ['GET'])]
    public function notifications(): Response
    {
        $user = $this->workflow->user();

        return $this->render('ged/notifications.html.twig', [
            'notifications' => $user ? $this->notifier->latest($user, 200) : [],
        ]);
    }

    #[Route('/notifications/{id<\d+>}/open', name: 'notification_open', methods: ['GET'])]
    public function openNotification(int $id): Response
    {
        $notification = $this->em->find(GedNotification::class, $id);
        $user = $this->workflow->user();
        if (!$notification || !$user || $notification->getRecipient()?->getId() !== $user->getId()) {
            throw $this->createNotFoundException('Notification introuvable.');
        }

        $notification->setIsRead(true);
        $this->em->flush();

        return $notification->getDocument()
            ? $this->redirectToRoute('ged_documents_show', ['id' => $notification->getDocument()->getId()])
            : $this->redirectToRoute('ged_notifications');
    }

    #[Route('/notifications/read-all', name: 'notifications_read_all', methods: ['POST'])]
    public function readAllNotifications(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('ged_notifications', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
        if ($user = $this->workflow->user()) {
            $this->notifier->markAllRead($user);
        }
        $this->addFlash('success', 'Toutes les notifications sont marquées comme lues.');

        return $this->redirectToRoute('ged_notifications', [], Response::HTTP_SEE_OTHER);
    }

    // ================================================================ Historique des versions

    #[Route('/versions', name: 'versions', methods: ['GET'])]
    public function versions(): Response
    {
        $versions = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('v', 'd', 'u')
            ->from(DocumentVersion::class, 'v')
            ->innerJoin('v.document', 'd')
            ->leftJoin('v.createdBy', 'u')
            ->orderBy('v.createdAt', 'DESC')
            ->setMaxResults(200))
            ->getQuery()
            ->getResult();

        return $this->render('ged/versions.html.twig', ['versions' => $versions]);
    }

    // ================================================================ État des outils (IA, OCR)

    #[Route('/settings/status', name: 'status', methods: ['GET'])]
    public function status(GedConfig $config, OllamaClient $ollama, TextExtractor $extractor, DocumentAi $ai, DocumentAiQueue $aiQueue): Response
    {
        $ollamaOk = $ollama->isAvailable();
        $models = [];
        try {
            $models = $ollamaOk ? $ollama->installedModels() : [];
        } catch (\RuntimeException) {
        }

        $hasModel = static function (string $wanted) use ($models): bool {
            foreach ($models as $name) {
                if ($name === $wanted || str_starts_with($name, $wanted.':') || ($wanted === explode(':', $name)[0] && !str_contains($wanted, ':'))) {
                    return true;
                }
            }

            return false;
        };

        return $this->render('ged/status.html.twig', [
            'config' => $config,
            'ollamaOk' => $ollamaOk,
            'models' => $models,
            'chatModelOk' => $hasModel($config->aiModel()),
            'embedModelOk' => $hasModel($config->embedModel()),
            'tools' => $extractor->diagnose(),
            'zipOk' => class_exists(\ZipArchive::class),
            'curlOk' => \function_exists('curl_init'),
            'indexed' => $ai->countIndexed(),
            'total' => $this->query->totalCount(),
            'queue' => $aiQueue->queueStats(),
        ]);
    }

    /**
     * @param array{items: iterable, total: int, page: int, pages: int} $result
     */
    private function renderList(string $title, string $icon, string $subtitle, array $result, string $route): Response
    {
        return $this->render('ged/document/list.html.twig', [
            'title' => $title,
            'icon' => $icon,
            'subtitle' => $subtitle,
            'result' => $result,
            'filters' => [],
            'route' => $route,
            'showFilters' => false,
            'showArchivedFilter' => false,
        ]);
    }
}
