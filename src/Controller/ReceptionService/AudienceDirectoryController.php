<?php

namespace App\Controller\ReceptionService;

use App\Entity\AudienceRequest;
use App\Entity\Organization;
use App\Entity\Person;
use App\Form\AudienceOrganizationDetailsType;
use App\Form\AudiencePersonCompletionType;
use App\Service\Audience\AudienceDirectoryCompletion;
use App\Service\Person\IdentityWarning;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Vérification et complétion par l'accueil des fiches Person / Organization
 * inscrites à l'acceptation d'une demande d'audience.
 */
#[Route('/reception-service/audiences/{id<\d+>}/directory', name: 'reception_audience_directory')]
#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
final class AudienceDirectoryController extends AbstractController
{
    public function __construct(private readonly AudienceDirectoryCompletion $completion)
    {
    }

    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function show(AudienceRequest $audience, Request $request, FormFactoryInterface $forms): Response
    {
        if (!$this->completion->isAvailable($audience)) {
            throw $this->createNotFoundException('Aucune fiche à vérifier pour cette demande.');
        }
        /** @var Person $person */
        $person = $audience->getRequester();
        $organization = $audience->getOrganization();
        $canEdit = $this->isGranted('ROLE_RECEPTION_SERVICE_EDIT');

        $missing = $this->completion->missingPersonFields($person, $audience);
        $personForm = $canEdit && $missing !== []
            ? $forms->createNamed('person_completion', AudiencePersonCompletionType::class, $missing, ['fields' => array_keys($missing)])
            : null;
        $organizationForm = $canEdit && $organization instanceof Organization
            ? $forms->createNamed('organization_details', AudienceOrganizationDetailsType::class, $organization)
            : null;

        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted('ROLE_RECEPTION_SERVICE_EDIT');

            $personForm?->handleRequest($request);
            if ($personForm?->isSubmitted() && $personForm->isValid()) {
                try {
                    $warnings = $this->completion->completePerson($audience, $personForm->getData());
                    $this->addFlash('success', 'Fiche du demandeur complétée.');
                    if (in_array(IdentityWarning::PHONE_ALREADY_USED, $warnings, true)) {
                        $this->addFlash('warning', 'Le téléphone n’a pas été enregistré : il est déjà utilisé par une autre personne.');
                    }

                    return $this->redirectToRoute('reception_audience_directory', ['id' => $audience->getId()], Response::HTTP_SEE_OTHER);
                } catch (\DomainException $exception) {
                    $personForm->addError(new FormError($exception->getMessage()));
                }
            }

            $organizationForm?->handleRequest($request);
            if ($organizationForm?->isSubmitted() && $organizationForm->isValid()) {
                $this->completion->saveOrganization($organization);
                $this->addFlash('success', 'Fiche de l’organisation enregistrée.');

                return $this->redirectToRoute('reception_audience_directory', ['id' => $audience->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        $invalid = ($personForm?->isSubmitted() && !$personForm->isValid())
            || ($organizationForm?->isSubmitted() && !$organizationForm->isValid());

        return $this->render('reception_service/audience/directory.html.twig', [
            'audience' => $audience,
            'person' => $person,
            'organization' => $organization,
            'fields' => AudienceDirectoryCompletion::PERSON_FIELDS,
            'personValues' => $this->completion->personValues($person),
            'declared' => $this->completion->declaredValues($audience),
            'personForm' => $personForm,
            'organizationForm' => $organizationForm,
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
