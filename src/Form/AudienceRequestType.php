<?php

namespace App\Form;

use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Organization;
use App\Entity\Person;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfonycasts\DynamicForms\DependentField;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

class AudienceRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder
            ->add('subject', TextType::class, [
                'label' => 'Objet',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 4,
                ],
            ])
            ->add('category', EnumType::class, [
                'class' => AudienceRequestCategoryEnum::class,
                'choice_label' => fn (AudienceRequestCategoryEnum $choice) => $choice->label(),
                'label' => 'Catégorie de la demande',
                'placeholder' => 'Sélectionner une catégorie',
                'attr' => ['class' => 'form-select'],
                'required' => true,
            ])
            ->add('requestedDate', DateType::class, [
                'label' => 'Date souhaitée',
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('scheduledAt', DateTimeType::class, [
                'label' => 'Date et heure prévues',
                'widget' => 'single_text',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'Durée (minutes)',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'min' => 0,
                ],
            ])
            ->add('location', TextType::class, [
                'label' => 'Lieu',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('meetingMode', null, [
                'label' => 'Mode de rencontre',
                'attr' => ['class' => 'form-select'],
            ])

            // Demandeur
            
            // Type de demandeur (champ non mappé)
            ->add('requesterType', ChoiceType::class, [
                'mapped' => false,
                'label' => 'Nature du demandeur',
                'placeholder' => 'Sélectionner le type de demandeur',
                'choices' => [
                    'Personne physique' => 'individual',
                    'Organisation' => 'organization',
                    'Groupe de personnes' => 'group',
                ],
                'required' => true,
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner le type de demandeur.'),
                ],
                'attr' => ['class' => 'form-select'],
            ])

            // Personne de contact / demandeur
            ->addDependent('requester', 'requesterType', function (
                DependentField $field,
                ?string $requesterType
            ) {
                if (in_array($requesterType, ['individual', 'organization', 'group'], true)) {
                    $labels = [
                        'individual' => 'Nom du demandeur',
                        'organization' => 'Personne de contact',
                        'group' => 'Représentant du groupe',
                    ];

                    $field->add(SinglePersonAutocompleteField::class, [
                        'label' => $labels[$requesterType],
                        // 'placeholder' => 'Sélectionner une personne',
                        'required' => true,
                        'constraints' => [
                            new NotBlank(message: 'Veuillez sélectionner une personne.'),
                        ],
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })

            ->addDependent('numberOfPeople', 'requesterType', function (
                DependentField $field,
                ?string $requesterType
            ) {
                if ($requesterType !== null && $requesterType != 'individual') {
                    $field->add(IntegerType::class, [
                        'label' => 'Nombre de personnes',
                        'data' => 1,
                        'required' => true,
                        'constraints' => [
                            new NotBlank(message: 'Veuillez indiquer le nombre de personnes.'),
                        ],
                        'attr' => [
                            'class' => 'form-control',
                            'min' => 1,
                        ],
                    ]);
                }
            })

            // Organisation
            ->addDependent('organization', 'requesterType', function (
                DependentField $field,
                ?string $requesterType
            ) {
                if ($requesterType === 'organization') {
                    $field->add(EntityType::class, [
                        'class' => Organization::class,
                        'choice_label' => 'name',
                        'label' => 'Organisation',
                        'placeholder' => 'Sélectionner une organisation',
                        'required' => true,
                        'constraints' => [
                            new NotBlank(message: 'Veuillez sélectionner une organisation.'),
                        ],
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })

            // Représentant officiel de l'organisation
            ->addDependent('representative', 'requesterType', function (
                DependentField $field,
                ?string $requesterType
            ) {
                if ($requesterType === 'organization') {
                    $field->add(EntityType::class, [
                        'class' => Person::class,
                        'choice_label' => fn (Person $person) => $person,
                        'label' => 'Représentant officiel',
                        'placeholder' => 'Sélectionner un représentant',
                        'required' => false,
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })

            // Employé destinataire
            ->add('recipientType', EnumType::class, [
                'class' => AudienceRecipientTypeEnum::class,
                'choices' => [AudienceRecipientTypeEnum::VIP, AudienceRecipientTypeEnum::DEPARTMENT, AudienceRecipientTypeEnum::EMPLOYEE],
                'choice_label' => fn (AudienceRecipientTypeEnum $choice) => $choice->label(),
                'label' => 'Type de destinataire',
                'placeholder' => 'Sélectionner un type de destinataire',
                'required' => true,
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un type de destinataire.'),
                ],
                'attr' => ['class' => 'form-select'],
            ])

            ->addDependent('recipientEmployee', 'recipientType', function(DependentField $field, ?AudienceRecipientTypeEnum $recipientType){
                if($recipientType === AudienceRecipientTypeEnum::EMPLOYEE){
                    $field->add(SingleEmployeeAutocompleteField::class, [
                        'label' => 'Employé destinataire',
                        'required' => true,
                        'constraints' => [
                            new NotBlank(message: 'Veuillez sélectionner un employé destinataire.'),
                        ],
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })
            
            ->addDependent('recipientDepartment', 'recipientType', function(DependentField $field, ?AudienceRecipientTypeEnum $recipientType){
                if($recipientType === AudienceRecipientTypeEnum::DEPARTMENT){
                    $field->add(EntityType::class, [
                        'class' => Department::class,
                        'choice_label' => fn(Department $department) => $department->getName() . " (" . $department->getAbbreviation() . ")",
                        'label' => 'Département destinataire',
                        'placeholder' => 'Sélectionner un département',
                        'required' => true,
                        'constraints' => [
                            new NotBlank(message: 'Veuillez sélectionner un département destinataire.'),
                        ],
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })
            
            ->addDependent('recipientVip', 'recipientType', function(DependentField $field, ?AudienceRecipientTypeEnum $recipientType){
                if($recipientType === AudienceRecipientTypeEnum::VIP){
                    $field->add(EntityType::class, [
                        'class' => Vip::class,
                        'choice_label' => 'id',
                        'label' => 'Destinataire VIP',
                        'placeholder' => 'Sélectionner un VIP',
                        'constraints' => [
                            new NotBlank(message: 'Veuillez sélectionner un destinataire VIP.'),
                        ],
                        'required' => true,
                        'attr' => ['class' => 'form-select'],
                    ]);
                }
            })
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AudienceRequest::class,
        ]);
    }
}