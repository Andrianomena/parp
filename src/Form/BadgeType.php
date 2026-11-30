<?php

namespace App\Form;

use App\Entity\Badge;
use App\Enum\BadgeColorEnum;
use App\Enum\BadgeStatusEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class BadgeType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        // Le numéro physique est attribué par la séquence « badge_physical_number » (voir SequenceGenerator).
        $builder
            ->add('color', EnumType::class, [
                'class' => BadgeColorEnum::class,
                'label' => 'Couleur',
                'choice_label' => static fn (BadgeColorEnum $choice) =>
                    $choice->label(),
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-select',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
                'placeholder' => 'Sélectionner la couleur'
            ])
            ->add('status', EnumType::class, [
                'class' => BadgeStatusEnum::class,
                'choices' => $options['data'] instanceof Badge && $options['data']->getId() === null
                    ? array_filter(BadgeStatusEnum::cases(), static fn (BadgeStatusEnum $status): bool => $status !== BadgeStatusEnum::ASSIGNED)
                    : BadgeStatusEnum::cases(),
                'label' => 'Statut',
                'choice_label' => static fn (BadgeStatusEnum $choice) =>$choice->label(),
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-select',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
                'placeholder' => 'Sélectionner le statut'
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Observations',
                'required' => false,
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Informations complémentaires...',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Badge::class,
        ]);
    }
}