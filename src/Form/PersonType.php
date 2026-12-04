<?php

namespace App\Form;

use App\Entity\Person;
use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\PersonTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfonycasts\DynamicForms\DependentField;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

class PersonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir le nom',
                ],
            ])
            ->add('firstName', TextType::class, [
                'label' => 'Prénoms',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir les prénoms',
                ],
            ])
            ->add('gender', EnumType::class, [
                'class' => GenderEnum::class,
                'label' => 'Sexe',
                'choice_label' => static fn (GenderEnum $choice): string => match ($choice) {
                    GenderEnum::MALE => 'Masculin',
                    GenderEnum::FEMALE => 'Féminin',
                },
                'placeholder' => 'Sélectionner le sexe',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('personType', EnumType::class, [
                'class' => PersonTypeEnum::class,
                'label' => 'Civil / Militaire',
                'choice_label' => static fn (PersonTypeEnum $choice): string => $choice->label(),
                'placeholder' => 'Non renseigné',
                'required' => false,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('birthDate', DateType::class, [
                'label' => 'Date de naissance',
                'widget' => 'single_text',
                'html5' => true,
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('birthPlace', TextType::class, [
                'label' => 'Lieu de naissance',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir le lieu de naissance',
                ],
            ])
            ->add('identityDocumentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'label' => 'Type de pièce d’identité',
                'choice_label' => static fn (IdentityDocumentTypeEnum $choice): string => match ($choice) {
                    IdentityDocumentTypeEnum::NATIONAL_ID => 'Carte nationale d’identité',
                    IdentityDocumentTypeEnum::PASSPORT => 'Passeport',
                    IdentityDocumentTypeEnum::DRIVING_LICENSE => 'Permis de conduire',
                },
                'placeholder' => 'Sélectionner le type de pièce',
                'required' => false,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('identityDocumentNumber', TextType::class, [
                'label' => 'Numéro de la pièce d’identité',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir le numéro',
                ],
            ])
            ->add('identityDocumentDate', DateType::class, [
                'label' => 'Date de délivrance',
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('identityDocumentPlace', TextType::class, [
                'label' => 'Lieu de délivrance',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('duplicateIdentityDocumentDate', DateType::class, [
                'label' => 'Date de délivrance du duplicata',
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('duplicateIdentityDocumentPlace', TextType::class, [
                'label' => 'Lieu de délivrance du duplicata',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->addDependent('identityDocumentExpiryDate', 'identityDocumentType', function(DependentField $field, ?IdentityDocumentTypeEnum $identityDocumentType){
                if($identityDocumentType === IdentityDocumentTypeEnum::PASSPORT){
                    $field->add(DateType::class, [
                        'label' => 'Date d’expiration',
                        'widget' => 'single_text',
                        'required' => false,
                        'attr' => ['class' => 'form-control'],
                    ]);
                }
            })
            ->addDependent('identityDocumentIssuingAuthority', 'identityDocumentType', function(DependentField $field, ?IdentityDocumentTypeEnum $identityDocumentType){
                if($identityDocumentType === IdentityDocumentTypeEnum::PASSPORT){
                    $field->add(TextType::class, [
                        'label' => 'Autorité de délivrance',
                        'required' => false,
                        'attr' => ['class' => 'form-control'],
                    ]);
                }
            })
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex. : 034 00 000 00',
                ],
            ])
            ->add('address', TextareaType::class, [
                'label' => 'Adresse',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Saisir l’adresse complète',
                ],
            ])
            ->add('photo', FileType::class, [
                'label' => 'Photo',
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'accept' => 'image/*',
                ],
                'help' => 'Formats image uniquement. Le traitement du fichier doit être géré dans le contrôleur.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Person::class,
        ]);
    }
}