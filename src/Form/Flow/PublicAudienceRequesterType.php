<?php

namespace App\Form\Flow;

use App\Form\AudienceIdentityType;
use App\Form\Data\PublicAudienceFlowData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class PublicAudienceRequesterType extends AbstractType implements FlowStepHooksInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('identity', AudienceIdentityType::class, [
                'label' => false,
                'constraints' => [new Assert\Valid()],
            ])
            ->add('requesterKind', ChoiceType::class, [
                'label' => 'Nature du demandeur',
                'placeholder' => 'Sélectionnez une option',
                'choices' => ['Personne physique' => 'individual', 'Organisation' => 'organization', 'Groupe de personnes' => 'group'],
                'constraints' => [new Assert\NotBlank()],
                'attr' => ['class' => 'form-select', 'data-model' => 'on(change)|public_audience_request.requester.requesterKind'],
            ])
            // Champs toujours présents : cette étape hérite des données du flow
            // (inherit_data), donc PRE_SET_DATA n'y est jamais déclenché et
            // DynamicFormBuilder::addDependent() resterait inactif. L'affichage
            // dépend de requesterKind dans le template (re-rendu Live au change).
            // Obligatoire pour une personne morale. Le champ n'est rendu que dans ce
            // cas : l'attribut required (astérisque, blocage de « Suivant ») ne
            // concerne donc que lui ; le contrôle serveur est dans onFlowSubmitted().
            ->add('organizationName', TextType::class, [
                'label' => 'Nom de l’organisation',
                'required' => true,
                'constraints' => [new Assert\Length(max: 180)],
                // pattern : refuse un nom fait uniquement d'espaces.
                'attr' => ['class' => 'form-control', 'placeholder' => 'Nom de l’organisation', 'maxlength' => 180, 'pattern' => '.*\S.*'],
            ])
            ->add('numberOfPeople', IntegerType::class, [
                'label' => 'Nombre de personnes',
                'required' => false,
                'constraints' => [new Assert\Range(min: 1, max: 32767)],
                'attr' => ['class' => 'form-control', 'min' => 1, 'max' => 32767, 'placeholder' => 'Nombre de personnes (ex. 3)'],
                'help' => 'Demandeur ou représentant compris.',
            ]);
    }

    public function onFlowDataSet(FormInterface $step, object $data): void
    {
    }

    public function onFlowSubmitted(FormInterface $step, object $data): void
    {
        if (!$data instanceof PublicAudienceFlowData) {
            return;
        }
        if ($data->requesterKind === 'organization' && trim((string) $data->organizationName) === '') {
            $step->get('organizationName')->addError(new FormError('Indiquez le nom de l’organisation.'));
        }
        if (in_array($data->requesterKind, ['organization', 'group'], true) && ($data->numberOfPeople === null || $data->numberOfPeople < 1)) {
            $step->get('numberOfPeople')->addError(new FormError('Indiquez le nombre de personnes.'));
        }
        if ($data->requesterKind !== 'organization') {
            $data->organizationName = null;
        } else {
            $name = trim((string) $data->organizationName);
            $data->organizationName = $name === '' ? null : $name;
        }
        $data->organizationLabel = $data->organizationName;
        if ($data->requesterKind === 'individual') {
            $data->numberOfPeople = 1;
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => false]);
    }
}
