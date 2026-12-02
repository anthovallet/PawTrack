<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Inscription via `POST /api/users`, route publique. Chaque test tourne dans une
 * transaction annulée à la fin.
 */
class RegistrationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em()->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = $this->em()->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    public function testVisitorCanRegister(): void
    {
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Claire', 'plainPassword' => $this->password()]);

        self::assertResponseStatusCodeSame(201);
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'claire@example.com']);
        self::assertSame('Claire', $user->getFirstName());
        self::assertNotSame('', (string) $user->getPassword());
    }

    public function testResponseNeverContainsPassword(): void
    {
        $password = $this->password();
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Claire', 'plainPassword' => $password]);

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString($password, $body);
        self::assertStringNotContainsString('password', strtolower($body));
    }

    public function testEmailMustBeUnique(): void
    {
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Claire', 'plainPassword' => $this->password()]);
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Autre', 'plainPassword' => $this->password()]);

        self::assertResponseStatusCodeSame(422);
        // Décodé : le JSON brut échappe les accents (\u00e9).
        $violations = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['violations'];
        self::assertSame('email', $violations[0]['propertyPath']);
        self::assertSame('Un compte existe déjà avec cet email.', $violations[0]['message']);
    }

    public function testShortPasswordIsRefused(): void
    {
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Claire', 'plainPassword' => 'court']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testFirstNameIsRequired(): void
    {
        $this->register(['email' => 'claire@example.com', 'plainPassword' => $this->password()]);

        self::assertResponseStatusCodeSame(422);
    }

    /** Un visiteur ne doit pas pouvoir se donner un rôle à l'inscription. */
    public function testRolesCannotBeChosen(): void
    {
        $this->register([
            'email' => 'claire@example.com',
            'firstName' => 'Claire',
            'plainPassword' => $this->password(),
            'roles' => ['ROLE_ADMIN'],
        ]);

        self::assertResponseStatusCodeSame(201);
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'claire@example.com']);
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    private function register(array $body): void
    {
        $this->client->request('POST', '/api/users', server: [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** Généré à chaque appel : aucun mot de passe écrit en dur. */
    private function password(): string
    {
        return bin2hex(random_bytes(8));
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }
}
