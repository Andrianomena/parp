<?php

namespace App\Twig\Components;

use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;

/**
 * Fait avancer un FormFlow depuis un LiveComponent.
 *
 * Le bouton cliqué n’est pas confié à submit() : LiveComponent soumet les valeurs
 * directement, puis le curseur est déplacé explicitement.
 */
trait FormFlowNavigationTrait
{
    #[LiveAction]
    public function navigate(#[LiveArg] string $button): ?Response
    {
        $form = $this->flowForm();
        if ($button === 'back') {
            $form->movePrevious();
            $this->showFlowStep($form->newStepForm());

            return null;
        }
        if ($button === 'reset') {
            $form->reset();
            $this->showFlowStep($form->newStepForm());

            return null;
        }

        $this->mergeUploadedFiles();
        $this->submitForm();
        $form = $this->flowForm();
        if ($button === 'finish' || !$form->getCursor()->canMoveNext()) {
            $response = $this->finishFlow($form);
            if ($response instanceof Response) {
                $form->reset();
            }

            return $response;
        }

        $form->moveNext();
        $this->showFlowStep($form->newStepForm());

        return null;
    }

    abstract protected function finishFlow(FormFlowInterface $form): ?Response;

    abstract protected function currentRequest(): ?Request;

    private function flowForm(): FormFlowInterface
    {
        $form = $this->getForm();
        if (!$form instanceof FormFlowInterface) {
            throw new \LogicException('Le formulaire doit être un FormFlow.');
        }

        return $form;
    }

    private function showFlowStep(FormInterface $form): void
    {
        $this->form = $form;
        $this->formView = null;
        $this->isValidated = false;
        $this->validatedFields = [];
        $this->shouldAutoSubmitForm = false;
        $this->formValues = $this->extractFormValues($this->getFormView());
    }

    private function mergeUploadedFiles(): void
    {
        $request = $this->currentRequest();
        $files = $request?->files->get($this->getFormName());
        if (!is_array($files)) {
            return;
        }
        $this->formValues = $this->mergeFileValues($this->formValues, $files);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $files
     *
     * @return array<string, mixed>
     */
    private function mergeFileValues(array $values, array $files): array
    {
        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFile) {
                if (UPLOAD_ERR_NO_FILE !== $file->getError()) {
                    $values[$key] = $file;
                }
                continue;
            }
            if (is_array($file)) {
                $current = is_array($values[$key] ?? null) ? $values[$key] : [];
                $values[$key] = $this->mergeFileValues($current, $file);
            }
        }

        return $values;
    }
}
