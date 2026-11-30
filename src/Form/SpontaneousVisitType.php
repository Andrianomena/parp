<?php

namespace App\Form;

use App\Form\Data\SpontaneousVisitData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SpontaneousVisitType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, ['label' => 'Objet de la visite', 'attr' => ['placeholder' => 'Objet de la visite']])
            ->add('host', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé hôte',
                'placeholder' => 'Sélectionnez un employé',
            ])
            ->add('visitor', ReceptionVisitorType::class, ['label' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SpontaneousVisitData::class]);
    }
}
