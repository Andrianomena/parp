<?php

namespace App\Form\Flow;

use App\Form\Data\PublicAudienceFlowData;
use App\Form\NavigatorType;
use Symfony\Component\Form\Flow\AbstractFlowType;
use Symfony\Component\Form\Flow\DataStorage\SessionDataStorage;
use Symfony\Component\Form\Flow\FormFlowBuilderInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PublicAudienceFlowType extends AbstractFlowType
{
    public function __construct(private readonly RequestStack $requests)
    {
    }

    public function buildFormFlow(FormFlowBuilderInterface $builder, array $options): void
    {
        $builder->setDataStorage(new SessionDataStorage('public_audience_flow', $this->requests));
        $builder
            ->addStep('requester', PublicAudienceRequesterType::class)
            ->addStep('request', PublicAudienceRequestStepType::class)
            ->addStep('recipient', PublicAudienceRecipientType::class)
            ->addStep('documents', AudienceRequestDocumentsType::class)
            ->addStep('summary', AudienceRequestSummaryType::class)
            ->add('navigator', NavigatorType::class)
            ->addEventSubscriber(new FlowStepHooksSubscriber());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PublicAudienceFlowData::class,
            'step_property_path' => 'currentStep',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'public_audience_request';
    }
}
