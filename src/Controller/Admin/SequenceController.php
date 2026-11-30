<?php

namespace App\Controller\Admin;

use App\Entity\Sequence;
use App\Form\Admin\SequenceType;
use App\Service\Admin\AdminRuleException;
use App\Service\Admin\SequenceAdministration;
use App\Service\Sequence\SequenceGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Séquences de numérotation : numéro de série des employés et numéro physique
 * des badges. Consultation, format et compteur ; pas de création.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/sequences', name: 'admin_sequences_')]
final class SequenceController extends AbstractController
{
    public function __construct(private readonly SequenceAdministration $administration)
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(SequenceGenerator $generator): Response
    {
        return $this->render('admin/sequence/index.html.twig', [
            'sequences' => $generator->all(),
            'definitions' => SequenceGenerator::DEFINITIONS,
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Sequence $sequence, Request $request): Response
    {
        if (!SequenceGenerator::isManaged($sequence->getName())) {
            throw $this->createNotFoundException('Cette séquence n’est pas utilisée par l’application.');
        }
        $definition = SequenceGenerator::DEFINITIONS[$sequence->getName()];
        $form = $this->createForm(SequenceType::class, ['format' => $sequence->getFormat(), 'number' => $sequence->getNumber()], [
            'minimum' => (int) $sequence->getNumber(),
            'format_help' => $definition['help'],
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                $this->administration->update($sequence, $data['format'], $data['number']);
                $this->addFlash('success', sprintf('Séquence « %s » enregistrée.', $definition['label']));

                return $this->redirectToRoute('admin_sequences_index', status: Response::HTTP_SEE_OTHER);
            } catch (AdminRuleException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/sequence/form.html.twig', ['form' => $form, 'sequence' => $sequence, 'definition' => $definition],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
