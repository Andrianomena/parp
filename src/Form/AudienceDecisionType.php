<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AudienceDecisionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('action', ChoiceType::class, [
                'label' => 'Décision',
                'placeholder' => 'Sélectionnez une décision',
                'choices' => $options['choices'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('scheduledAt', DateTimeType::class, [
                'label' => 'Date et heure de l’audience',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'Obligatoire pour une acceptation ou un report.',
            ])
            ->add('reason', TextareaType::class, [
                'label' => 'Motif ou précision',
                'required' => false,
                'constraints' => [new Assert\Length(max: 2000)],
                'attr' => ['rows' => 3, 'maxlength' => 2000, 'placeholder' => 'Motif du refus ou du report, précisions pour le demandeur (facultatif)'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['choices' => []]);
        $resolver->setAllowedTypes('choices', 'array');
    }
}
