<?php

namespace App\Form;

use App\Entity\Person;
use App\Enum\GenderEnum;
use App\Enum\PersonTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;


class FamilyMemberType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('firstName', TextType::class, [
                'label' => 'Prénoms',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('gender', EnumType::class, [
                'class' => GenderEnum::class,
                'label' => 'Sexe',
                'required' => false,
                'placeholder' => 'Sélectionner le sexe',
                'choice_label' => static fn (GenderEnum $choice): string => $choice->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('personType', EnumType::class, [
                'class' => PersonTypeEnum::class,
                'label' => 'Civil / Militaire',
                'required' => false,
                'placeholder' => 'Non renseigné',
                'choice_label' => static fn (PersonTypeEnum $choice): string => $choice->label(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('birthDate', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('birthPlace', TextType::class, [
                'label' => 'Lieu de naissance',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ]);

        if ($options['with_contact']) {
            $builder
                ->add('identityDocumentNumber', TextType::class, [
                    'label' => 'N° de pièce d’identité (CIN)',
                    'required' => false,
                    'attr' => ['class' => 'form-control'],
                ])
                ->add('phone', TelType::class, [
                    'label' => 'Téléphone',
                    'required' => false,
                    'attr' => ['class' => 'form-control'],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Person::class,
            'with_contact' => false,
            'validation_groups' => ['Default'],
        ]);
        $resolver->setAllowedTypes('with_contact', 'bool');
    }
}
