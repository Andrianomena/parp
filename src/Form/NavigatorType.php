<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Flow\Type\FinishFlowType;
use Symfony\Component\Form\Flow\Type\NextFlowType;
use Symfony\Component\Form\Flow\Type\PreviousFlowType;
use Symfony\Component\Form\Flow\Type\ResetFlowType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class NavigatorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add("reset", ResetFlowType::class, [
                'label' => "Annuler",
                'attr' => [
                    'class' => 'btn btn-lg btn-default'
                ]
            ])
            ->add("back", PreviousFlowType::class, [
                'label' => "Précédent",
                'attr' => [
                    'class' => 'btn btn-lg btn-gray'
                ]
            ])
            ->add("next", NextFlowType::class, [
                'label' => "Suivant",
                'attr' => [
                    'class' => 'btn btn-lg btn-primary'
                ]
            ])
            ->add("finish", FinishFlowType::class, [
                'label' => "Valider",
                'attr' => [
                    'class' => 'btn btn-lg btn-primary'
                ]
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => false,
            'mapped' => false,
            'priority' => -100,
        ]);
    }
}