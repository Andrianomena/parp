<?php

namespace App\Form;

use App\Entity\Organization;
use App\Enum\OrganizationTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Type et coordonnées d'une organisation inscrite à l'acceptation d'une
 * demande d'audience, saisis ou corrigés par l'accueil.
 *
 * Le nom n'est pas modifiable ici : c'est lui qui rattache les demandes
 * suivantes à la même fiche.
 */
final class AudienceOrganizationDetailsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $text = static fn (string $label, int $max, string $placeholder, array $extra = []): array => [
            'label' => $label,
            'required' => false,
            'constraints' => [new Assert\Length(max: $max)],
            'attr' => ['class' => 'form-control', 'maxlength' => $max, 'placeholder' => $placeholder],
        ] + $extra;

        $builder
            ->add('type', EnumType::class, [
                'label' => 'Type d’organisation',
                'class' => OrganizationTypeEnum::class,
                'choice_label' => static fn (OrganizationTypeEnum $type): string => $type->label(),
                'constraints' => [new Assert\NotNull(message: 'Le type d’organisation est requis.')],
                // setType() n'accepte pas null : une valeur vide forgée retombe sur « Autre ».
                'empty_data' => OrganizationTypeEnum::OTHER->value,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('legalName', TextType::class, $text('Raison sociale', 200, 'Raison sociale complète'))
            ->add('registrationNumber', TextType::class, $text('Numéro d’enregistrement (NIF, RCS…)', 100, 'Ex. RCS ou NIF'))
            ->add('taxNumber', TextType::class, $text('Numéro fiscal', 100, 'Numéro fiscal'))
            ->add('email', EmailType::class, ['constraints' => [new Assert\Email(message: 'L’adresse e-mail n’est pas valide.'), new Assert\Length(max: 180)]] + $text('Adresse e-mail', 180, 'contact@organisation.mg'))
            ->add('phone', TelType::class, $text('Téléphone', 30, 'Numéro de téléphone'))
            ->add('address', TextType::class, $text('Adresse', 255, 'Adresse du siège'))
            ->add('city', TextType::class, $text('Ville', 100, 'Ville'))
            ->add('country', TextType::class, $text('Pays', 100, 'Pays'))
            ->add('description', TextareaType::class, [
                'label' => 'Informations complémentaires',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 3, 'placeholder' => 'Activité, interlocuteurs, remarques…'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Organization::class]);
    }
}
