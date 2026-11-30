<?php

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ouverture d'un compte pour un employé : e-mail de connexion, mot de passe
 * provisoire et rôles initiaux. Options : celles de {@see UserRolesType}.
 */
final class UserAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail de connexion',
                'constraints' => [
                    new Assert\NotBlank(message: 'L’adresse e-mail est requise.'),
                    new Assert\Email(message: 'L’adresse e-mail n’est pas valide.'),
                    new Assert\Length(max: 180),
                ],
                'attr' => ['maxlength' => 180, 'autocomplete' => 'off', 'placeholder' => 'prenom.nom@presidency.gov.mg'],
            ])
            ->add('password', RepeatedType::class, PasswordResetType::passwordField())
            ->add('access', UserRolesType::class, [
                'label' => 'Rôles',
                'groups' => $options['groups'],
                'allow_privileged' => $options['allow_privileged'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('groups');
        $resolver->setDefaults(['allow_privileged' => false]);
    }
}
