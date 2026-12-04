<?php

namespace App\Controller\Sms;

use App\Entity\Person;
use App\Enum\MedicalAccessAction;
use App\Repository\ConfidentialMedicalInformationRepository;
use App\Repository\ConsultationRepository;
use App\Repository\MedicalHistoryRepository;
use App\Repository\MedicalInformationRepository;
use App\Security\MedicalConfidentialVoter;
use App\Service\Sms\MedicalAccessLogger;
use App\Service\Sms\PatientProvider;
use Knp\Component\Pager\PaginatorInterface;
use App\Security\SmsVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(SmsVoter::VIEW)]
#[Route('/sms/patients', name: 'sms_patients_')]
final class PatientController extends AbstractController
{
    public function __construct(
        private readonly PatientProvider $patients,
        private readonly MedicalAccessLogger $accessLogger,
    ) {
    }

    #[Route('/', name: 'index')]
    public function index(Request $request, PaginatorInterface $paginator): Response
    {
        $search = trim((string) $request->query->get('q', ''));

        $pagination = $paginator->paginate(
            $this->patients->searchQueryBuilder($search),
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 12)
        );

        $profiles = [];
        foreach ($pagination as $person) {
            $profiles[$person->getId()] = $this->patients->profileOf($person);
        }

        return $this->render('sms/patient/index.html.twig', [
            'pagination' => $pagination,
            'profiles' => $profiles,
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show')]
    public function show(
        Person $person,
        ConsultationRepository $consultations,
        MedicalInformationRepository $informations,
        MedicalHistoryRepository $histories,
        ConfidentialMedicalInformationRepository $confidentials,
    ): Response {
        $profile = $this->patients->profileOf($person);
        if ($profile === null) {
            throw $this->createNotFoundException('Cette personne n’est pas un patient.');
        }

        $this->accessLogger->log(MedicalAccessAction::READ, $person);

        $others = array_values(array_filter(
            $this->patients->familyOf($person),
            static fn (array $member) => $member['person']->getId() !== $person->getId()
        ));
        $relations = [];
        foreach ($others as $member) {
            $relations[$member['person']->getId()] = $member['category'];
        }

        return $this->render('sms/patient/show.html.twig', [
            'person' => $person,
            'profile' => $profile,
            'informations' => $informations->findByPerson($person),
            'histories' => $histories->findBy(['person' => $person], ['active' => 'DESC', 'createdAt' => 'DESC']),
            'confidentials' => $this->isGranted(MedicalConfidentialVoter::VIEW) ? $confidentials->findByPerson($person) : [],
            'consultations' => $consultations->findByPatient($person),
            'family_members' => $others,
            'family_relations' => $relations,
            'family_history' => $consultations->findByPatients(array_map(static fn (array $m) => $m['person'], $others), 30),
        ]);
    }
}
