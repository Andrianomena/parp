<?php

namespace App\Controller\Grh;

use App\Entity\Employee;
use App\Entity\Person;
use App\Form\EmployeeFamilyType;
use App\Form\EmployeeType;
use App\Form\FamilyMemberType;
use App\Repository\CareerEventRepository;
use App\Repository\EmployeeRepository;
use App\Repository\TimeOffRepository;
use App\Service\Grh\EmployeeManager;
use App\Service\Grh\LeaveBalanceCalculator;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/employees', name: 'grh_employees_')]
final class EmployeeController extends AbstractController
{
    public function __construct(
        private readonly EmployeeRepository $employeeRepository,
        private readonly CareerEventRepository $careerEvents,
        private readonly TimeOffRepository $timeOffs,
        private readonly LeaveBalanceCalculator $balances,
    ) {
    }

    #[Route('/', name: 'index')]
    public function index(
        Request $request,
        PaginatorInterface $paginator,
        EmployeeRepository $repository
    ): Response
    {
        $pagination = $paginator->paginate(
            $repository->searchQueryBuilder((string) $request->query->get('q', '')),
            max(1, $request->query->getInt('page', 1)),
            max(1, min(100, $request->query->getInt('limit', 12)))
        );

        return $this->render('grh/employee/index.html.twig', [
            'pagination' => $pagination,
        ]);
    }

    #[Route('/{id<\d+>}/photo', name: 'photo', methods: ['GET'])]
    public function photo(Employee $employee, Request $request): Response
    {
        $person = $employee->getPerson();
        $raw = $person?->getPhoto();

        if (is_resource($raw)) {
            if (stream_get_meta_data($raw)['seekable']) {
                rewind($raw);
            }
            $raw = stream_get_contents($raw);
        }

        if (!is_string($raw) || '' === $raw) {
            return $this->redirect('/images/avatar.jpg');
        }

        $response = new Response($raw, Response::HTTP_OK, [
            'Content-Type' => $person->getPhotoType() ?? 'image/jpeg',
        ]);
        $response->setEtag(md5($raw));
        $response->setPrivate();
        $response->setMaxAge(3600);
        $response->isNotModified($request);

        return $response;
    }

    #[Route('/new', name: 'new')]
    public function new(
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        $employee = new Employee();
        $form = $this->createForm(EmployeeType::class, $employee);
        $form->handleRequest($request);

        if($form->isSubmitted() && $form->isValid())
        {
            $manager->create($employee, $form->get('password')->getData());

            $this->addFlash('success', 'Employé enregistré.');

            return $this->redirectToRoute('grh_employees_show', [
                'id' => $employee->getId()
            ]);
        }

        return $this->render('grh/employee/new.html.twig', [
            'form' => $form,
            'employee' => $employee
        ]);
    }

    #[Route('/{id<\d+>}/show', name: 'show')]
    public function show(
        Employee $employee
    ): Response
    {
        return $this->renderShow($employee, $this->familyForm($employee), $this->childForm($employee));
    }

    #[Route('/{id<\d+>}/family', name: 'family', methods: ['POST'])]
    public function family(
        Employee $employee,
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        $form = $this->familyForm($employee);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->updateFamily(
                    $employee,
                    $form->get('spouseEmployeeRef')->getData(),
                    $form->get('spouse')->getData()
                );
                $this->addFlash('success', 'Situation familiale enregistrée.');

                return $this->redirectToRoute('grh_employees_show', ['id' => $employee->getId(), '_fragment' => 'family']);
            } catch (\DomainException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->renderShow($employee, $form, $this->childForm($employee), 'family', 'familyModal');
    }

    #[Route('/{id<\d+>}/children/add', name: 'child_add', methods: ['POST'])]
    public function addChild(
        Employee $employee,
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        $form = $this->childForm($employee);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->addChild($employee, $form->getData());
            $this->addFlash('success', 'Enfant ajouté.');

            return $this->redirectToRoute('grh_employees_show', ['id' => $employee->getId(), '_fragment' => 'family']);
        }

        return $this->renderShow($employee, $this->familyForm($employee), $form, 'family', 'childModal');
    }

    #[Route('/{id<\d+>}/children/{childId<\d+>}/remove', name: 'child_remove', methods: ['POST'])]
    public function removeChild(
        Employee $employee,
        int $childId,
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        $child = $employee->getChildren()->findFirst(static fn (int $key, Person $p): bool => $p->getId() === $childId);
        if (null === $child) {
            throw $this->createNotFoundException();
        }

        if ($this->isCsrfTokenValid('remove_child'.$childId, (string) $request->request->get('_token'))) {
            $manager->removeChild($employee, $child);
            $this->addFlash('success', 'Enfant retiré.');
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        }

        return $this->redirectToRoute('grh_employees_show', ['id' => $employee->getId(), '_fragment' => 'family']);
    }

    private function familyForm(Employee $employee): FormInterface
    {
        $spouseEmployee = $employee->isSpouseEmployee() && $employee->getSpouse()
            ? $this->employeeRepository->findOneBy(['person' => $employee->getSpouse()])
            : null;

        return $this->createForm(EmployeeFamilyType::class, $employee, [
            'action' => $this->generateUrl('grh_employees_family', ['id' => $employee->getId()]),
            'spouse_employee' => $spouseEmployee,
        ]);
    }

    private function childForm(Employee $employee): FormInterface
    {
        return $this->createForm(FamilyMemberType::class, new Person(), [
            'action' => $this->generateUrl('grh_employees_child_add', ['id' => $employee->getId()]),
        ]);
    }

    private function renderShow(
        Employee $employee,
        FormInterface $familyForm,
        FormInterface $childForm,
        string $activeTab = 'overview',
        ?string $openModal = null,
    ): Response
    {
        return $this->render('grh/employee/show.html.twig', [
            'employee' => $employee,
            'familyForm' => $familyForm,
            'childForm' => $childForm,
            'activeTab' => $activeTab,
            'openModal' => $openModal,
            'careerEvents' => $this->careerEvents->findBy(['employee' => $employee], ['effectiveDate' => 'DESC', 'id' => 'DESC']),
            'timeOffs' => $this->timeOffs->findBy(['employee' => $employee], ['startDate' => 'DESC'], 5),
            'leaveBalance' => $this->balances->forEmployee($employee, (int) date('Y')),
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(
        Employee $employee,
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        $form = $this->createForm(EmployeeType::class, $employee);
        $form->handleRequest($request);

        if($form->isSubmitted() && $form->isValid())
        {
            $manager->update($employee, $form->get('password')->getData());

            $this->addFlash('success', 'Modification enregistrée.');

            return $this->redirectToRoute('grh_employees_show', [
                'id' => $employee->getId()
            ]);
        }

        return $this->render('grh/employee/edit.html.twig', [
            'form' => $form,
            'employee' => $employee
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    public function delete(
        Employee $employee,
        Request $request,
        EmployeeManager $manager
    ): Response
    {
        if (!$this->isCsrfTokenValid('delete' . $employee->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('grh_employees_index');
        }

        try {
            $manager->delete($employee);
            $this->addFlash('success', 'Employé supprimé.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('danger', 'Suppression impossible : cet employé est référencé ailleurs (badges, visites, accès…).');
        }

        return $this->redirectToRoute('grh_employees_index');
    }
}
