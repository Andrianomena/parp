<?php

namespace App\Form;

use App\Entity\MedicalHistory;
use App\Enum\MedicalHistoryType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MedicalHistoryFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'class' => MedicalHistoryType::class,
                'label' => 'Type d’antécédent',
                'required' => true,
                'placeholder' => 'Choisir un type',
                'choice_label' => fn (MedicalHistoryType $type) => $type->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => true,
                'attr' => ['class' => 'form-control', 'rows' => 4],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Antécédent actif',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MedicalHistory::class]);
    }
}
