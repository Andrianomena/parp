<?php

namespace App\Form;

use App\Entity\AudienceRequest;
use App\Entity\AudienceRequestPerson;
use App\Entity\Person;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AudienceRequestPersonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('role', null, [
                'label' => 'Rôle',
                'attr' => [
                    'class' => 'form-select',
                ],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Ajouter des informations complémentaires...',
                ],
            ])
            ->add('audienceRequest', EntityType::class, [
                'class' => AudienceRequest::class,
                'choice_label' => 'id',
                'label' => 'Demande d’audience',
                'placeholder' => 'Sélectionner une demande',
                'required' => false,
                'attr' => [
                    'class' => 'form-select',
                ],
            ])
            ->add('person', EntityType::class, [
                'class' => Person::class,
                'choice_label' => 'id',
                'label' => 'Personne',
                'placeholder' => 'Sélectionner une personne',
                'required' => false,
                'attr' => [
                    'class' => 'form-select',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AudienceRequestPerson::class,
        ]);
    }
}