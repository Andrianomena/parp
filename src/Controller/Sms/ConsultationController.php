<?php

namespace App\Controller\Sms;

use App\Entity\Consultation;
use App\Entity\Person;
use App\Enum\MedicalAccessAction;
use App\Form\ConsultationType;
use App\Repository\ConsultationRepository;
use App\Repository\DiseaseRepository;
use App\Repository\DoctorRepository;
use App\Repository\MedicalHistoryRepository;
use App\Repository\MedicalInformationRepository;
use App\Security\SmsVoter;
use App\Service\Sms\CurrentDoctor;
use App\Service\Sms\MedicalAccessLogger;
use App\Service\Sms\PatientProvider;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted(SmsVoter::VIEW)]
#[Route('/sms/consultations', name: 'sms_consultations_')]
final class ConsultationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PatientProvider $patients,
        private readonly CurrentDoctor $currentDoctor,
        private readonly MedicalAccessLogger $accessLogger,
        private readonly MedicalInformationRepository $informations,
        private readonly MedicalHistoryRepository $histories,
    ) {
    }

    #[Route('/', name: 'index')]
    public function index(
        Request $request,
        PaginatorInterface $paginator,
        ConsultationRepository $repository,
        DoctorRepository $doctors,
        DiseaseRepository $diseases,
    ): Response {
        $myDoctor = $this->currentDoctor->get();

        if ($myDoctor === null && !$this->isGranted(SmsVoter::MANAGE)) {
            throw $this->createAccessDeniedException('Les consultations sont réservées aux médecins du SMS.');
        }

        $doctorId = $request->query->getInt('doctor');
        $diseaseId = $request->query->getInt('disease');

        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'doctor' => $myDoctor ?? ($doctorId > 0 ? $doctors->find($doctorId) : null),
            'disease' => $diseaseId > 0 ? $diseases->find($diseaseId) : null,
            'from' => $this->parseDate($request->query->get('from')),
            'to' => $this->parseDate($request->query->get('to')),
        ];

        $pagination = $paginator->paginate(
            $repository->createFilteredQueryBuilder($filters),
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 12)
        );

        return $this->render('sms/consultation/index.html.twig', [
            'pagination' => $pagination,
            'doctors' => $doctors->findActive(),
            'diseases' => $diseases->findActive(),
            'own_only' => $myDoctor !== null,
        ]);
    }

    #[IsGranted(SmsVoter::CREATE)]
    #[Route('/new', name: 'new')]
    public function new(Request $request): Response
    {
        $myDoctor = $this->currentDoctor->get();
        if ($myDoctor === null) {
            throw $this->createAccessDeniedException('Seul un médecin du SMS peut enregistrer une consultation.');
        }

        $consultation = (new Consultation())
            ->setConsultedAt(new \DateTimeImmutable())
            ->setDoctor($myDoctor);

        $patientId = $request->query->getInt('patient');
        if ($patientId > 0) {
            $patient = $this->em->getRepository(Person::class)->find($patientId);
            if ($patient !== null && $this->patients->profileOf($patient) !== null) {
                $consultation->setPatient($patient);
            }
        }

        $form = $this->createForm(ConsultationType::class, $consultation, ['lock_doctor' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $consultation->setDoctor($myDoctor);
            $consultation->setDepartment($this->patients->departmentFor($consultation->getPatient()));

            $this->em->persist($consultation);
            $this->em->flush();

            $this->accessLogger->log(MedicalAccessAction::CREATE, $consultation->getPatient());
            $this->addFlash('success', 'Consultation enregistrée');

            return $this->redirectToRoute('sms_consultations_show', ['id' => $consultation->getId()]);
        }

        return $this->render('sms/consultation/new.html.twig', [
            'form' => $form,
            'recap' => $this->recap($consultation->getPatient()),
        ]);
    }

    
    #[IsGranted(SmsVoter::CREATE)]
    #[Route('/preview', name: 'preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        if ($this->currentDoctor->get() === null) {
            throw $this->createAccessDeniedException('Seul un médecin du SMS peut consulter cet aperçu.');
        }

        $patient = null;
        $patientId = $request->query->getInt('patient');
        if ($patientId > 0) {
            $person = $this->em->getRepository(Person::class)->find($patientId);
            if ($person !== null && $this->patients->profileOf($person) !== null) {
                $patient = $person;
                $this->accessLogger->log(MedicalAccessAction::READ, $patient);
            }
        }

        return $this->render('sms/consultation/_recap_panel.html.twig', [
            'recap' => $this->recap($patient),
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show')]
    public function show(Consultation $consultation): Response
    {
        $this->assertAccessible($consultation);

        $this->accessLogger->log(MedicalAccessAction::READ, $consultation->getPatient());

        return $this->render('sms/consultation/show.html.twig', [
            'consultation' => $consultation,
            'profile' => $consultation->getPatient() ? $this->patients->profileOf($consultation->getPatient()) : null,
        ]);
    }

    #[IsGranted(SmsVoter::EDIT)]
    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(Consultation $consultation, Request $request): Response
    {
        $this->assertAccessible($consultation);

        $form = $this->createForm(ConsultationType::class, $consultation, [
            'lock_patient' => true,
            'lock_doctor' => $this->currentDoctor->get() !== null,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();

            $this->accessLogger->log(MedicalAccessAction::UPDATE, $consultation->getPatient());
            $this->addFlash('success', 'Modification enregistrée');

            return $this->redirectToRoute('sms_consultations_show', ['id' => $consultation->getId()]);
        }

        return $this->render('sms/consultation/edit.html.twig', [
            'consultation' => $consultation,
            'form' => $form,
        ]);
    }

    #[IsGranted(SmsVoter::DELETE)]
    #[Route('/{id<\d+>}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(Consultation $consultation, Request $request): Response
    {
        $this->assertAccessible($consultation);

        if (!$this->isCsrfTokenValid('cancel_consultation_' . $consultation->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('sms_consultations_show', ['id' => $consultation->getId()]);
        }

        $consultation->setActive(false);
        $this->em->flush();

        $this->accessLogger->log(MedicalAccessAction::DELETE, $consultation->getPatient());
        $this->addFlash('success', 'Consultation annulée');

        return $this->redirectToRoute('sms_consultations_index');
    }

    private function assertAccessible(Consultation $consultation): void
    {
        if (!$consultation->isActive()) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(SmsVoter::CONSULTATION, $consultation, 'Cette consultation appartient à un autre médecin.');
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return \DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
    }

    private function recap(?Person $patient): ?array
    {
        if ($patient === null) {
            return null;
        }

        $informations = $this->informations->findByPerson($patient);

        return [
            'patient' => $patient,
            'profile' => $this->patients->profileOf($patient),
            'information' => $informations[0] ?? null,
            'informations' => array_slice($informations, 0, 3),
            'informations_total' => count($informations),
            'histories' => $this->histories->findActiveByPerson($patient),
        ];
    }
}
