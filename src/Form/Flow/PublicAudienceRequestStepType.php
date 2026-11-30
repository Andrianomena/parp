<?php

namespace App\Form\Flow;

use App\Enum\AudienceRequestCategoryEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class PublicAudienceRequestStepType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, [
                'label' => 'Objet',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 180)],
                'attr' => ['class' => 'form-control', 'maxlength' => 180,'placeholder' => 'Objet de la demande'],
            ])
            ->add('category', EnumType::class, [
                'label' => 'Catégorie',
                'class' => AudienceRequestCategoryEnum::class,
                'choice_label' => static fn (AudienceRequestCategoryEnum $category): string => $category->label(),
                'placeholder' => 'Sélectionnez une catégorie',
                'constraints' => [new Assert\NotNull()],
                'attr' => ['class' => 'form-select'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Motif précis de l’audience',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 5,'placeholder' => 'Décrivez précisément l’objet de votre demande d’audience.'],
            ])
            ->add('requestedDate', DateType::class, [
                'label' => 'Date souhaitée',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => false]);
    }
}
