<?php

namespace App\Controller;

use App\Entity\Employee;
use App\Entity\User;
use App\Repository\CareerEventRepository;
use App\Service\Grh\LeaveBalanceCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Compte de l'utilisateur connecté (menu en haut à droite du header) :
 *  - Profil : informations professionnelles de l'employé connecté ;
 *  - Paramètres : changement du mot de passe.
 * La déconnexion est gérée par Symfony (security.yaml → route security_logout).
 */
#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/profile', name: 'account_profile', methods: ['GET'])]
    public function profile(CareerEventRepository $careerEvents, LeaveBalanceCalculator $balances): Response
    {
        $user = $this->currentUser();
        if (!$user instanceof Employee) {
            throw $this->createAccessDeniedException('Aucun dossier employé n’est associé à ce compte.');
        }

        return $this->render('account/profile.html.twig', [
            'employee' => $user,
            'careerEvents' => $careerEvents->findBy(['employee' => $user], ['effectiveDate' => 'DESC']),
            'balance' => $balances->forEmployee($user, (int) date('Y')),
        ]);
    }

    #[Route('/settings', name: 'account_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $user = $this->currentUser();
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('account_password', (string) $request->request->get('_token'))) {
                $errors['form'] = 'Jeton de sécurité invalide. Rechargez la page et réessayez.';
            } else {
                $current = (string) $request->request->get('current_password', '');
                $new = (string) $request->request->get('new_password', '');
                $confirm = (string) $request->request->get('confirm_password', '');

                if (!$hasher->isPasswordValid($user, $current)) {
                    $errors['current_password'] = 'Mot de passe actuel incorrect.';
                }
                if (mb_strlen($new) < self::MIN_PASSWORD_LENGTH) {
                    $errors['new_password'] = sprintf('Le nouveau mot de passe doit contenir au moins %d caractères.', self::MIN_PASSWORD_LENGTH);
                } elseif (!preg_match('/\p{L}/u', $new) || !preg_match('/\d/', $new)) {
                    $errors['new_password'] = 'Le nouveau mot de passe doit contenir au moins une lettre et un chiffre.';
                } elseif ($new === $current) {
                    $errors['new_password'] = 'Le nouveau mot de passe doit être différent de l\'actuel.';
                }
                if ($new !== $confirm) {
                    $errors['confirm_password'] = 'Les deux mots de passe ne sont pas identiques.';
                }

                if (!$errors && !method_exists($user, 'setPassword')) {
                    $errors['form'] = 'Le changement de mot de passe n\'est pas disponible pour ce type de compte.';
                }
                if (!$errors) {
                    $user->setPassword($hasher->hashPassword($user, $new));
                    $this->em->flush();
                    $this->addFlash('success', 'Votre mot de passe a été modifié.');

                    return $this->redirectToRoute('account_settings', [], Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('account/settings.html.twig', [
            'user' => $user,
            'errors' => $errors,
            'minLength' => self::MIN_PASSWORD_LENGTH,
        ], new Response(status: $errors ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    // ------------------------------------------------------------------ Outils

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

}
