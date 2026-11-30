<?php

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Nouveau mot de passe provisoire défini par l'administrateur. */
final class PasswordResetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', RepeatedType::class, self::passwordField());
    }

    /** Champ partagé avec l'ouverture de compte. */
    public static function passwordField(): array
    {
        return [
            'type' => PasswordType::class,
            'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
            'first_options' => [
                'label' => 'Mot de passe provisoire',
                'attr' => ['autocomplete' => 'new-password', 'placeholder' => '12 caractères minimum'],
                'help' => 'Au moins 12 caractères. Communiquez-le à l’utilisateur par un canal sûr.',
            ],
            'second_options' => [
                'label' => 'Confirmation',
                'attr' => ['autocomplete' => 'new-password', 'placeholder' => 'Saisissez à nouveau le mot de passe'],
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'Le mot de passe est requis.'),
                new Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.'),
                new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop faible : mélangez lettres, chiffres et symboles.'),
            ],
        ];
    }
}
