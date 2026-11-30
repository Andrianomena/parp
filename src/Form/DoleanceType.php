<?php

namespace App\Form;

use App\Entity\Doleance;
use App\Enum\TypeLitige;
use App\Form\Data\DoleanceIdentityData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Valid;

class DoleanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Étape 1 — identité (non mappée sur l'entité : la Person est
            // résolue par le contrôleur, jamais liée directement au formulaire).
            ->add('identity', DoleanceIdentityType::class, [
                'label' => false,
                'mapped' => false,
                'data' => new DoleanceIdentityData(),
                // Le DTO n'est pas mappé sur la doléance : on déclenche donc
                // explicitement la validation de ses propres contraintes.
                'constraints' => [new Valid()],
            ])

            // Étape 2
            ->add('typeLitige', EnumType::class, [
                'class' => TypeLitige::class,
                'label' => 'Type de litige',
                'placeholder' => 'Sélectionnez le type de litige',
                'required' => true,
                'choice_label' => static fn (TypeLitige $type): string => $type->getLabel(),
                'constraints' => [
                    new NotNull(message: 'Veuillez sélectionner le type de litige.'),
                ],
            ])
            ->add('object', TextType::class, [
                'label' => 'Objet principal de la doléance',
                'attr' => ['placeholder' => 'Ex: Litige foncier / Non-paiement de salaire'],
            ])
            ->add('chronology', TextareaType::class, [
                'label' => 'Récit chronologique des faits',
                'attr' => [
                    'rows' => 5,
                    'minlength' => 20,
                    'placeholder' => 'Décrivez les faits par ordre chronologique (dates, lieux...)',
                ],
            ])
            ->add('actualSituation', TextareaType::class, [
                'label' => 'Situation actuelle',
                'attr' => ['rows' => 3, 'placeholder' => 'État actuel du litige, décisions non respectées...'],
            ])
            ->add('violations', TextareaType::class, [
                'label' => 'Violations constatées',
                'attr' => ['rows' => 3, 'placeholder' => 'Abus d\'autorité, menaces, expropriation...'],
            ])

            // Étape 3
            ->add('opposingParties', CollectionType::class, [
                'entry_type' => OpposingPartyType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])
            ->add('previousActions', CollectionType::class, [
                'entry_type' => PreviousActionType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])

            // Étape 4
            ->add('request', TextareaType::class, [
                'label' => 'Requête attendue (solution souhaitée)',
                'attr' => ['rows' => 3, 'placeholder' => 'Restitution de terrain, paiement des arriérés...'],
            ])
            ->add('attachments', FileType::class, [
                'label' => false,
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'attr' => ['accept' => '.pdf,.jpg,.jpeg,.png'],
                'constraints' => [
                    new All(new File(
                        maxSize: '5M',
                        maxSizeMessage: 'Le fichier est trop volumineux ({{ size }} {{ suffix }}). Maximum autorisé : {{ limit }} {{ suffix }}.',
                        mimeTypes: ['application/pdf', 'image/jpeg', 'image/png'],
                        mimeTypesMessage: 'Formats acceptés : PDF, JPG, PNG.',
                    )),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Doleance::class]);
    }
}
