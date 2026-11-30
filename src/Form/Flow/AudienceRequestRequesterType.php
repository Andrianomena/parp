<?php

namespace App\Form\Flow;

use App\Entity\Organization;
use App\Entity\Person;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\OrganizationTypeEnum;
use App\Form\Data\AudienceRequestFlowData;
use App\Form\OrganizationAutocompleteField;
use App\Form\SinglePersonAutocompleteField;
use App\Repository\OrganizationRepository;
use App\Repository\PersonRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AudienceRequestRequesterType extends AbstractType implements FlowStepHooksInterface
{
    public function __construct(
        private readonly PersonRepository $persons,
        private readonly OrganizationRepository $organizations,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('requesterKind', ChoiceType::class, [
                'label' => 'Nature du demandeur',
                'placeholder' => 'Sélectionner',
                'choices' => ['Personne physique' => 'individual', 'Organisation' => 'organization'],
                'constraints' => [new Assert\NotBlank(message: 'Sélectionnez le type de demandeur.')],
            ])
            ->add('personMode', ChoiceType::class, [
                'label' => 'Demandeur',
                'choices' => ['Personne déjà enregistrée' => 'existing', 'Nouvelle personne' => 'new'],
            ])
            ->add('requester', SinglePersonAutocompleteField::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Rechercher le demandeur',
            ])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'required' => false, 'constraints' => [new Assert\Length(max: 60)], 'attr' => ['placeholder' => 'Nom']])
            ->add('firstName', TextType::class, ['label' => 'Prénom(s)', 'required' => false, 'constraints' => [new Assert\Length(max: 60)], 'attr' => ['placeholder' => 'Prénom(s)']])
            ->add('documentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'label' => 'Type de pièce',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => $type->label(),
            ])
            ->add('documentNumber', TextType::class, ['label' => 'Numéro de pièce', 'required' => false, 'attr' => ['placeholder' => 'Numéro de la pièce d’identité']])
            ->add('email', EmailType::class, ['label' => 'E-mail', 'required' => false, 'attr' => ['placeholder' => 'Adresse e-mail']])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false, 'attr' => ['placeholder' => 'Numéro de téléphone']])
            ->add('organizationMode', ChoiceType::class, [
                'label' => 'Organisation',
                'choices' => ['Organisation déjà enregistrée' => 'existing', 'Nouvelle organisation' => 'new'],
            ])
            ->add('organization', OrganizationAutocompleteField::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Rechercher une organisation',
            ])
            ->add('organizationName', TextType::class, ['label' => 'Nom de l’organisation', 'required' => false, 'constraints' => [new Assert\Length(max: 180)], 'attr' => ['placeholder' => 'Nom de l’organisation']])
            ->add('organizationType', EnumType::class, [
                'class' => OrganizationTypeEnum::class,
                'label' => 'Type d’organisation',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choice_label' => static fn (OrganizationTypeEnum $type): string => $type->label(),
            ])
            ->add('representativeMode', ChoiceType::class, [
                'label' => 'Représentant',
                'choices' => ['Personne déjà enregistrée' => 'existing', 'Nouvelle personne' => 'new'],
            ])
            ->add('representative', SinglePersonAutocompleteField::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Rechercher le représentant',
            ])
            ->add('representativeLastName', TextType::class, ['label' => 'Nom du représentant', 'required' => false, 'attr' => ['placeholder' => 'Nom du représentant']])
            ->add('representativeFirstName', TextType::class, ['label' => 'Prénom(s) du représentant', 'required' => false, 'attr' => ['placeholder' => 'Prénom(s) du représentant']])
            ->add('representativeDocumentType', EnumType::class, [
                'class' => IdentityDocumentTypeEnum::class,
                'label' => 'Pièce du représentant',
                'required' => false,
                'placeholder' => 'Sélectionner',
                'choice_label' => static fn (IdentityDocumentTypeEnum $type): string => $type->label(),
            ])
            ->add('representativeDocumentNumber', TextType::class, ['label' => 'Numéro de pièce du représentant', 'required' => false, 'attr' => ['placeholder' => 'Numéro de la pièce d’identité']]);
    }

    public function onFlowDataSet(FormInterface $step, object $data): void
    {
        if (!$data instanceof AudienceRequestFlowData) {
            return;
        }
        if ($data->requesterId) {
            $step->get('requester')->setData($this->persons->find($data->requesterId));
        }
        if ($data->organizationId) {
            $step->get('organization')->setData($this->organizations->find($data->organizationId));
        }
        if ($data->representativeId) {
            $step->get('representative')->setData($this->persons->find($data->representativeId));
        }
    }

    public function onFlowSubmitted(FormInterface $step, object $data): void
    {
        if (!$data instanceof AudienceRequestFlowData) {
            return;
        }

        $requester = $step->get('requester')->getData();
        $data->requesterId = $requester instanceof Person ? $requester->getId() : null;
        $data->requesterLabel = $requester instanceof Person ? (string) $requester : trim((string) $data->lastName.' '.(string) $data->firstName);

        $organization = $step->get('organization')->getData();
        $data->organizationId = $organization instanceof Organization ? $organization->getId() : null;
        $data->organizationLabel = $organization instanceof Organization ? (string) $organization->getName() : trim((string) $data->organizationName);

        $representative = $step->get('representative')->getData();
        $data->representativeId = $representative instanceof Person ? $representative->getId() : null;
        $data->representativeLabel = $representative instanceof Person ? (string) $representative : trim((string) $data->representativeLastName.' '.(string) $data->representativeFirstName);

        if ($data->requesterKind === 'individual') {
            $this->requirePerson($step, 'personMode', 'requester', 'lastName', 'documentNumber', $data->personMode, $data->requesterId, $data->lastName, $data->documentNumber);
        }
        if ($data->requesterKind === 'organization') {
            if ($data->organizationMode === 'existing' && $data->organizationId === null) {
                $step->get('organization')->addError(new FormError('Sélectionnez une organisation enregistrée.'));
            }
            if ($data->organizationMode === 'new' && trim((string) $data->organizationName) === '') {
                $step->get('organizationName')->addError(new FormError('Le nom de l’organisation est requis.'));
            }
            if ($data->organizationMode === 'new' && !$data->organizationType instanceof OrganizationTypeEnum) {
                $step->get('organizationType')->addError(new FormError('Le type d’organisation est requis.'));
            }
            $this->requirePerson($step, 'representativeMode', 'representative', 'representativeLastName', 'representativeDocumentNumber', $data->representativeMode, $data->representativeId, $data->representativeLastName, $data->representativeDocumentNumber);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => 'Demandeur']);
    }

    private function requirePerson(FormInterface $form, string $modeField, string $existingField, string $nameField, string $numberField, string $mode, ?int $id, ?string $name, ?string $number): void
    {
        if ($mode === 'existing' && $id === null) {
            $form->get($existingField)->addError(new FormError('Sélectionnez une personne enregistrée.'));
        }
        if ($mode === 'new' && trim((string) $name) === '') {
            $form->get($nameField)->addError(new FormError('Le nom est requis.'));
        }
        if ($mode === 'new' && trim((string) $number) === '') {
            $form->get($numberField)->addError(new FormError('Le numéro de pièce est requis.'));
        }
    }
}
