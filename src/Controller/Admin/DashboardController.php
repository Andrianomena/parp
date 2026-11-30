<?php

namespace App\Controller\Admin;

use App\Entity\Role;
use App\Enum\UserStatusEnum;
use App\Repository\UserRepository;
use App\Service\Sequence\SequenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'admin_index', methods: ['GET'])]
    public function index(UserRepository $users, EntityManagerInterface $em): Response
    {
        $count = static fn ($query): int => (int) (clone $query)->select('COUNT(e.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        return $this->render('admin/index.html.twig', [
            'stats' => [
                'accounts' => $count($users->adminSearch(null, 'with', null)),
                'activeAccounts' => $count($users->adminSearch(null, 'with', UserStatusEnum::ACTIVE)),
                'withoutAccount' => $count($users->adminSearch(null, 'without', null)),
                'roles' => $em->getRepository(Role::class)->count([]),
                'sequences' => count(SequenceGenerator::DEFINITIONS),
            ],
        ]);
    }
}
