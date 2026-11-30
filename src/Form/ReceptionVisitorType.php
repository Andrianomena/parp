<?php

namespace App\Form;

use App\Enum\IdentityDocumentTypeEnum;
use App\Form\Data\ReceptionVisitorData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ReceptionVisitorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['placeholder' => 'Nom']])
            ->add('firstName', TextType::class, ['label' => 'Prénom(s)', 'attr' => ['placeholder' => 'Prénom(s)']])
            ->add('documentType', EnumType::class, [
                'label' => 'Pièce d’identité',
                'class' => IdentityDocumentTypeEnum::class,
                'choices' => ReceptionVisitorData::documentTypes(),
                'placeholder' => 'Sélectionner le type de pièce',
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => $type->label(),
            ])
            ->add('documentNumber', TextType::class, ['label' => 'Numéro de la pièce', 'attr' => ['placeholder' => 'Numéro de la pièce d’identité']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ReceptionVisitorData::class]);
    }
}
