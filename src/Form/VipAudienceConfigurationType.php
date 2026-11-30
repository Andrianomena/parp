<?php

namespace App\Form;

use App\Entity\Employee;
use App\Entity\Vip;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class VipAudienceConfigurationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom du VIP',
                'constraints' => [
                    new Assert\NotBlank(message: 'Le nom du VIP est requis.', normalizer: 'trim'),
                    new Assert\Length(max: 180)
                ],
                'attr' => ['maxlength' => 180, 'placeholder' => 'Nom du VIP (ex. Président de la République)'],
            ])
            ->add('audienceDecisionMaker', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé chargé des décisions',
                'placeholder' => 'Sélectionnez un employé',
                'constraints' => [
                    new Assert\NotNull(message: 'Sélectionnez l’employé chargé des décisions.')
                ],
                'help' => 'Seuls les employés actifs disposant d’un compte et d’une adresse e-mail sont proposés.',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'VIP actif',
                'required' => false,
                'help' => 'Seuls les VIP actifs sont proposés dans les demandes d’audience. Les demandes déjà reçues restent traitées par le décisionnaire.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Vip::class]);
    }
}
