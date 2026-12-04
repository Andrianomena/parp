<?php

namespace App\Controller\Sms;

use App\Repository\ConsultationRepository;
use App\Security\SmsVoter;
use App\Service\Sms\CurrentDoctor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(SmsVoter::VIEW)]
#[Route('/sms', name: 'sms_')]
final class SmsController extends AbstractController
{
    
    #[Route('/', name: 'index')]
    public function index(ConsultationRepository $consultations, CurrentDoctor $currentDoctor): Response
    {
        $doctor = $currentDoctor->get();

        if ($doctor !== null) {
            $scope = 'own';
        } elseif ($this->isGranted(SmsVoter::MANAGE)) {
            $scope = 'all';
        } else {
            $scope = 'none';
        }

        $hasData = $scope !== 'none';

        return $this->render('sms/index.html.twig', [
            'scope' => $scope,
            'doctor' => $doctor,
            'today_count' => $hasData ? $consultations->countSince(new \DateTimeImmutable('today'), $doctor) : 0,
            'month_count' => $hasData ? $consultations->countSince(new \DateTimeImmutable('first day of this month 00:00'), $doctor) : 0,
            'recent' => $hasData ? $consultations->findRecent(5, $doctor) : [],
        ]);
    }
}
