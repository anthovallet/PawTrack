<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Animal;
use App\Entity\AnimalType;
use App\Entity\MedicalEvent;
use App\Entity\MedicalPlan;
use App\Entity\MedicalType;
use App\Entity\User;
use App\Entity\WeightRecord;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Un utilisateur ne doit rien pouvoir lire des données d'un autre.
 *
 * Quatre mécanismes distincts, testés chacun par une requête réelle :
 * - l'authentification exigée sur tout `/api` (access_control) ;
 * - les listes, filtrées en SQL par les extensions Doctrine ;
 * - l'accès direct par id, refusé par l'attribut `security` ;
 * - les statuts de protection, dont le provider fait lui-même le contrôle.
 *
 * Chaque test tourne dans une transaction annulée à la fin : rien ne reste en
 * base. Alice est l'utilisatrice connectée, Bob celui qu'elle ne doit pas lire.
 */
class ReadAccessTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $password;

    /** @var array<string, object> Une entité d'Alice par ressource */
    private array $alice = [];

    /** @var array<string, object> Une entité de Bob par ressource */
    private array $bob = [];

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        $this->password = bin2hex(random_bytes(16));
        $this->client = static::createClient();
        // Sans ça, le noyau redémarrerait entre deux requêtes, avec une nouvelle
        // connexion qui ne verrait pas la transaction en cours.
        $this->client->disableReboot();
        $this->em()->getConnection()->beginTransaction();

        $this->alice = $this->makeDataOf('alice@example.com', 'Vangogh');
        $this->bob = $this->makeDataOf('bob@example.com', 'Monet');
        $this->em()->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em()->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    /** Le filtre des extensions : la liste ne contient que les données d'Alice. */
    #[DataProvider('provideOwnedResources')]
    public function testCollectionListsOnlyOwnData(string $resource): void
    {
        $this->get("/api/$resource");

        self::assertResponseIsSuccessful();
        $ids = array_column($this->json(), 'id');
        self::assertContains($this->alice[$resource]->getId(), $ids);
        self::assertNotContains($this->bob[$resource]->getId(), $ids);
    }

    /**
     * Sans compte, rien ne se lit. La règle `^/api` de l'access_control est la
     * seule protection des listes et des statuts de protection : sans elle, les
     * listes répondent 200 (vides) et les statuts 403. Les items restent refusés
     * par leur attribut `security`, qui double la protection.
     */
    #[DataProvider('provideReadRoutes')]
    public function testAnonymousCannotRead(string $route): void
    {
        $uri = match ($route) {
            'users' => '/api/users',
            'user' => "/api/users/{$this->alice['animals']->getOwner()->getId()}",
            'protection_statuses' => "/api/animals/{$this->alice['animals']->getId()}/protection_statuses",
            default => "/api/$route/{$this->alice[$route]->getId()}",
        };

        $this->get($uri, as: null);

        self::assertResponseStatusCodeSame(401);
    }

    #[DataProvider('provideOwnedResources')]
    public function testAnonymousCannotList(string $resource): void
    {
        $this->get("/api/$resource", as: null);

        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<string, array{string}> */
    public static function provideReadRoutes(): iterable
    {
        foreach (['animals', 'medical_events', 'medical_plans', 'weight_records', 'users', 'user', 'protection_statuses'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('provideOwnedResources')]
    public function testOwnItemCanBeRead(string $resource): void
    {
        $this->get("/api/$resource/{$this->alice[$resource]->getId()}");

        self::assertResponseIsSuccessful();
    }

    /** L'attribut `security` : même en connaissant l'id, la donnée de Bob reste fermée. */
    #[DataProvider('provideOwnedResources')]
    public function testAnotherUsersItemCannotBeRead(string $resource): void
    {
        $this->get("/api/$resource/{$this->bob[$resource]->getId()}");

        self::assertResponseStatusCodeSame(403);
    }

    /** @return iterable<string, array{string}> */
    public static function provideOwnedResources(): iterable
    {
        foreach (['animals', 'medical_events', 'medical_plans', 'weight_records'] as $resource) {
            yield $resource => [$resource];
        }
    }

    /** La courbe de poids demande les pesées d'un seul animal, les plus récentes d'abord. */
    public function testWeightRecordsAreFilteredByAnimalAndSorted(): void
    {
        $animal = $this->alice['animals'];
        $otherAnimal = (new Animal())
            ->setName('Degas')
            ->setGender('F')
            ->setBirthdate(new \DateTime('2021-01-01'))
            ->setAnimalType($animal->getAnimalType())
            ->setOwner($animal->getOwner());
        $this->em()->persist($otherAnimal);

        // Insérées dans le désordre, pour que l'ordre des ids ne suffise pas.
        foreach ([[$animal, 12_500, '2026-12-01'], [$animal, 11_000, '2026-10-01'], [$otherAnimal, 4_000, '2026-11-15']] as [$owner, $weight, $date]) {
            $this->em()->persist((new WeightRecord())
                ->setWeight($weight)
                ->setRecordedAt(new \DateTimeImmutable($date))
                ->setAnimal($owner));
        }
        $this->em()->flush();

        $this->get("/api/weight_records?animal={$animal->getId()}&order[recordedAt]=desc");

        self::assertResponseIsSuccessful();
        self::assertSame([12_500, 12_000, 11_000], array_column($this->json(), 'weight'));
    }

    /** Le filtre s'ajoute au cloisonnement, il ne le remplace pas. */
    public function testFilteringWeightRecordsByAnotherUsersAnimalReturnsNothing(): void
    {
        $this->get("/api/weight_records?animal={$this->bob['animals']->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json());
    }

    public function testUserCanReadHisAccount(): void
    {
        $this->get("/api/users/{$this->alice['animals']->getOwner()->getId()}");

        self::assertResponseIsSuccessful();
        self::assertSame('alice@example.com', $this->json()['email']);
    }

    public function testAnotherUsersAccountCannotBeRead(): void
    {
        $this->get("/api/users/{$this->bob['animals']->getOwner()->getId()}");

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserListIsReservedToAdmins(): void
    {
        $this->get('/api/users');

        self::assertResponseStatusCodeSame(403);
    }

    public function testOwnProtectionStatusesCanBeRead(): void
    {
        $this->get("/api/animals/{$this->alice['animals']->getId()}/protection_statuses");

        self::assertResponseIsSuccessful();
    }

    /** Le provider n'a pas d'attribut `security` : il fait le contrôle lui-même. */
    public function testAnotherUsersProtectionStatusesCannotBeRead(): void
    {
        $this->get("/api/animals/{$this->bob['animals']->getId()}/protection_statuses");

        self::assertResponseStatusCodeSame(403);
    }

    public function testProtectionStatusesOfUnknownAnimalAreNotFound(): void
    {
        $this->get('/api/animals/0/protection_statuses');

        self::assertResponseStatusCodeSame(404);
    }

    /** @param string|null $as e-mail du compte connecté, null pour une requête anonyme */
    private function get(string $uri, ?string $as = 'alice@example.com'): void
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $as) {
            $server += ['PHP_AUTH_USER' => $as, 'PHP_AUTH_PW' => $this->password];
        }

        $this->client->request('GET', $uri, server: $server);
    }

    /** @return array<mixed> */
    private function json(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /**
     * Un compte et une donnée de chaque ressource, rattachées à son animal.
     *
     * @return array<string, object>
     */
    private function makeDataOf(string $email, string $animalName): array
    {
        $user = (new User())->setEmail($email);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $this->password));

        $medicalType = $this->em()->getRepository(MedicalType::class)->findOneBy([]);

        $animal = (new Animal())
            ->setName($animalName)
            ->setGender('M')
            ->setBirthdate(new \DateTime('2020-01-01'))
            ->setAnimalType($this->em()->getRepository(AnimalType::class)->findOneBy([]))
            ->setOwner($user);

        $event = (new MedicalEvent())
            ->setName('Vermifuge')
            ->setMedicalType($medicalType)
            ->setAnimal($animal)
            ->setDate(new \DateTime('2026-12-20'))
            ->setCreatedBy($user);

        $plan = (new MedicalPlan())
            ->setName('Antiparasitaire')
            ->setAnimal($animal)
            ->setMedicalType($medicalType)
            ->setFrequency('month')
            ->setFrequencyValue(3)
            ->setStartsAt(new \DateTimeImmutable('2026-12-01'));

        $weight = (new WeightRecord())
            ->setWeight(12_000)
            ->setRecordedAt(new \DateTimeImmutable('2026-11-01'))
            ->setAnimal($animal);

        foreach ([$user, $animal, $event, $plan, $weight] as $entity) {
            $this->em()->persist($entity);
        }

        return [
            'animals' => $animal,
            'medical_events' => $event,
            'medical_plans' => $plan,
            'weight_records' => $weight,
        ];
    }
}
