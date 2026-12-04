<?php

namespace App\Controller\Sms;

use App\Entity\Doctor;
use App\Entity\Employee;
use App\Form\DoctorType;
use App\Repository\DoctorRepository;
use App\Security\SmsVoter;
use App\Service\Sms\CurrentDoctor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted(SmsVoter::DOCTORS)]
#[Route('/sms/doctors', name: 'sms_doctors_')]
final class DoctorController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DoctorRepository $doctors,
        private readonly CurrentDoctor $currentDoctor,
    ) {
    }

    #[Route('/', name: 'index')]
    public function index(): Response
    {
        $list = $this->doctors->createQueryBuilder('d')
            ->innerJoin('d.employee', 'e')->addSelect('e')
            ->innerJoin('e.person', 'p')->addSelect('p')
            ->leftJoin('e.department', 'dep')->addSelect('dep')
            ->orderBy('d.active', 'DESC')
            ->addOrderBy('p.lastName', 'ASC')
            ->addOrderBy('p.firstName', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('sms/doctor/index.html.twig', [
            'doctors' => $list,
            'current' => $this->currentDoctor->get(),
        ]);
    }

    #[Route('/new', name: 'new')]
    public function new(Request $request): Response
    {
        $doctor = new Doctor();
        $form = $this->createForm(DoctorType::class, $doctor, ['with_employee' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $employee = $form->get('employee')->getData();

            if (!$employee instanceof Employee) {
                $form->get('employee')->addError(new FormError('Sélectionnez un employé.'));
            } elseif ($this->doctors->findOneBy(['employee' => $employee]) !== null) {
                $form->get('employee')->addError(new FormError('Cet employé est déjà enregistré comme médecin.'));
            } else {
                $doctor->setEmployee($employee);
                $this->em->persist($doctor);
                $this->em->flush();

                $this->addFlash('success', 'Médecin ajouté : il a désormais accès au Service Médico-Social avec son compte.');

                return $this->redirectToRoute('sms_doctors_index');
            }
        }

        return $this->render('sms/doctor/form.html.twig', [
            'form' => $form,
            'title' => 'Ajouter un médecin',
            'doctor' => null,
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(Doctor $doctor, Request $request): Response
    {
        $form = $this->createForm(DoctorType::class, $doctor);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // On ne se retire pas soi-même l'accès : on risquerait de se verrouiller hors du module.
            if ($doctor->getId() === $this->currentDoctor->get()?->getId() && !$doctor->isActive()) {
                $form->get('active')->addError(new FormError('Vous ne pouvez pas vous désactiver vous-même.'));
            } else {
                $this->em->flush();
                $this->addFlash('success', 'Modification enregistrée');

                return $this->redirectToRoute('sms_doctors_index');
            }
        }

        return $this->render('sms/doctor/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier le médecin',
            'doctor' => $doctor,
        ]);
    }

    #[Route('/{id<\d+>}/toggle', name: 'toggle', methods: ['POST'])]
    public function toggle(Doctor $doctor, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('toggle_doctor_' . $doctor->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } elseif ($doctor->getId() === $this->currentDoctor->get()?->getId()) {
            $this->addFlash('danger', 'Vous ne pouvez pas vous désactiver vous-même.');
        } else {
            $doctor->setActive(!$doctor->isActive());
            $this->em->flush();

            $this->addFlash('success', $doctor->isActive() ? 'Médecin réactivé' : 'Médecin désactivé : il n’a plus accès au SMS');
        }

        return $this->redirectToRoute('sms_doctors_index');
    }
}
