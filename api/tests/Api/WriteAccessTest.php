<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Animal;
use App\Entity\AnimalType;
use App\Entity\MedicalEvent;
use App\Entity\MedicalPlan;
use App\Entity\MedicalType;
use App\Entity\Reminder;
use App\Entity\User;
use App\Entity\WeightRecord;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Un utilisateur ne doit rien pouvoir écrire dans les données d'un autre.
 *
 * Chaque test tourne dans une transaction annulée à la fin : rien ne reste en
 * base. Alice est l'utilisatrice connectée, Bob celui qu'elle ne doit pas atteindre.
 */
class WriteAccessTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $password;
    private Animal $aliceAnimal;
    private Animal $bobAnimal;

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

        $this->aliceAnimal = $this->makeAnimal($this->makeUser('alice@example.com'), 'Vangogh');
        $this->bobAnimal = $this->makeAnimal($this->makeUser('bob@example.com'), 'Monet');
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

    public function testOwnerCanEditHisAnimal(): void
    {
        $this->request('PATCH', "/api/animals/{$this->aliceAnimal->getId()}", ['name' => 'Rembrandt']);

        self::assertResponseIsSuccessful();
        self::assertSame('Rembrandt', $this->reload($this->aliceAnimal)->getName());
    }

    public function testOwnerCanDeleteHisAnimalWithItsHistory(): void
    {
        $plan = $this->makePlan($this->aliceAnimal);
        $event = $this->makeEvent($this->aliceAnimal)->setMedicalPlan($plan);
        $reminder = (new Reminder())
            ->setMedicalEvent($event)
            ->setUser($this->aliceAnimal->getOwner())
            ->setScheduledAt(new \DateTimeImmutable('2026-12-13 08:00'));
        $this->em()->persist($reminder);
        $weight = $this->makeWeight($this->aliceAnimal);
        $this->em()->flush();
        // Comme une vraie requête, repartir de la base : les collections de
        // l'Animal créé ici ne connaissent pas les enfants ajoutés depuis.
        $this->em()->clear();

        $this->request('DELETE', "/api/animals/{$this->aliceAnimal->getId()}", []);

        self::assertResponseStatusCodeSame(204);
        foreach ([$this->aliceAnimal, $plan, $event, $reminder, $weight] as $entity) {
            self::assertNull($this->reload($entity), $entity::class.' aurait dû être supprimé');
        }
    }

    public function testOwnerIsSetByServerOnCreation(): void
    {
        $this->request('POST', '/api/animals', [
            'name' => 'Degas',
            'gender' => 'M',
            'birthdate' => '2024-01-01',
            'animalType' => '/api/animal_types/'.$this->aliceAnimal->getAnimalType()->getId(),
            'owner' => '/api/users/'.$this->bobAnimal->getOwner()->getId(),
        ]);

        self::assertResponseStatusCodeSame(201);
        $animal = $this->em()->getRepository(Animal::class)->findOneBy(['name' => 'Degas']);
        self::assertSame('alice@example.com', $animal->getOwner()->getEmail());
    }

    public function testAnimalCannotBeGivenToAnotherUser(): void
    {
        $this->request('PATCH', "/api/animals/{$this->aliceAnimal->getId()}", [
            'owner' => '/api/users/'.$this->bobAnimal->getOwner()->getId(),
        ]);

        self::assertSame('alice@example.com', $this->reload($this->aliceAnimal)->getOwner()->getEmail());
    }

    /**
     * `animal` n'est plus dans le groupe `plan:update` : la valeur envoyée est
     * ignorée, que l'animal de destination soit à Bob ou à Alice. Un plan ne
     * change jamais d'animal, son historique resterait chez le premier.
     */
    public function testPlanCannotBeMovedToAnotherUsersAnimal(): void
    {
        $plan = $this->makePlan($this->aliceAnimal);

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['animal' => $this->iri($this->bobAnimal)]);

        self::assertSame('Vangogh', $this->reload($plan)->getAnimal()->getName());
    }

    public function testOwnerCanEditHisPlan(): void
    {
        $plan = $this->makePlan($this->aliceAnimal);

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['name' => 'Vermifuge']);

        self::assertResponseIsSuccessful();
        self::assertSame('Vermifuge', $this->reload($plan)->getName());
    }

    /**
     * PUT remplacerait la ressource entière, en remettant à zéro les champs
     * absents du JSON. Aucun client ne s'en sert : seul PATCH est exposé.
     */
    #[DataProvider('provideReplaceableResources')]
    public function testResourceCannotBeReplaced(string $resource): void
    {
        $entity = match ($resource) {
            'animals' => $this->aliceAnimal,
            'medical_plans' => $this->makePlan($this->aliceAnimal),
            'medical_events' => $this->makeEvent($this->aliceAnimal),
            'weight_records' => $this->makeWeight($this->aliceAnimal),
            'users' => $this->aliceAnimal->getOwner(),
        };

        $this->request('PUT', "/api/$resource/{$entity->getId()}", ['name' => 'Rembrandt']);

        self::assertResponseStatusCodeSame(405);
    }

    /** @return iterable<string, array{string}> */
    public static function provideReplaceableResources(): iterable
    {
        foreach (['animals', 'medical_plans', 'medical_events', 'weight_records', 'users'] as $resource) {
            yield $resource => [$resource];
        }
    }

    public function testOwnerCanRecordWeight(): void
    {
        $this->request('POST', '/api/weight_records', $this->weightPayload($this->aliceAnimal));

        self::assertResponseStatusCodeSame(201);
    }

    public function testWeightCannotBeRecordedOnAnotherUsersAnimal(): void
    {
        $this->request('POST', '/api/weight_records', $this->weightPayload($this->bobAnimal));

        self::assertResponseStatusCodeSame(403);
    }

    public function testWeightCannotBeMovedToAnotherUsersAnimal(): void
    {
        $record = $this->makeWeight($this->aliceAnimal);

        $this->request('PATCH', "/api/weight_records/{$record->getId()}", $this->weightPayload($this->bobAnimal));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Vangogh', $this->reload($record)->getAnimal()->getName());
    }

    /** Sans même toucher à `animal` : les données de Bob lui sont fermées. */
    #[DataProvider('provideDirectWrites')]
    public function testAnotherUsersDataCannotBeWritten(string $method, string $resource): void
    {
        [$uri, $entity, $payload] = match ($resource) {
            'animal' => ['animals', $this->bobAnimal, ['name' => 'Piraté']],
            'plan' => ['medical_plans', $this->makePlan($this->bobAnimal), ['name' => 'Piraté']],
            'weight' => ['weight_records', $this->makeWeight($this->bobAnimal), $this->weightPayload($this->bobAnimal)],
        };

        $this->request($method, "/api/$uri/{$entity->getId()}", $payload);

        self::assertResponseStatusCodeSame(403);

        $reloaded = $this->reload($entity);
        self::assertNotNull($reloaded);
        if ($reloaded instanceof WeightRecord) {
            self::assertSame(10, $reloaded->getWeight());
        } else {
            self::assertNotSame('Piraté', $reloaded->getName());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideDirectWrites(): iterable
    {
        yield 'modifier un animal' => ['PATCH', 'animal'];
        yield 'supprimer un animal' => ['DELETE', 'animal'];
        yield 'modifier un plan' => ['PATCH', 'plan'];
        yield 'supprimer un plan' => ['DELETE', 'plan'];
        yield 'modifier un poids' => ['PATCH', 'weight'];
        yield 'supprimer un poids' => ['DELETE', 'weight'];
    }

    public function testPlanCannotBeCreatedOnAnotherUsersAnimal(): void
    {
        $this->request('POST', '/api/medical_plans', [
            'name' => 'Piraté',
            'animal' => $this->iri($this->bobAnimal),
            'medicalType' => '/api/medical_types/'.$this->em()->getRepository(MedicalType::class)->findOneBy([])->getId(),
            'frequency' => 'month',
            'frequencyValue' => 3,
            'startsAt' => '2026-11-01',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->em()->getRepository(MedicalPlan::class)->findOneBy(['name' => 'Piraté']));
    }

    private function request(string $method, string $uri, array $body): void
    {
        $this->client->request($method, $uri, server: [
            'PHP_AUTH_USER' => 'alice@example.com',
            'PHP_AUTH_PW' => $this->password,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /**
     * Relit l'entité en base : celle du test garde son état d'avant la requête.
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T|null
     */
    private function reload(object $entity): ?object
    {
        $this->em()->clear();

        return $this->em()->find($entity::class, $entity->getId());
    }

    private function iri(Animal $animal): string
    {
        return '/api/animals/'.$animal->getId();
    }

    private function weightPayload(Animal $animal): array
    {
        return ['weight' => 12, 'recordedAt' => '2026-11-01', 'animal' => $this->iri($animal)];
    }

    private function makeUser(string $email): User
    {
        $user = (new User())->setEmail($email);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $this->password));
        $this->em()->persist($user);

        return $user;
    }

    private function makeAnimal(User $owner, string $name): Animal
    {
        $animal = (new Animal())
            ->setName($name)
            ->setGender('M')
            ->setBirthdate(new \DateTime('2020-01-01'))
            ->setAnimalType($this->em()->getRepository(AnimalType::class)->findOneBy([]))
            ->setOwner($owner);
        $this->em()->persist($animal);

        return $animal;
    }

    private function makePlan(Animal $animal): MedicalPlan
    {
        $plan = (new MedicalPlan())
            ->setName('Antiparasitaire')
            ->setAnimal($this->em()->find(Animal::class, $animal->getId()))
            ->setMedicalType($this->em()->getRepository(MedicalType::class)->findOneBy([]))
            ->setFrequency('month')
            ->setFrequencyValue(3)
            ->setStartsAt(new \DateTimeImmutable('2026-11-01'));
        $this->em()->persist($plan);
        $this->em()->flush();

        return $plan;
    }

    private function makeEvent(Animal $animal): MedicalEvent
    {
        $animal = $this->em()->find(Animal::class, $animal->getId());
        $event = (new MedicalEvent())
            ->setName('Vermifuge')
            ->setMedicalType($this->em()->getRepository(MedicalType::class)->findOneBy([]))
            ->setAnimal($animal)
            ->setDate(new \DateTime('2026-12-20'))
            ->setCreatedBy($animal->getOwner());
        $this->em()->persist($event);
        $this->em()->flush();

        return $event;
    }

    private function makeWeight(Animal $animal): WeightRecord
    {
        $record = (new WeightRecord())
            ->setWeight(10)
            ->setRecordedAt(new \DateTimeImmutable('2026-10-01'))
            ->setAnimal($this->em()->find(Animal::class, $animal->getId()));
        $this->em()->persist($record);
        $this->em()->flush();

        return $record;
    }
}
