<?php

namespace App\Form\Flow;

use App\Enum\AudienceRequestCategoryEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AudienceRequestDetailsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, [
                'label' => 'Objet de la demande',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 180)],
                'attr' => ['maxlength' => 180, 'placeholder' => 'Objet de la demande'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 5, 'placeholder' => 'Décrivez l’objet de la demande d’audience'],
            ])
            ->add('category', EnumType::class, [
                'class' => AudienceRequestCategoryEnum::class,
                'label' => 'Catégorie',
                'placeholder' => 'Sélectionner une catégorie',
                'choice_label' => static fn (AudienceRequestCategoryEnum $category): string => $category->label(),
                'constraints' => [new Assert\NotNull(message: 'Sélectionnez une catégorie.')],
            ])
            ->add('requestedDate', DateType::class, [
                'label' => 'Date souhaitée',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('meetingMode', ChoiceType::class, [
                'label' => 'Mode de rencontre',
                'required' => false,
                'placeholder' => 'Non précisé',
                'choices' => ['Présentiel' => 'in_person', 'Visioconférence' => 'remote', 'Hybride' => 'hybrid'],
            ])
            ->add('location', TextType::class, [
                'label' => 'Lieu',
                'required' => false,
                'constraints' => [new Assert\Length(max: 180)],
                'attr' => ['maxlength' => 180, 'placeholder' => 'Lieu de la rencontre'],
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'Durée souhaitée (minutes)',
                'required' => false,
                'constraints' => [new Assert\Range(min: 5, max: 480)],
                'attr' => ['min' => 5, 'max' => 480, 'placeholder' => 'Ex. 30'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => 'Demande']);
    }
}
