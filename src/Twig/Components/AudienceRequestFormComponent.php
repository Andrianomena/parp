<?php

namespace App\Twig\Components;

use App\Form\Data\PublicAudienceFlowData;
use App\Form\Flow\PublicAudienceFlowType;
use App\Service\Audience\AudienceNotifications;
use App\Service\Audience\PublicAudienceCreator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class AudienceRequestFormComponent extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use FormFlowNavigationTrait;

    public function __construct(
        private readonly PublicAudienceCreator $creator,
        private readonly AudienceNotifications $notifications,
        private readonly RequestStack $requests,
        private readonly LoggerInterface $logger,
    ) {
    }

    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(PublicAudienceFlowType::class, new PublicAudienceFlowData());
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
        if (!$data instanceof PublicAudienceFlowData) {
            throw new \LogicException('Les données du formulaire sont invalides.');
        }
        $request = $this->currentRequest();
        try {
            $audience = $this->creator->createFromFlow($data);
        } catch (\InvalidArgumentException|\DomainException $exception) {
            // Messages destinés au demandeur (VIP devenu indisponible, champ
            // requis manquant…) ; ils ne révèlent rien de l'annuaire.
            return $this->keepStep($form, $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('Échec de l’enregistrement d’une demande d’audience.', ['exception' => $exception]);

            return $this->keepStep($form, 'L’enregistrement a échoué. Veuillez réessayer et sélectionner à nouveau vos fichiers.');
        }

        if ($request) {
            $request->getSession()->set('audience_confirmation_reference', $audience->getReference());
        }
        try {
            $this->notifications->retry($audience);
        } catch (\Throwable $exception) {
            $this->logger->error('Notification après dépôt impossible ; la demande est enregistrée.', ['exception' => $exception, 'audience' => $audience->getId()]);
        }

        return $this->redirectToRoute('audience_request_confirmation');
    }

    private function keepStep(FormFlowInterface $form, string $message): null
    {
        $form->addError(new FormError($message));
        $this->formView = null;
        $this->shouldAutoSubmitForm = false;
        $this->isValidated = true;

        return null;
    }
}
