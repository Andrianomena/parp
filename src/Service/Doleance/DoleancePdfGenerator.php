<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Twig\Environment;

/**
 * Génère le récapitulatif PDF d'une doléance.
 *
 * Le document est destiné à circuler (transmission hiérarchique, impression) :
 * il ne reprend que les données du dossier. Les notes internes, les commentaires
 * de statut et les noms d'agents n'y figurent jamais.
 */
final readonly class DoleancePdfGenerator
{
    public function __construct(private Environment $twig)
    {
    }

    /**
     * Rend le PDF et le renvoie dans une réponse consultable et imprimable.
     *
     * `inline` laisse le navigateur ouvrir le document : l'utilisateur peut
     * alors l'imprimer ou l'enregistrer depuis la visionneuse.
     */
    public function download(Doleance $doleance): Response
    {
        $response = new Response($this->render($doleance), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
        ]);

        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            sprintf('doleance-%s.pdf', $doleance->getTrackingCode() ?? 'dossier'),
        ));

        return $response;
    }

    private function render(Doleance $doleance): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(
            $this->twig->render('pdf/doleance/recapitulatif.html.twig', [
                'doleance' => $doleance,
                'generated_at' => new \DateTimeImmutable(),
            ]),
            'UTF-8',
        );
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }
}
