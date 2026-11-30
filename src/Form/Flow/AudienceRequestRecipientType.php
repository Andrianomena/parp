<?php

namespace App\Form\Flow;

use App\Entity\Department;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Form\Data\AudienceRequestFlowData;
use App\Repository\DepartmentRepository;
use App\Repository\VipRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Étape « Destinataire » de la saisie à l'accueil.
 *
 * Comme le dépôt public, la demande s'adresse à un VIP ou à un département :
 * seuls ceux-ci ont des décisionnaires notifiés qui peuvent accepter ou refuser.
 * Chaque champ est lié directement à l'identifiant conservé en session, ce qui
 * restaure la sélection au retour sur l'étape. Les contrôles après soumission
 * passent par {@see FlowStepHooksInterface} (étape en inherit_data).
 */
final class AudienceRequestRecipientType extends AbstractType implements FlowStepHooksInterface
{
    public function __construct(
        private readonly VipRepository $vips,
        private readonly DepartmentRepository $departments,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('recipientType', EnumType::class, [
                'class' => AudienceRecipientTypeEnum::class,
                'label' => 'Type de destinataire',
                'placeholder' => 'Sélectionner',
                'choices' => [AudienceRecipientTypeEnum::VIP, AudienceRecipientTypeEnum::DEPARTMENT],
                'choice_label' => static fn (AudienceRecipientTypeEnum $type): string => $type->label(),
                'constraints' => [new Assert\NotNull(message: 'Sélectionnez un type de destinataire.')],
            ])
            ->add($builder->create('recipientVip', EntityType::class, [
                'class' => Vip::class,
                'property_path' => 'recipientVipId',
                'required' => false,
                'choice_label' => 'name',
                'label' => 'VIP',
                'placeholder' => 'Sélectionner un VIP',
                // Seuls les VIP actifs et nommés sont proposés.
                'query_builder' => static fn (VipRepository $repository) => $repository->selectableForAudience(),
            ])->addModelTransformer(new CallbackTransformer(
                fn (?int $id): ?Vip => $id !== null ? $this->vips->find($id) : null,
                static fn (?Vip $vip): ?int => $vip?->getId(),
            )))
            ->add($builder->create('recipientDepartment', EntityType::class, [
                'class' => Department::class,
                'property_path' => 'recipientDepartmentId',
                'required' => false,
                'choice_label' => 'name',
                'label' => 'Département',
                'placeholder' => 'Sélectionner un département',
                'query_builder' => static fn (DepartmentRepository $repository) => $repository->createQueryBuilder('d')->orderBy('d.name', 'ASC'),
            ])->addModelTransformer(new CallbackTransformer(
                fn (?int $id): ?Department => $id !== null ? $this->departments->find($id) : null,
                static fn (?Department $department): ?int => $department?->getId(),
            )));
    }

    public function onFlowDataSet(FormInterface $step, object $data): void
    {
    }

    public function onFlowSubmitted(FormInterface $step, object $data): void
    {
        if (!$data instanceof AudienceRequestFlowData) {
            return;
        }
        $vip = $step->get('recipientVip')->getNormData();
        $department = $step->get('recipientDepartment')->getNormData();

        // Seul le champ du type choisi compte ; l'autre est vidé.
        if ($data->recipientType !== AudienceRecipientTypeEnum::VIP) {
            $data->recipientVipId = null;
        }
        if ($data->recipientType !== AudienceRecipientTypeEnum::DEPARTMENT) {
            $data->recipientDepartmentId = null;
        }
        $data->recipientEmployeeId = null;
        $data->recipientLabel = match ($data->recipientType) {
            AudienceRecipientTypeEnum::VIP => $vip instanceof Vip ? (string) $vip->getName() : null,
            AudienceRecipientTypeEnum::DEPARTMENT => $department instanceof Department ? (string) $department->getName() : null,
            default => null,
        };

        if ($data->recipientType === AudienceRecipientTypeEnum::VIP && $data->recipientVipId === null) {
            $step->get('recipientVip')->addError(new FormError('Sélectionnez un VIP.'));
        }
        if ($data->recipientType === AudienceRecipientTypeEnum::DEPARTMENT && $data->recipientDepartmentId === null) {
            $step->get('recipientDepartment')->addError(new FormError('Sélectionnez un département.'));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => 'Destinataire']);
    }
}
