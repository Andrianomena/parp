<?php

namespace App\Form;

use App\Entity\Person;
use App\Service\Sms\PatientProvider;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

#[AsEntityAutocompleteField]
class SinglePatientAutocompleteField extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Person::class,
            'placeholder' => 'Rechercher un patient (nom, prénom ou numéro d’identité)',
            'choice_label' => fn (Person $person) => mb_trim(sprintf('%s %s', $person->getLastName(), $person->getFirstName())),
            'searchable_fields' => [
                'lastName',
                'firstName',
                'identityDocumentNumber',
            ],
            'multiple' => false,
            'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('p')
                ->andWhere('(' . PatientProvider::PATIENT_CONDITION . ')')
                ->orderBy('p.lastName', 'ASC')->addOrderBy('p.firstName', 'ASC'),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
