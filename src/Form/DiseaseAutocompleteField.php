<?php

namespace App\Form;

use App\Entity\Disease;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

/** Sélection avec recherche de plusieurs maladies. */
#[AsEntityAutocompleteField]
class DiseaseAutocompleteField extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Disease::class,
            'placeholder' => 'Rechercher et choisir une ou plusieurs maladies',
            'choice_label' => 'name',
            'searchable_fields' => ['name'],
            'multiple' => true,
            'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('d')
                ->andWhere('d.active = true')
                ->orderBy('d.name', 'ASC'),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
