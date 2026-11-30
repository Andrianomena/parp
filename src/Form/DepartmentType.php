<?php

namespace App\Form;

use App\Entity\Department;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DepartmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom du département',
                'required' => true,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'ex: Direction des Ressources Humaines',
                ],
            ])
            ->add('abbreviation', TextType::class, [
                'label' => 'Abréviation',
                'required' => true,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'ex: DRH',
                ],
            ])
            ->add('strategic', CheckboxType::class, [
                'label' => 'Département stratégique',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Actif',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
            ])
            ->add('manager', SingleEmployeeAutocompleteField::class, [
                'label' => 'Responsable (manager)',
                'placeholder' => 'Sélectionner un responsable',
                'required' => false,
            ])
            ->add('secretary', SingleEmployeeAutocompleteField::class, [
                'label' => 'Secrétaire',
                'placeholder' => 'Sélectionner un secrétaire',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Department::class,
        ]);
        $resolver->setAllowedTypes('data_class', 'string');
    }
}
