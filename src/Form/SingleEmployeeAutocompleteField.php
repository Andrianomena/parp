<?php

namespace App\Form;

use App\Entity\Employee;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

#[AsEntityAutocompleteField]
class SingleEmployeeAutocompleteField extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Employee::class,
            'placeholder' => 'Saisir un nom, un prénom ou un numéro d’identité',
            'choice_label' => fn(Employee $employee) => mb_trim(
                sprintf(
                    "%s %s",
                    $employee->getPerson()?->getLastName(),
                    $employee->getPerson()?->getFirstName(),
                )
            ),
            'searchable_fields' => [
                'person.lastName',
                'person.firstName',
                'person.identityDocumentNumber',
            ],
            'multiple' => false,
            'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('e')
                    ->join('e.person', 'p')->addSelect('p')
                    ->andWhere('e.status = :active')->setParameter('active', UserStatusEnum::ACTIVE)
                    ->orderBy('p.lastName', 'ASC')->addOrderBy('p.firstName', 'ASC'),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
