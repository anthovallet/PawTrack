<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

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

    public function testEmailLongerThanColumnIsRefused(): void
    {
        $this->register(['email' => str_repeat('a', 175).'@example.com', 'firstName' => 'Claire', 'plainPassword' => $this->password()]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testBlankFirstNameIsRefused(): void
    {
        $this->register(['email' => 'claire@example.com', 'firstName' => '   ', 'plainPassword' => $this->password()]);

        self::assertResponseStatusCodeSame(422);
    }

    /** Un compte créé avant l'inscription, sans prénom, doit rester modifiable. */
    public function testAccountWithoutFirstNameCanStillBeEdited(): void
    {
        [$user, $password] = $this->makeUserWithoutFirstName();

        $this->patchUser($user, $password, ['email' => 'nouveau@example.com']);

        self::assertResponseIsSuccessful();
    }

    /** La longueur minimale vaut aussi quand on change son mot de passe. */
    public function testShortPasswordIsRefusedOnUpdate(): void
    {
        [$user, $password] = $this->makeUserWithoutFirstName();

        $this->patchUser($user, $password, ['plainPassword' => 'court']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testMeReturnsFirstName(): void
    {
        $password = $this->password();
        $this->register(['email' => 'claire@example.com', 'firstName' => 'Claire', 'plainPassword' => $password]);

        $this->client->request('GET', '/api/me', server: [
            'PHP_AUTH_USER' => 'claire@example.com',
            'PHP_AUTH_PW' => $password,
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertResponseIsSuccessful();
        $me = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Claire', $me['firstName']);
    }

    /** @return array{User, string} */
    private function makeUserWithoutFirstName(): array
    {
        $password = $this->password();
        $user = (new User())->setEmail('ancien@example.com');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em()->persist($user);
        $this->em()->flush();

        return [$user, $password];
    }

    private function patchUser(User $user, string $password, array $body): void
    {
        $this->client->request('PATCH', '/api/users/'.$user->getId(), server: [
            'PHP_AUTH_USER' => $user->getEmail(),
            'PHP_AUTH_PW' => $password,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/merge-patch+json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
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
