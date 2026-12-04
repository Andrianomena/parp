<?php

namespace App\Form;

use App\Entity\Consultation;
use App\Entity\Doctor;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ConsultationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('patient', SinglePatientAutocompleteField::class, [
                'label' => 'Patient',
                'required' => true,
                'disabled' => $options['lock_patient'],
            ])
            ->add('doctor', EntityType::class, [
                'class' => Doctor::class,
                'label' => 'Médecin',
                'required' => false,
                'disabled' => $options['lock_doctor'],
                'placeholder' => 'Sélectionner un médecin',
                'choice_label' => fn (Doctor $doctor) => $doctor->getFullName(),
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('d')
                    ->innerJoin('d.employee', 'e')->addSelect('e')
                    ->innerJoin('e.person', 'p')->addSelect('p')
                    ->andWhere('d.active = true')
                    ->orderBy('p.lastName', 'ASC'),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('consultedAt', DateTimeType::class, [
                'label' => 'Date et heure de la consultation',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('returnDate', DateType::class, [
                'label' => 'Date de retour (contrôle)',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('diseases', DiseaseAutocompleteField::class, [
                'label' => 'Maladies diagnostiquées',
                'required' => false,
            ])
            ->add('diagnosis', TextareaType::class, [
                'label' => 'Observations / diagnostic complémentaire',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 3],
            ])
            ->add('treatment', TextareaType::class, [
                'label' => 'Traitement',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 3],
            ])
            ->add('treatmentNotes', TextareaType::class, [
                'label' => 'Notes sur le traitement',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 3],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Consultation::class,
            'lock_patient' => false,
            'lock_doctor' => false,
        ]);
        $resolver->setAllowedTypes('lock_patient', 'bool');
        $resolver->setAllowedTypes('lock_doctor', 'bool');
    }
}
