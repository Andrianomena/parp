<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CsrfProtectionTest extends KernelTestCase
{
    public function testApplicationFormsUseASessionToken(): void
    {
        self::bootKernel();
        $stack = self::getContainer()->get(RequestStack::class);
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack->push($request);

        try {
            $tokens = self::getContainer()->get(CsrfTokenManagerInterface::class);
            $formToken = $tokens->getToken('audience_request_flow');

            self::assertNotSame('csrf-token', $formToken->getValue());
            self::assertGreaterThanOrEqual(24, strlen($formToken->getValue()));
            self::assertTrue($tokens->isTokenValid($formToken));
            self::assertSame('csrf-token', $tokens->getToken('authenticate')->getValue());
        } finally {
            $stack->pop();
        }
    }
}
