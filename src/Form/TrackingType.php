<?php

namespace App\Form;

use App\Service\Doleance\TrackingCode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class TrackingType extends AbstractType
{
    public const CODE_PATTERN = TrackingCode::PATTERN;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'Code de suivi',
            'attr' => [
                'placeholder' => 'DOL-20261029-A1B2C3',
                'autocomplete' => 'off',
                'autocapitalize' => 'characters',
                'spellcheck' => 'false',
            ],
            'constraints' => [
                new NotBlank(message: 'Veuillez saisir votre code de suivi.'),
                new Regex(
                    pattern: TrackingCode::PATTERN,
                    message: TrackingCode::INVALID_MESSAGE,
                ),
            ],
        ]);
    }
}
