<?php

namespace App\Form\Admin;

use App\Entity\Role;
use App\Service\Admin\RoleCatalog;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Rôles attribués à un utilisateur, groupés par module.
 *
 * Options : `groups` ({@see RoleCatalog::groups()}) et `allow_privileged`
 * (super administrateur). Sans ce droit, les rôles d'administration sont
 * affichés désactivés ; le service refuse de toute façon leur modification.
 */
final class UserRolesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = [];
        foreach ($options['groups'] as $group) {
            foreach ($group['roles'] as $role) {
                $choices[$group['label']][(string) $role->getName()] = $role;
            }
        }

        $builder->add('roles', ChoiceType::class, [
            'label' => false,
            'choices' => $choices,
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'choice_value' => static fn (?Role $role): string => (string) $role?->getId(),
            'choice_attr' => static fn (Role $role): array => [
                'data-code' => (string) $role->getCode(),
                'title' => (string) $role->getCode(),
            ] + (!$options['allow_privileged'] && RoleCatalog::isPrivileged((string) $role->getCode()) ? ['disabled' => 'disabled'] : []),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('groups');
        $resolver->setDefaults(['allow_privileged' => false]);
        $resolver->setAllowedTypes('allow_privileged', 'bool');
    }
}
