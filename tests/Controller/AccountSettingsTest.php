<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountSettingsTest extends WebTestCase
{
    public function testSettingsFormAndValidation(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $employee = (new Employee())->setPerson((new Person())->setLastName('Compte'.$suffix))
            ->setCode('AC'.$suffix)->setEmail('account'.$suffix.'@example.test');
        $employee->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($employee, 'Ancien123'));
        $em->persist($employee);
        $em->flush();
        $id = $employee->getId();

        try {
            $client->loginUser($employee);
            $crawler = $client->request('GET', '/settings');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('input[name="current_password"].form-control[autocomplete="current-password"]');
            self::assertSelectorExists('input[name="new_password"].form-control[autocomplete="new-password"]');
            self::assertSelectorExists('button.btn.btn-primary[type="submit"]');
            self::assertSelectorExists('a.btn.btn-gray[href$="/logout"]');

            $form = $crawler->selectButton('Enregistrer le nouveau mot de passe')->form([
                'current_password' => 'Incorrect123',
                'new_password' => 'Nouveau123',
                'confirm_password' => 'Different123',
            ]);
            $client->submit($form);
            self::assertResponseIsUnprocessable();
            self::assertSelectorExists('input[name="current_password"].is-invalid[aria-describedby="current-password-error"]');
            self::assertSelectorExists('input[name="confirm_password"].is-invalid[aria-describedby="confirm-password-error"]');
            self::assertSelectorTextContains('#current-password-error', 'incorrect');
            self::assertSelectorTextContains('#confirm-password-error', 'identiques');
        } finally {
            $em->clear();
            if ($employee = $em->find(Employee::class, $id)) {
                $em->remove($employee);
                $em->flush();
            }
        }
    }
}
