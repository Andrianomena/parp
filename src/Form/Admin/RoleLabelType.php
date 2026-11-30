<?php

namespace App\Form\Admin;

use App\Entity\Role;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Libellé d'un rôle. Le code, utilisé par l'application, n'est pas modifiable. */
final class RoleLabelType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Libellé',
            'constraints' => [new Assert\NotBlank(message: 'Le libellé est requis.', normalizer: 'trim'), new Assert\Length(max: 60)],
            'attr' => ['maxlength' => 60, 'placeholder' => 'Libellé affiché du rôle'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Role::class]);
    }
}
