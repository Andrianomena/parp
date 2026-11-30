<?php

namespace App\Form;

use App\Entity\TimeOff;
use App\Enum\TimeOffCategoryEnum;
use App\Enum\TimeOffTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TimeOffType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TimeOffCategoryEnum $category */
        $category = $options['category'];

        // En libre-service, l'employé est celui connecté : il n'est pas choisi dans le formulaire.
        if ($options['with_employee']) {
            $builder->add('employee', SingleEmployeeAutocompleteField::class, [
                'label' => 'Employé',
                'required' => true,
            ]);
        }

        $builder
            ->add('type', EnumType::class, [
                'class' => TimeOffTypeEnum::class,
                'choices' => $category->types(),
                'choice_label' => static fn (TimeOffTypeEnum $type): string => $type->label(),
                'label' => 'Type',
                'placeholder' => 'Sélectionner un type',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('startDate', DateType::class, [
                'label' => $category === TimeOffCategoryEnum::PERMISSION ? 'Date' : 'Du',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ]);

        if ($category === TimeOffCategoryEnum::PERMISSION) {
            $builder
                ->add('startTime', TimeType::class, [
                    'label' => 'De',
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'attr' => ['class' => 'form-control'],
                ])
                ->add('endTime', TimeType::class, [
                    'label' => 'À',
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'attr' => ['class' => 'form-control'],
                ]);
        } else {
            $builder->add('endDate', DateType::class, [
                'label' => 'Au (inclus)',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => ['class' => 'form-control'],
            ]);
        }

        $builder->add('reason', TextareaType::class, [
            'label' => $category === TimeOffCategoryEnum::ABSENCE ? 'Motif / circonstances' : 'Motif',
            'required' => false,
            'attr' => ['class' => 'form-control', 'rows' => 3, 'maxlength' => 500],
        ]);

        // Une permission porte sur une seule journée : la date de fin suit la date de début.
        if ($category === TimeOffCategoryEnum::PERMISSION) {
            $builder->addEventListener(
                \Symfony\Component\Form\FormEvents::POST_SUBMIT,
                static function (\Symfony\Component\Form\FormEvent $event): void {
                    $timeOff = $event->getData();
                    if ($timeOff instanceof TimeOff) {
                        $timeOff->setEndDate($timeOff->getStartDate());
                    }
                },
                10,
            );
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TimeOff::class,
            'with_employee' => true,
        ]);
        $resolver->setRequired('category');
        $resolver->setAllowedTypes('category', TimeOffCategoryEnum::class);
    }
}
