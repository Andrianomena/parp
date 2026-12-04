<?php

namespace App\Controller\Sms;

use App\Entity\ConfidentialMedicalInformation;
use App\Entity\MedicalHistory;
use App\Entity\MedicalInformation;
use App\Entity\Person;
use App\Enum\MedicalAccessAction;
use App\Form\ConfidentialMedicalInformationType;
use App\Form\MedicalHistoryFormType;
use App\Form\MedicalInformationType;
use App\Security\MedicalConfidentialVoter;
use App\Service\Sms\CurrentDoctor;
use App\Service\Sms\MedicalAccessLogger;
use App\Service\Sms\PatientProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Security\SmsVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted(SmsVoter::VIEW)]
#[Route('/sms/patients/{id<\d+>}', name: 'sms_patients_record_')]
final class PatientRecordController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PatientProvider $patients,
        private readonly CurrentDoctor $currentDoctor,
        private readonly MedicalAccessLogger $accessLogger,
    ) {
    }


    #[IsGranted(SmsVoter::CREATE)]
    #[Route('/information/new', name: 'information_new')]
    public function informationNew(#[MapEntity(id: 'id')] Person $person, Request $request): Response
    {
        $this->assertPatient($person);
        $record = (new MedicalInformation())->setPerson($person)->setDoctor($this->currentDoctor->get());

        return $this->handle($request, $person, $record, MedicalInformationType::class, 'Nouvelles informations médicales', 'fa-heart-pulse', 'information', true);
    }

    #[IsGranted(SmsVoter::EDIT)]
    #[Route('/information/{recordId<\d+>}/edit', name: 'information_edit')]
    public function informationEdit(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] MedicalInformation $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->handle($request, $person, $record, MedicalInformationType::class, 'Modifier les informations médicales', 'fa-heart-pulse', 'information', false);
    }

    #[IsGranted(SmsVoter::DELETE)]
    #[Route('/information/{recordId<\d+>}/delete', name: 'information_delete', methods: ['POST'])]
    public function informationDelete(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] MedicalInformation $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->remove($request, $person, $record, 'information', 'Informations médicales supprimées');
    }


    #[IsGranted(SmsVoter::CREATE)]
    #[Route('/history/new', name: 'history_new')]
    public function historyNew(#[MapEntity(id: 'id')] Person $person, Request $request): Response
    {
        $this->assertPatient($person);
        $record = (new MedicalHistory())->setPerson($person)->setDoctor($this->currentDoctor->get());

        return $this->handle($request, $person, $record, MedicalHistoryFormType::class, 'Nouvel antécédent', 'fa-notes-medical', 'history', true);
    }

    #[IsGranted(SmsVoter::EDIT)]
    #[Route('/history/{recordId<\d+>}/edit', name: 'history_edit')]
    public function historyEdit(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] MedicalHistory $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->handle($request, $person, $record, MedicalHistoryFormType::class, 'Modifier l’antécédent', 'fa-notes-medical', 'history', false);
    }

    #[IsGranted(SmsVoter::DELETE)]
    #[Route('/history/{recordId<\d+>}/delete', name: 'history_delete', methods: ['POST'])]
    public function historyDelete(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] MedicalHistory $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->remove($request, $person, $record, 'history', 'Antécédent supprimé');
    }


    #[IsGranted(MedicalConfidentialVoter::VIEW)]
    #[IsGranted(SmsVoter::CREATE)]
    #[Route('/confidential/new', name: 'confidential_new')]
    public function confidentialNew(#[MapEntity(id: 'id')] Person $person, Request $request): Response
    {
        $this->assertPatient($person);
        $record = (new ConfidentialMedicalInformation())->setPerson($person)->setDoctor($this->currentDoctor->get());

        return $this->handle($request, $person, $record, ConfidentialMedicalInformationType::class, 'Nouvelle information confidentielle', 'fa-user-lock', 'confidential', true);
    }

    #[IsGranted(MedicalConfidentialVoter::VIEW)]
    #[IsGranted(SmsVoter::EDIT)]
    #[Route('/confidential/{recordId<\d+>}/edit', name: 'confidential_edit')]
    public function confidentialEdit(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] ConfidentialMedicalInformation $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->handle($request, $person, $record, ConfidentialMedicalInformationType::class, 'Modifier l’information confidentielle', 'fa-user-lock', 'confidential', false);
    }

    #[IsGranted(MedicalConfidentialVoter::VIEW)]
    #[IsGranted(SmsVoter::DELETE)]
    #[Route('/confidential/{recordId<\d+>}/delete', name: 'confidential_delete', methods: ['POST'])]
    public function confidentialDelete(
        #[MapEntity(id: 'id')] Person $person,
        #[MapEntity(id: 'recordId')] ConfidentialMedicalInformation $record,
        Request $request,
    ): Response {
        $this->assertOwned($person, $record->getPerson());

        return $this->remove($request, $person, $record, 'confidential', 'Information confidentielle supprimée');
    }


    private function assertPatient(Person $person): void
    {
        if ($this->patients->profileOf($person) === null) {
            throw $this->createNotFoundException('Cette personne n’est pas un patient.');
        }
    }

    private function assertOwned(Person $person, ?Person $owner): void
    {
        if ($owner === null || $owner->getId() !== $person->getId()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @param class-string $formType
     */
    private function handle(Request $request, Person $person, object $record, string $formType, string $title, string $icon, string $tab, bool $isNew): Response
    {
        $form = $this->createForm($formType, $record);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($isNew) {
                $this->em->persist($record);
            }
            $this->em->flush();

            $this->accessLogger->log($isNew ? MedicalAccessAction::CREATE : MedicalAccessAction::UPDATE, $person);
            $this->addFlash('success', $isNew ? 'Enregistré' : 'Modification enregistrée');

            return $this->redirectToRoute('sms_patients_show', ['id' => $person->getId(), '_fragment' => $tab]);
        }

        return $this->render('sms/patient/record_form.html.twig', [
            'person' => $person,
            'form' => $form,
            'title' => $title,
            'icon' => $icon,
            'tab' => $tab,
        ]);
    }

    private function remove(Request $request, Person $person, object $record, string $tab, string $message): Response
    {
        if (!$this->isCsrfTokenValid('delete_' . $tab . '_' . $record->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } else {
            $this->em->remove($record);
            $this->em->flush();

            $this->accessLogger->log(MedicalAccessAction::DELETE, $person);
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('sms_patients_show', ['id' => $person->getId(), '_fragment' => $tab]);
    }
}
