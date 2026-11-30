<?php

namespace App\Form\Flow;

use App\Form\Data\AudienceRequestFlowData;
use App\Form\Data\AudienceStoredFile;
use App\Form\Data\PublicAudienceFlowData;
use App\Service\Audience\AudienceAttachmentStorage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class AudienceRequestDocumentsType extends AbstractType implements FlowStepHooksInterface
{
    public function __construct(private readonly AudienceAttachmentStorage $storage)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('uploads', FileType::class, [
                'mapped' => false,
                'multiple' => true,
                'required' => false,
                'label' => 'Ajouter des documents',
                'help' => 'PDF, JPG ou PNG. 5 fichiers maximum, 5 Mo par fichier.',
                'constraints' => [
                    new Assert\All([
                        new Assert\File(
                            maxSize: AudienceAttachmentStorage::MAX_SIZE,
                            mimeTypes: AudienceAttachmentStorage::MIME_TYPES,
                            mimeTypesMessage: 'Formats acceptés : PDF, JPG et PNG.',
                        ),
                    ]),
                ],
                'attr' => ['class' => 'form-control', 'accept' => '.pdf,.jpg,.jpeg,.png'],
            ]);
    }

    public function onFlowDataSet(FormInterface $step, object $data): void
    {
        if (!$this->holdsDocuments($data) || $data->documents === []) {
            return;
        }
        $choices = [];
        foreach ($data->documents as $document) {
            $choices[$document->originalName] = $document->storedName;
        }
        $step->add('removedDocuments', ChoiceType::class, [
            'mapped' => false,
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'label' => 'Retirer un document déjà ajouté',
            'choices' => $choices,
        ]);
    }

    public function onFlowSubmitted(FormInterface $step, object $data): void
    {
        // Appelé après la validation : un fichier refusé par les contraintes
        // (taille, format) n'est jamais conservé.
        if (!$this->holdsDocuments($data) || !$step->isValid()) {
            return;
        }

        if ($step->has('removedDocuments')) {
            $removed = $step->get('removedDocuments')->getData() ?? [];
            $data->documents = array_values(array_filter(
                $data->documents,
                function (AudienceStoredFile $file) use ($removed): bool {
                    if (!in_array($file->storedName, $removed, true)) {
                        return true;
                    }
                    $this->storage->discard($file);

                    return false;
                },
            ));
        }

        $uploads = $step->get('uploads')->getData() ?? [];
        if (!is_array($uploads)) {
            $uploads = $uploads instanceof UploadedFile ? [$uploads] : [];
        }
        if (count($data->documents) + count($uploads) > AudienceAttachmentStorage::MAX_FILES) {
            $step->get('uploads')->addError(new FormError('Vous pouvez joindre au maximum 5 fichiers.'));

            return;
        }
        foreach ($uploads as $upload) {
            if ($upload instanceof UploadedFile) {
                $data->documents[] = $this->storage->keep($upload);
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['inherit_data' => true, 'label' => 'Documents']);
    }

    private function holdsDocuments(mixed $data): bool
    {
        return $data instanceof AudienceRequestFlowData || $data instanceof PublicAudienceFlowData;
    }
}
