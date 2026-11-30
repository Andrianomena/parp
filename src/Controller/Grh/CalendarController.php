<?php

namespace App\Controller\Grh;

use App\Repository\DepartmentRepository;
use App\Service\Grh\CalendarBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/calendar', name: 'grh_calendar')]
final class CalendarController extends AbstractController
{
    public function __invoke(
        Request $request,
        CalendarBuilder $calendar,
        DepartmentRepository $departments,
    ): Response {
        $departmentId = $request->query->getInt('department') ?: null;
        $month = $calendar->parseMonth((string) $request->query->get('month', ''));

        return $this->render('grh/calendar/index.html.twig', $calendar->build($month, $departmentId) + [
            'departments' => $departments->findBy([], ['name' => 'ASC']),
            'departmentId' => $departmentId,
        ]);
    }
}
