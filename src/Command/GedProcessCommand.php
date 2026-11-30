<?php

namespace App\Command;

use App\Entity\Document;
use App\Enum\ValidationActionEnum;
use App\Service\Ged\DocumentAi;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\DocumentFiles;
use App\Service\Ged\TextQuality;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Traitement en lot : extraction du texte (OCR) et analyse IA des documents.
 *
 *   php bin/console ged:process                 texte + IA pour les documents qui n'en ont pas
 *   php bin/console ged:process --text-only     seulement l'extraction du texte
 *   php bin/console ged:process --id=12 --force retraiter le document 12
 *   php bin/console ged:process --reextract --limit=1000
 *                                               relire le texte de TOUS les documents avec l'extraction
 *                                               améliorée (OCR si la couche texte est illisible), puis
 *                                               recalculer l'index de la recherche par le sens
 *   php bin/console ged:process --reextract --correct --limit=1000
 *                                               idem, puis correction par l'IA des textes encore mal lus
 *   php bin/console ged:process --correct --limit=1000
 *                                               seulement la correction IA des textes mal lus
 */
#[AsCommand(name: 'ged:process', description: 'Extrait le texte (OCR) et lance l\'analyse IA des documents GED.')]
final class GedProcessCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentFiles $files,
        private readonly DocumentAi $ai,
        private readonly DocumentAiQueue $queue,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('text-only', null, InputOption::VALUE_NONE, 'Extraire seulement le texte, sans IA')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Retraiter même les documents déjà traités')
            ->addOption('correct', null, InputOption::VALUE_NONE, 'Corriger par l\'IA le texte des documents mal lus (scans de mauvaise qualité)')
            ->addOption('reextract', null, InputOption::VALUE_NONE, 'Relire le texte de tous les documents et recalculer l\'index de recherche (sans refaire l\'analyse IA)')
            ->addOption('id', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Traiter uniquement ces documents (id)')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre maximum de documents', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        @set_time_limit(0);
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $textOnly = (bool) $input->getOption('text-only');
        $reextract = (bool) $input->getOption('reextract');
        $correct = (bool) $input->getOption('correct');

        $qb = $this->em->createQueryBuilder()->select('d')->from(Document::class, 'd')->orderBy('d.id', 'ASC');
        if ($ids = array_map('intval', (array) $input->getOption('id'))) {
            $qb->andWhere('d.id IN (:ids)')->setParameter('ids', $ids);
        } elseif ($correct && !$reextract && !$force) {
            $qb->andWhere('d.ocrContent IS NOT NULL AND d.correctedContent IS NULL');
        } elseif (!$force && !$reextract) {
            $qb->andWhere($textOnly ? 'd.ocrContent IS NULL' : 'd.ocrContent IS NULL OR d.aiSummary IS NULL OR d.embedding IS NULL');
        }
        $qb->setMaxResults(max(1, (int) $input->getOption('limit')));

        /** @var Document[] $documents */
        $documents = $qb->getQuery()->getResult();
        if (!$documents) {
            $io->success('Aucun document à traiter.');

            return Command::SUCCESS;
        }

        $io->title(sprintf('%d document(s) à traiter', \count($documents)));
        $errors = 0;

        foreach ($documents as $document) {
            $io->section($document->getNumber().' — '.$document->getTitle());

            if ($correct && !$reextract && !$force) {
                $this->correct($io, $document, $errors);
                continue;
            }

            if ($reextract) {
                $before = trim((string) $document->getOcrContent()) !== '' ? TextQuality::score((string) $document->getOcrContent()) : null;
                $result = $this->files->extractText($document);
                if ($result['text'] === null) {
                    $io->warning('Texte : '.$result['error']);
                } else {
                    $io->writeln(sprintf('  Texte : %d caractères (%s) — lisibilité %s → %d %%',
                        mb_strlen($result['text']), $result['method'],
                        $before === null ? '—' : round($before * 100).' %', round(($result['quality'] ?? 0) * 100)));
                }
                if (!$textOnly && $this->ai->enabled()) {
                    try {
                        $this->ai->embedDocument($document);
                        $io->writeln('  Index de recherche par le sens recalculé.');
                    } catch (\RuntimeException $e) {
                        ++$errors;
                        $io->error('IA : '.$e->getMessage());
                    }
                }
                $this->em->flush();
                if ($correct && !$textOnly) {
                    $this->correct($io, $document, $errors);
                }
                continue;
            }

            if ($force || trim((string) $document->getOcrContent()) === '') {
                $result = $this->files->extractText($document);
                if ($result['text'] === null) {
                    $io->warning('Texte : '.$result['error']);
                } else {
                    $io->writeln(sprintf('  Texte extrait : %d caractères (%s)', mb_strlen($result['text']), $result['method']));
                }
                $this->em->flush();
            }

            if (!$textOnly && ($force || $document->getAiSummary() === null || $document->getEmbedding() === null)) {
                try {
                    $start = microtime(true);
                    $insight = $this->ai->analyze($document);
                    $this->filesLog($document, sprintf('Analyse par %s (confiance %s %%) — traitement automatique', $insight->getModel(), $insight->getConfidence() ?? '?'));
                    $this->em->flush();
                    $io->writeln(sprintf('  IA : type %s, entité %s, confiance %s %% (%.0f s)',
                        $insight->getSuggestedType() ?? '?',
                        $insight->getSuggestedDepartment()?->getName() ?? '?',
                        $insight->getConfidence() ?? '?',
                        microtime(true) - $start));
                } catch (\RuntimeException $e) {
                    ++$errors;
                    $io->error('IA : '.$e->getMessage());
                }
            }
        }

        $errors ? $io->warning(sprintf('Terminé avec %d erreur(s).', $errors)) : $io->success('Traitement terminé.');

        return $errors ? Command::FAILURE : Command::SUCCESS;
    }

    private function correct(SymfonyStyle $io, Document $document, int &$errors): void
    {
        if (!$this->queue->needsCorrection($document)) {
            $io->writeln('  Correction IA : inutile (texte déjà lisible, déjà corrigé, ou IA désactivée).');

            return;
        }

        try {
            $start = microtime(true);
            $stats = $this->queue->runCorrection($document, null);
            $io->writeln(sprintf('  Correction IA : lisibilité %d %% → %d %% (%d passage(s) corrigé(s), %d illisible(s), %.0f s)',
                round($stats['before'] * 100), round($stats['after'] * 100), $stats['corrected'], $stats['illegible'], microtime(true) - $start));
        } catch (\RuntimeException $e) {
            ++$errors;
            $io->error('Correction IA : '.$e->getMessage());
        }
    }

    private function filesLog(Document $document, string $comment): void
    {
        // Le journal exige un utilisateur : en ligne de commande, on utilise l'auteur du document.
        $log = (new \App\Entity\ValidationLog())
            ->setValidator($document->getAuthor())
            ->setAction(ValidationActionEnum::AI)
            ->setComment($comment)
            ->setCreatedAt(new \DateTimeImmutable());
        $document->addValidationLog($log);
        $this->em->persist($log);
    }
}
