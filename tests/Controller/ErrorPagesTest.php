<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages d'erreur personnalisées (templates/bundles/TwigBundle/Exception),
 * rendues comme en production : sans le mode debug, qui afficherait sinon
 * la page de diagnostic de Symfony.
 */
final class ErrorPagesTest extends WebTestCase
{
    public function testNotFoundPageIsCustomizedAndRevealsNothing(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/page-qui-n-existe-pas-'.bin2hex(random_bytes(3)));

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('.error-page__title', 'Page introuvable');
        self::assertSelectorTextContains('.error-page__code', '404');
        self::assertSelectorExists('a[href="/"]');
        self::assertSelectorNotExists('a[href="/login"]');
        // Aucun détail technique (message d'exception, classe, trace).
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('NotFoundHttpException', $content);
        self::assertStringNotContainsString('No route found', $content);
    }

    public function testForbiddenPageForLoggedInUserWithoutRights(): void
    {
        $client = static::createClient(['debug' => false]);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $employee = (new Employee())->setPerson((new Person())->setLastName('SANSDROIT'.$suffix))
            ->setCode('SD'.$suffix)->setEmail('sansdroit'.$suffix.'@example.test')->setPassword('test')
            ->setStatus(UserStatusEnum::ACTIVE);
        $em->persist($employee);
        $em->flush();
        $id = $employee->getId();

        try {
            $client->loginUser($employee);
            $client->request('GET', '/gas/vips');

            self::assertResponseStatusCodeSame(403);
            self::assertSelectorTextContains('.error-page__title', 'Accès refusé');
            self::assertSelectorTextContains('.error-page__message', 'ne dispose pas des droits nécessaires');
            // Déjà connecté : pas de bouton de connexion.
            self::assertSelectorNotExists('a[href="/login"]');
            self::assertStringNotContainsString('AccessDeniedException', (string) $client->getResponse()->getContent());
        } finally {
            $em->clear();
            if ($entity = $em->find(Employee::class, $id)) {
                $em->remove($entity);
                $em->flush();
            }
        }
    }

    public function testEveryErrorTemplateRenders(): void
    {
        static::bootKernel(['debug' => false]);
        $twig = static::getContainer()->get('twig');
        $expected = [
            '@Twig/Exception/error403.html.twig' => [403, 'Accès refusé'],
            '@Twig/Exception/error404.html.twig' => [404, 'Page introuvable'],
            '@Twig/Exception/error500.html.twig' => [500, 'Erreur interne'],
            '@Twig/Exception/error.html.twig' => [503, 'Service indisponible'],
        ];
        foreach ($expected as $template => [$code, $title]) {
            $html = $twig->render($template, ['status_code' => $code, 'status_text' => 'Erreur', 'exception' => null]);
            self::assertStringContainsString('<p class="error-page__code" aria-hidden="true">'.$code.'</p>', $html, $template);
            self::assertStringContainsString($title, $html, $template);
        }
        $html = $twig->render('@Twig/Exception/error.html.twig', ['status_code' => 429, 'status_text' => 'Too Many Requests', 'exception' => null]);
        self::assertStringContainsString('Trop de requêtes', $html);
    }
}
