<?php

namespace App\Form;

use App\Entity\Department;
use App\Entity\Employee;
use App\Enum\EducationLevelEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

class EmployeeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder
            // Informations de connexion
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'ex : prenom.nom@entreprise.mg',
                    'autocomplete' => 'email',
                ],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'Mot de passe',
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Laisser vide pour ne pas modifier',
                    'autocomplete' => 'new-password',
                ],
            ])

            // Affectation professionnelle
            ->add('position', null, [
                'label' => 'Poste occupé',
                'required' => false,
                'attr' => [
                    'placeholder' => 'ex: Chef de service ...',
                    'class' => 'form-control',
                ],
            ])
            ->add('department', EntityType::class, [
                'class' => Department::class,
                'choice_label' => 'name',
                'label' => 'Département',
                'placeholder' => 'Sélectionner un département',
                'required' => false,
                'attr' => [
                    'class' => 'form-select',
                ],
            ])
            ->add('supervisor', SingleEmployeeAutocompleteField::class, [
                'label' => 'Supérieur hiérarchique',
                'placeholder' => 'Sélectionner un supérieur hiérarchique',
                'required' => false,
            ])

            // Informations administratives
            ->add('administrationEntryDate', DateType::class, [
                'label' => 'Date d’entrée dans l’administration',
                'widget' => 'single_text',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                ],
            ])
            ->add('prmEntryDate', DateType::class, [
                'label' => 'Date d’entrée à la PRM',
                'widget' => 'single_text',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                ],
            ])
            ->add('educationLevel', EnumType::class, [
                'class' => EducationLevelEnum::class,
                'label' => 'Niveau d’études',
                'required' => false,
                'placeholder' => 'Sélectionner un niveau d’études',
                'choice_label' => static fn (EducationLevelEnum $choice): string => $choice->label(),
                'attr' => [
                    'class' => 'form-select',
                ],
            ])

            // ->add('maritalStatus', EnumType::class, [
            //     'class' => MaritalStatusEnum::class,
            //     'label' => 'Situation matrimoniale',
            //     'required' => false,
            //     'placeholder' => 'Sélectionner une situation matrimoniale',
            //     'choice_label' => static fn (MaritalStatusEnum $choice): string => match ($choice) {
            //         MaritalStatusEnum::SINGLE => 'Célibataire',
            //         MaritalStatusEnum::MARRIED => 'Marié(e)',
            //         MaritalStatusEnum::DIVORCED => 'Divorcé(e)',
            //         MaritalStatusEnum::WIDOWED => 'Veuf / Veuve',
            //     },
            //     'attr' => [
            //         'class' => 'form-select',
            //     ],
            // ])

            // Personne associée
            ->add('person', PersonType::class, [
                'label' => false,
                'required' => false,
            ])

            // ->addDependent('spouseEmployee', 'maritalStatus', function(DependentField $field, ?MaritalStatusEnum $maritalStatus){
            //     if($maritalStatus === MaritalStatusEnum::MARRIED){
            //         $field->add(CheckboxType::class, [
            //             'label' => 'Conjoint(e) également employé(e)',
            //             'required' => false,
            //             'attr' => [
            //                 'class' => 'form-check-input',
            //             ],
            //         ]);
            //     }
            // })

            // Famille
            // ->addDependent('spouse', ['maritalStatus', 'spouseEmployee'], function(DependentField $field, ?MaritalStatusEnum $maritalStatus, ?bool $spouseEmployee){
            //     if($maritalStatus === MaritalStatusEnum::MARRIED){
            //         if($spouseEmployee === false){
            //             $field->add(PersonType::class, [
            //                 'label' => false,
            //             ]);
            //         }else{
            //             $field->add(SingleEmployeeAutocompleteField::class, [
            //                 'label' => 'Conjoint(e)',
            //             ]);
            //         }
            //     }
            // })

            // ->add('children', LiveCollectionType::class, [
            //     'label' => false,
            //     'entry_type' => ChildType::class,
            //     'entry_options' => [
            //         'label' => false,
            //     ],
            //     'allow_add' => true,
            //     'allow_delete' => true,
            //     'by_reference' => false,
            //     'required' => false,
            // ])

            // Contact et observations
            ->add('emergencyContact', TextType::class, [
                'label' => 'Contact en cas d’urgence',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Nom et numéro de téléphone',
                ],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Observations',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Saisir des informations complémentaires...',
                    'rows' => 4,
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Employee::class,
        ]);
    }
}
