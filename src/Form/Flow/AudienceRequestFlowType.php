<?php

namespace App\Form\Flow;

use App\Form\Data\AudienceRequestFlowData;
use App\Form\NavigatorType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Flow\AbstractFlowType;
use Symfony\Component\Form\Flow\DataStorage\SessionDataStorage;
use Symfony\Component\Form\Flow\FormFlowBuilderInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AudienceRequestFlowType extends AbstractFlowType
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly Security $security,
    ) {
    }

    public function buildFormFlow(FormFlowBuilderInterface $builder, array $options): void
    {
        $user = $this->security->getUser();
        $builder->setDataStorage(new SessionDataStorage(
            'audience_request_flow.'.($user?->getUserIdentifier() ?? 'anonymous'),
            $this->requests,
        ));

        $builder
            ->addStep('requester', AudienceRequestRequesterType::class)
            ->addStep('request', AudienceRequestDetailsType::class)
            ->addStep('recipient', AudienceRequestRecipientType::class)
            ->addStep('participants', AudienceRequestParticipantsType::class)
            ->addStep('documents', AudienceRequestDocumentsType::class)
            ->addStep('summary', AudienceRequestSummaryType::class)
            ->add('navigator', NavigatorType::class)
            ->addEventSubscriber(new FlowStepHooksSubscriber());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AudienceRequestFlowData::class,
            'step_property_path' => 'currentStep',
        ]);
    }
}
