<?php

namespace App\Form;

use App\Entity\Employee;
use App\Enum\MaritalStatusEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EmployeeFamilyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Employee $employee */
        $employee = $builder->getData();

        $builder
            ->add('maritalStatus', EnumType::class, [
                'class' => MaritalStatusEnum::class,
                'label' => 'Situation matrimoniale',
                'required' => false,
                'placeholder' => 'Sélectionner une situation matrimoniale',
                'choice_label' => static fn (MaritalStatusEnum $choice): string => $choice->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('spouseEmployee', CheckboxType::class, [
                'label' => 'Le/la conjoint(e) est également employé(e)',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
            ])
            ->add('spouseEmployeeRef', SingleEmployeeAutocompleteField::class, [
                'label' => 'Conjoint(e) employé(e)',
                'mapped' => false,
                'required' => false,
                'data' => $options['spouse_employee'],
            ])
            ->add('spouse', FamilyMemberType::class, [
                'label' => false,
                'mapped' => false,
                'required' => false,
                'with_contact' => true,
                'data' => $employee->isSpouseEmployee() ? null : $employee->getSpouse(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Employee::class,
            'spouse_employee' => null,
            // Seuls les champs de ce formulaire sont contrôlés : le reste du dossier n'est pas revalidé.
            'validation_groups' => ['family'],
        ]);
    }
}
