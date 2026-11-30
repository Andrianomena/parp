<?php

namespace App\Twig\Components;

use App\Form\Data\AudienceRequestFlowData;
use App\Form\Flow\AudienceRequestFlowType;
use App\Service\Audience\AudienceNotifications;
use App\Service\AudienceRequestCreator;
use App\Service\Person\IdentityMismatchException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
#[IsGranted('ROLE_RECEPTION_SERVICE_CREATE')]
final class ReceptionAudienceRequestForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use FormFlowNavigationTrait;

    public function __construct(
        private readonly AudienceRequestCreator $creator,
        private readonly AudienceNotifications $notifications,
        private readonly RequestStack $requests,
        private readonly LoggerInterface $logger,
    ) {
    }

    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(AudienceRequestFlowType::class, new AudienceRequestFlowData());
    }

    protected function currentRequest(): ?Request
    {
        return $this->requests->getCurrentRequest();
    }

    private function getDataModelValue(): ?string
    {
        return 'norender|*';
    }

    protected function finishFlow(FormFlowInterface $form): ?Response
    {
        $data = $form->getData();
        if (!$data instanceof AudienceRequestFlowData) {
            throw new \LogicException('Les données du formulaire sont invalides.');
        }
        try {
            $audience = $this->creator->createFromFlow($data);
        } catch (IdentityMismatchException|\InvalidArgumentException|\DomainException $exception) {
            $form->addError(new FormError($exception->getMessage()));
            $this->formView = null;
            $this->shouldAutoSubmitForm = false;
            $this->isValidated = true;

            return null;
        } catch (\Throwable $exception) {
            $this->logger->error('Échec de l’enregistrement d’une demande d’audience à l’accueil.', ['exception' => $exception]);
            $form->addError(new FormError('L’enregistrement a échoué. Les documents déjà déposés sont conservés : vous pouvez valider à nouveau.'));
            $this->formView = null;
            $this->shouldAutoSubmitForm = false;
            $this->isValidated = true;

            return null;
        }

        // Les décisionnaires (VIP ou responsable / secrétaire du département)
        // sont prévenus par e-mail ; la notification interne existe déjà.
        try {
            $state = $this->notifications->retry($audience);
        } catch (\Throwable $exception) {
            $state = 'failed';
            $this->logger->error('Notification après saisie à l’accueil impossible ; la demande est enregistrée.', ['exception' => $exception, 'audience' => $audience->getId()]);
        }

        $this->addFlash('success', 'Demande '.$audience->getReference().' enregistrée.');
        if ($state === 'configuration_error') {
            $this->addFlash('warning', 'Aucun décisionnaire joignable n’est configuré pour ce destinataire : la demande ne peut pas encore être traitée.');
        } elseif ($state === 'failed') {
            $this->addFlash('warning', 'Les décisionnaires ont reçu la notification dans l’application, mais l’e-mail n’a pas pu être envoyé.');
        }

        return $this->redirectToRoute('reception_service_index');
    }
}
