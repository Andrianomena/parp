<?php

namespace App\Form;

use App\Entity\Person;
use App\Enum\IdentityDocumentTypeEnum;
use App\Form\Data\AudienceParticipantData;
use App\Repository\PersonRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AudienceParticipantType extends AbstractType
{
    public function __construct(private readonly PersonRepository $persons)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('mode', ChoiceType::class, [
                'label' => 'Personne',
                'choices' => ['Personne déjà enregistrée' => 'existing', 'Nouvelle personne' => 'new'],
            ])
            ->add('person', SinglePersonAutocompleteField::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Rechercher une personne',
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'constraints' => [new Assert\Length(max: 60)],
                'attr' => ['placeholder' => 'Nom'],
            ])
            ->add('firstName', TextType::class, [
                'label' => 'Prénom(s)',
                'required' => false,
                'constraints' => [new Assert\Length(max: 60)],
                'attr' => ['placeholder' => 'Prénom(s)'],
            ])
            ->add('documentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'label' => 'Type de pièce',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => $type->label(),
            ])
            ->add('documentNumber', TextType::class, [
                'label' => 'Numéro de pièce',
                'required' => false,
                'constraints' => [new Assert\Length(max: 50)],
                'attr' => ['placeholder' => 'Numéro de la pièce d’identité'],
            ])
            ->add('role', TextType::class, [
                'label' => 'Rôle',
                'required' => false,
                'constraints' => [new Assert\Length(max: 50)],
                'attr' => ['placeholder' => 'Ex. : conseiller, interprète'],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'Informations utiles sur ce participant'],
            ])
            ->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event): void {
                $data = $event->getData();
                if ($data instanceof AudienceParticipantData && $data->personId) {
                    $event->getForm()->get('person')->setData($this->persons->find($data->personId));
                }
            })
            ->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
                $data = $event->getData();
                $form = $event->getForm();
                if (!$data instanceof AudienceParticipantData) {
                    return;
                }

                $person = $form->get('person')->getData();
                if ($data->mode === 'existing') {
                    if (!$person instanceof Person || $person->getId() === null) {
                        $form->get('person')->addError(new FormError('Sélectionnez une personne enregistrée.'));

                        return;
                    }
                    $data->personId = $person->getId();
                    $data->personLabel = (string) $person;

                    return;
                }

                $data->personId = null;
                $data->personLabel = trim((string) $data->lastName.' '.(string) $data->firstName);
                if (trim((string) $data->lastName) === '') {
                    $form->get('lastName')->addError(new FormError('Le nom est requis.'));
                }
                if (trim((string) $data->documentNumber) === '') {
                    $form->get('documentNumber')->addError(new FormError('Le numéro de pièce est requis.'));
                }
            });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AudienceParticipantData::class, 'label' => false]);
    }
}
