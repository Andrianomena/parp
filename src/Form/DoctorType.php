<?php

namespace App\Form;

use App\Entity\Doctor;
use App\Enum\MedicalRole;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;


class DoctorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_employee']) {
            $builder->add('employee', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé',
                'mapped' => false,
                'required' => true,
                'constraints' => [new NotBlank(message: 'Sélectionnez un employé.')],
            ]);
        }

        $builder
            ->add('medicalRole', EnumType::class, [
                'class' => MedicalRole::class,
                'label' => 'Fonction au SMS',
                'required' => true,
                'choice_label' => fn (MedicalRole $role) => $role->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('onmNumber', TextType::class, [
                'label' => 'N° d’inscription à l’Ordre des médecins (ONM)',
                'required' => false,
                'attr' => ['class' => 'form-control', 'maxlength' => 30],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Actif (peut accéder au SMS)',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Doctor::class,
            'with_employee' => false,
        ]);
        $resolver->setAllowedTypes('with_employee', 'bool');
    }
}
