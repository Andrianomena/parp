<?php

namespace App\Form;

use App\Entity\CareerEvent;
use App\Entity\Department;
use App\Enum\CareerEventTypeEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CareerEventType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('employee', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé',
                'required' => true,
            ])
            ->add('type', EnumType::class, [
                'class' => CareerEventTypeEnum::class,
                'choice_label' => static fn (CareerEventTypeEnum $type): string => $type->label(),
                'label' => 'Type d’événement',
                'placeholder' => 'Sélectionner un type',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('effectiveDate', DateType::class, [
                'label' => 'Date d’effet',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('toPosition', TextType::class, [
                'label' => 'Nouveau poste',
                'required' => false,
                'attr' => ['class' => 'form-control', 'maxlength' => 200],
            ])
            ->add('toDepartment', EntityType::class, [
                'class' => Department::class,
                'choice_label' => 'name',
                'label' => 'Nouveau département',
                'required' => false,
                'placeholder' => 'Inchangé',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Commentaire / référence de l’acte',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 3, 'maxlength' => 500],
            ])
            ->add('apply', CheckboxType::class, [
                'label' => 'Mettre à jour le poste et le département dans le dossier de l’employé',
                'mapped' => false,
                'required' => false,
                'data' => true,
                'attr' => ['class' => 'form-check-input'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CareerEvent::class]);
    }
}
