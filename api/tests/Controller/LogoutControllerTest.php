<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

class LogoutControllerTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    /**
     * Un cookie périmé ou illisible doit pouvoir être supprimé : c'est justement
     * lui qui bloquerait l'utilisateur si la route exigeait un JWT valide.
     */
    public function testLogoutClearsCookieEvenWithInvalidToken(): void
    {
        $client = static::createClient();
        $client->getCookieJar()->set(new Cookie('BEARER', 'jeton-invalide'));

        $client->request('POST', '/api/auth/logout');

        self::assertResponseStatusCodeSame(204);

        $cookies = $client->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);
        self::assertSame('BEARER', $cookies[0]->getName());
        self::assertSame('/', $cookies[0]->getPath());
        self::assertTrue($cookies[0]->isHttpOnly());
        self::assertTrue($cookies[0]->isCleared());
    }

    /** Une simple visite de l'URL (lien, préchargement) ne doit déconnecter personne. */
    public function testLogoutRefusesGet(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/auth/logout');

        self::assertResponseStatusCodeSame(405);
    }
}
