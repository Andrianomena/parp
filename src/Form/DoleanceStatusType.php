<?php

namespace App\Form;

use App\Entity\Doleance;
use App\Enum\StatutDoleance;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DoleanceStatusType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('status', EnumType::class, [
                'class' => StatutDoleance::class,
                'label' => 'Nouveau statut',
                'choice_label' => static fn (StatutDoleance $status): string => $status->getLabel(),
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Commentaire (facultatif)',
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'rows' => 2,
                    'placeholder' => 'Préciser le motif du changement de statut…',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Doleance::class]);
    }
}
