<?php

namespace App\Form;

use App\Entity\MedicalInformation;
use App\Enum\BloodGroup;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MedicalInformationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('height', NumberType::class, [
                'label' => 'Taille (cm)',
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['class' => 'form-control', 'step' => 'any', 'min' => 0],
            ])
            ->add('weight', NumberType::class, [
                'label' => 'Poids (kg)',
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['class' => 'form-control', 'step' => 'any', 'min' => 0],
            ])
            ->add('bloodGroup', EnumType::class, [
                'class' => BloodGroup::class,
                'label' => 'Groupe sanguin',
                'required' => false,
                'placeholder' => 'Non renseigné',
                'choice_label' => fn (BloodGroup $group) => $group->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Observations',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 4],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MedicalInformation::class]);
    }
}
