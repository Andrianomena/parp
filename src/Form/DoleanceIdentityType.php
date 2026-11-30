<?php

namespace App\Form;

use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Form\Data\DoleanceIdentityData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Identité du plaignant, propre au module doléance.
 *
 * `PersonType` est un formulaire partagé (RH) : il n'est ni réutilisé ni
 * modifié. Les libellés et les champs utiles au parcours public sont donc
 * définis ici.
 */
class DoleanceIdentityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Champs visibles dès l'étape « Plaignant ».
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'attr' => [
                    'autocomplete' => 'family-name',
                    'placeholder' => 'Ex. RAKOTO',
                    'data-doleance-identity-lookup' => 'lastName',
                ],
            ])
            ->add('identityDocumentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'label' => 'Type de pièce',
                'placeholder' => false,
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => match ($type) {
                    IdentityDocumentTypeEnum::NATIONAL_ID => 'Carte d’identité nationale (CIN)',
                    IdentityDocumentTypeEnum::PASSPORT => 'Passeport',
                    IdentityDocumentTypeEnum::DRIVING_LICENSE => 'Permis de conduire',
                },
            ])
            ->add('identityDocumentNumber', TextType::class, [
                'label' => 'Numéro CIN / passeport',
                'attr' => [
                    'autocomplete' => 'off',
                    'placeholder' => 'Ex. 101 234 567 890',
                    'data-doleance-identity-lookup' => 'identityDocumentNumber',
                ],
                'help' => 'Ce numéro nous permet de retrouver vos informations.',
            ])
            ->add('personId', HiddenType::class, [
                'required' => false,
                // Champ de confort manipulé par le wizard : il n'est jamais
                // mappé sur le DTO ni utilisé comme preuve par le serveur.
                'mapped' => false,
                'attr' => ['data-doleance-wizard-target' => 'personId'],
            ])

            // Panneau complété uniquement si aucune personne n'est trouvée.
            ->add('firstName', TextType::class, [
                'label' => 'Prénom(s)',
                'required' => false,
                'attr' => ['autocomplete' => 'given-name'],
            ])
            ->add('gender', EnumType::class, [
                'class' => GenderEnum::class,
                'label' => 'Sexe',
                'required' => false,
                'placeholder' => 'Non renseigné',
                'choice_label' => static fn (GenderEnum $gender): string => match ($gender) {
                    GenderEnum::MALE => 'Homme',
                    GenderEnum::FEMALE => 'Femme',
                },
            ])
            ->add('birthDate', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => ['max' => (new \DateTimeImmutable('today'))->format('Y-m-d')],
            ])
            ->add('birthPlace', TextType::class, [
                'label' => 'Lieu de naissance',
                'required' => false,
            ])
            ->add('identityDocumentDate', DateType::class, [
                'label' => 'Date de délivrance',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('identityDocumentPlace', TextType::class, [
                'label' => 'Lieu de délivrance',
                'required' => false,
            ])
            ->add('identityDocumentExpiryDate', DateType::class, [
                'label' => 'Date d’expiration (passeport)',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('identityDocumentIssuingAuthority', TextType::class, [
                'label' => 'Autorité de délivrance',
                'required' => false,
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'required' => false,
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'attr' => [
                    'placeholder' => '034 12 345 67',
                    'inputmode' => 'tel',
                    'autocomplete' => 'tel',
                ],
                'help' => 'Tous les formats courants sont acceptés (espaces, tirets, +261).',
            ])
            ->add('address', TextareaType::class, [
                'label' => 'Adresse',
                'required' => false,
                'attr' => ['rows' => 2],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DoleanceIdentityData::class]);
    }
}
