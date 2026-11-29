<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LogoutController extends AbstractController
{
    /** Doit rester le nom déclaré sous `set_cookies` dans lexik_jwt_authentication.yaml. */
    private const COOKIE_NAME = 'BEARER';

    public function __construct(
        #[Autowire('%env(bool:JWT_COOKIE_SECURE)%')]
        private readonly bool $cookieSecure,
    ) {
    }

    /**
     * Demande au navigateur de supprimer le cookie qui porte le JWT.
     *
     * Le cookie étant httpOnly, le front ne peut pas le supprimer lui-même.
     * Ses attributs reprennent ceux posés à la connexion.
     */
    #[Route('/api/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
    public function __invoke(): Response
    {
        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie(
            self::COOKIE_NAME,
            path: '/',
            secure: $this->cookieSecure,
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        );

        return $response;
    }
}
