<?php

namespace App\Form;

use App\Enum\GenderEnum;
use App\Service\Audience\AudienceDirectoryCompletion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Complétion par l'accueil des champs encore vides d'une fiche Person.
 *
 * Seuls les champs listés dans l'option `fields` sont proposés : un champ déjà
 * renseigné sur la fiche n'apparaît pas et ne peut donc pas être écrasé.
 */
final class AudiencePersonCompletionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $labels = AudienceDirectoryCompletion::PERSON_FIELDS;
        $text = static fn (int $max, array $attr = []): array => [
            'required' => false,
            'constraints' => [new Assert\Length(max: $max)],
            'attr' => ['class' => 'form-control', 'maxlength' => $max] + $attr,
        ];
        $date = static fn (array $constraints = [], array $attr = []): array => [
            'required' => false,
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'constraints' => $constraints,
            'attr' => ['class' => 'form-control'] + $attr,
        ];
        $past = static fn (string $message): array => [new Assert\LessThanOrEqual('today', message: $message)];

        $definitions = [
            'firstName' => [TextType::class, $text(60, ['placeholder' => 'Prénom(s)'])],
            'gender' => [EnumType::class, [
                'class' => GenderEnum::class,
                'required' => false,
                'placeholder' => 'Non renseigné',
                'choice_label' => static fn (GenderEnum $gender): string => $gender->label(),
                'attr' => ['class' => 'form-select'],
            ]],
            'birthDate' => [DateType::class, $date($past('La date de naissance ne peut pas être dans le futur.'), ['max' => $today])],
            'birthPlace' => [TextType::class, $text(60, ['placeholder' => 'Lieu de naissance'])],
            'identityDocumentDate' => [DateType::class, $date($past('La date de délivrance ne peut pas être dans le futur.'), ['max' => $today])],
            'identityDocumentPlace' => [TextType::class, $text(100, ['placeholder' => 'Lieu de délivrance'])],
            'identityDocumentExpiryDate' => [DateType::class, $date()],
            'identityDocumentIssuingAuthority' => [TextType::class, $text(150, ['placeholder' => 'Autorité ayant délivré la pièce'])],
            'email' => [EmailType::class, ['constraints' => [new Assert\Email(message: 'L’adresse e-mail n’est pas valide.'), new Assert\Length(max: 140)]] + $text(140, ['placeholder' => 'Adresse e-mail'])],
            'phone' => [TelType::class, $text(30, ['placeholder' => 'Numéro de téléphone'])],
            'address' => [TextType::class, $text(200, ['placeholder' => 'Adresse postale'])],
        ];

        foreach ($options['fields'] as $field) {
            [$type, $fieldOptions] = $definitions[$field];
            $builder->add($field, $type, ['label' => $labels[$field]] + $fieldOptions);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['fields' => []]);
        $resolver->setAllowedTypes('fields', 'string[]');
        $resolver->setAllowedValues('fields', static fn (array $fields): bool => [] === array_diff($fields, array_keys(AudienceDirectoryCompletion::PERSON_FIELDS)));
    }
}
