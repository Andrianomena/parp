<?php

namespace App\Form;

use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Form\Data\DoleanceIdentityData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfonycasts\DynamicForms\DependentField;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

final class AudienceIdentityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'attr' => [
                    'class' => 'form-control',
                    'autocomplete' => 'family-name',
                    'placeholder' => 'Nom'
                ]
            ])
            ->add('firstName', TextType::class, [
                'label' => 'Prénom(s)',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'autocomplete' => 'given-name',
                    'placeholder' => 'Prénom(s)'
                ]
            ])
            ->add('gender', EnumType::class, [
                'class' => GenderEnum::class,
                'label' => 'Sexe',
                'choice_label' => static fn (GenderEnum $choice): string => match ($choice) {
                    GenderEnum::MALE => 'Masculin',
                    GenderEnum::FEMALE => 'Féminin',
                },
                'placeholder' => 'Sélectionner le sexe',
                'constraints' => [new Assert\NotNull(message: 'Le sexe est requis.')],
                'attr' => ['class' => 'form-select'],
            ])
            // Sexe, date et lieu de naissance : obligatoires pour la demande
            // d'audience uniquement (le DTO est partagé avec la doléance).
            ->add('birthDate', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'html5' => true,
                'input' => 'datetime_immutable',
                // « Pas dans le futur » est déjà porté par le DTO.
                'constraints' => [new Assert\NotNull(message: 'La date de naissance est requise.')],
                'attr' => ['class' => 'form-control', 'max' => (new \DateTimeImmutable('today'))->format('Y-m-d')],
            ])
            ->add('birthPlace', TextType::class, [
                'label' => 'Lieu de naissance',
                'constraints' => [new Assert\NotBlank(message: 'Le lieu de naissance est requis.', normalizer: 'trim')],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir le lieu de naissance',
                    'maxlength' => 60,
                    'pattern' => '.*\S.*',
                ],
            ])
            ->add('identityDocumentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'choices' => [IdentityDocumentTypeEnum::NATIONAL_ID, IdentityDocumentTypeEnum::PASSPORT, IdentityDocumentTypeEnum::DRIVING_LICENSE],
                'label' => 'Type de pièce d’identité',
                'placeholder' => 'Sélectionner le type de pièce',
                'constraints' => [new Assert\NotNull(message: 'Le type de pièce d’identité est requis.')],
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => match ($type) {
                    IdentityDocumentTypeEnum::NATIONAL_ID => 'Carte d’identité nationale (CIN)',
                    IdentityDocumentTypeEnum::PASSPORT => 'Passeport',
                    IdentityDocumentTypeEnum::DRIVING_LICENSE => 'Permis de conduire',
                },
                // Re-rendu Live au changement : affiche ou masque les champs dépendants.
                'attr' => ['class' => 'form-select', 'data-model' => 'on(change)|public_audience_request.requester.identity.identityDocumentType'],
            ])
            // Tous les types de pièce proposés exigent un numéro : champ toujours présent.
            ->add('identityDocumentNumber', TextType::class, [
                'label' => 'Numéro de la pièce d’identité',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Numéro de la pièce d’identité', 'maxlength' => 100],
            ])
            // Obligatoires pour la demande d'audience uniquement : le DTO est
            // partagé avec la doléance, où ces champs restent facultatifs.
            ->add('identityDocumentIssueDate', DateType::class, [
                'label' => 'Date de délivrance',
                'property_path' => 'identityDocumentDate',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [
                    new Assert\NotNull(message: 'La date de délivrance est requise.'),
                    new Assert\LessThanOrEqual('today', message: 'La date de délivrance ne peut pas être dans le futur.'),
                ],
                'attr' => ['class' => 'form-control', 'max' => (new \DateTimeImmutable('today'))->format('Y-m-d')],
            ])
            ->add('identityDocumentIssuePlace', TextType::class, [
                'label' => 'Lieu de délivrance',
                'property_path' => 'identityDocumentPlace',
                'constraints' => [new Assert\NotBlank(message: 'Le lieu de délivrance est requis.', normalizer: 'trim')],
                'attr' => ['class' => 'form-control', 'placeholder' => 'Lieu de délivrance', 'maxlength' => 100, 'pattern' => '.*\S.*'],
            ])
            ->addDependent('identityDocumentExpiryDate', 'identityDocumentType', function(DependentField $field, ?IdentityDocumentTypeEnum $identityDocumentType){
                if($identityDocumentType === IdentityDocumentTypeEnum::PASSPORT || $identityDocumentType === IdentityDocumentTypeEnum::DRIVING_LICENSE){
                    $field->add(DateType::class, [
                        'label' => 'Date d’expiration',
                        'widget' => 'single_text',
                        'required' => false,
                        'attr' => ['class' => 'form-control'],
                    ]);
                }
            })
            ->addDependent('identityDocumentIssuingAuthority', 'identityDocumentType', function(DependentField $field, ?IdentityDocumentTypeEnum $identityDocumentType){
                if($identityDocumentType === IdentityDocumentTypeEnum::PASSPORT || $identityDocumentType === IdentityDocumentTypeEnum::DRIVING_LICENSE){
                    $field->add(TextType::class, [
                        'label' => 'Autorité de délivrance',
                        'required' => false,
                        'attr' => ['class' => 'form-control', 'placeholder' => 'Autorité ayant délivré la pièce', 'maxlength' => 150],
                    ]);
                }
            })
            ->add('email', EmailType::class, ['label' => 'Adresse e-mail', 'required' => false, 'attr' => ['class' => 'form-control', 'autocomplete' => 'email','placeholder' => 'Adresse e-mail']])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false, 'attr' => ['class' => 'form-control', 'autocomplete' => 'tel','placeholder' => 'Numéro de téléphone']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DoleanceIdentityData::class]);
    }
}
