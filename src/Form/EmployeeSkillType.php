<?php

namespace App\Form;

use App\Entity\EmployeeSkill;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EmployeeSkillType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('employee', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé',
                'required' => true,
            ])
            ->add('level', ChoiceType::class, [
                'label' => 'Niveau',
                'choices' => array_flip(EmployeeSkill::LEVELS),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('assessedAt', DateType::class, [
                'label' => 'Évalué le',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('comment', TextType::class, [
                'label' => 'Commentaire',
                'required' => false,
                'attr' => ['class' => 'form-control', 'maxlength' => 255],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EmployeeSkill::class]);
    }
}
