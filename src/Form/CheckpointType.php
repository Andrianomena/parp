<?php

namespace App\Form;

use App\Entity\Checkpoint;
use App\Enum\BadgeColorEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CheckpointType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom du point de contrôle',
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex. Entrée principale',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
            ])
            ->add('location', TextType::class, [
                'label' => 'Emplacement',
                'required' => false,
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex. Bâtiment administratif, portail Nord...',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
            ])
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
                'placeholder' => 'Sélectionner la couleur',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'label_attr' => [
                    'class' => 'form-label fw-semibold',
                ],
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Description ou informations complémentaires...',
                ],
                'row_attr' => [
                    'class' => 'mb-3',
                ],
            ])
            ->add('status', CheckboxType::class, [
                'label' => 'Point de contrôle actif',
                'required' => false,
                'label_attr' => [
                    'class' => 'form-check-label fw-semibold',
                ],
                'row_attr' => [
                    'class' => 'form-check form-switch mb-3',
                ],
                'attr' => [
                    'class' => 'form-check-input',
                    'role' => 'switch',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Checkpoint::class,
        ]);
    }
}