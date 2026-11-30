<?php

namespace App\Form\Admin;

use App\Service\Admin\SequenceAdministration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Format et compteur d'une séquence. Les séquences elles-mêmes sont fixées
 * par l'application (voir SequenceGenerator) : ni création ni renommage.
 */
final class SequenceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('format', TextType::class, [
                'label' => 'Format',
                'help' => $options['format_help'],
                'constraints' => [new Assert\Callback(static function (?string $format, ExecutionContextInterface $context): void {
                    if (($error = SequenceAdministration::formatError($format)) !== null) {
                        $context->addViolation($error);
                    }
                })],
                'attr' => ['maxlength' => 255, 'placeholder' => 'ex. %05d'],
            ])
            ->add('number', IntegerType::class, [
                'label' => 'Dernier numéro attribué',
                'help' => 'Le prochain numéro sera ce nombre + 1. Le compteur ne peut pas reculer.',
                'constraints' => [new Assert\NotNull(message: 'Le compteur est requis.'), new Assert\PositiveOrZero()],
                'attr' => ['min' => $options['minimum'], 'placeholder' => '0'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'minimum' => 0,
            'format_help' => 'Un seul emplacement pour le numéro : %d, ou %05d pour 5 chiffres avec zéros.',
        ]);
        $resolver->setAllowedTypes('minimum', 'int');
        $resolver->setAllowedTypes('format_help', 'string');
    }
}
