<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Animal;
use App\Entity\AnimalType;
use App\Entity\Breed;
use App\Entity\MedicalEvent;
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
 * Une écriture incomplète ou incohérente est refusée en 422 avec le champ en
 * cause, au lieu d'atteindre MySQL (ou une expression de sécurité) et de finir
 * en 500.
 *
 * Chaque test tourne dans une transaction annulée à la fin : rien ne reste en base.
 */
class ValidationTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $password;
    private Animal $animal;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        $this->password = bin2hex(random_bytes(16));
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em()->getConnection()->beginTransaction();

        $user = (new User())->setEmail('alice@example.com');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $this->password));
        $this->em()->persist($user);

        $this->animal = (new Animal())
            ->setName('Vangogh')
            ->setGender('M')
            ->setBirthdate(new \DateTime('2020-01-01'))
            ->setAnimalType($this->em()->getRepository(AnimalType::class)->findOneBy([]))
            ->setOwner($user);
        $this->em()->persist($this->animal);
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

    #[DataProvider('provideResources')]
    public function testValidPayloadIsCreated(string $resource): void
    {
        $this->post($resource, $this->validPayload($resource));

        self::assertResponseStatusCodeSame(201);
    }

    /** @return iterable<string, array{string}> */
    public static function provideResources(): iterable
    {
        foreach (['animals', 'medical_events', 'medical_plans', 'weight_records'] as $resource) {
            yield $resource => [$resource];
        }
    }

    public function testEventWithoutIsDoneIsCreatedAsToDo(): void
    {
        $payload = $this->validPayload('medical_events');
        unset($payload['isDone']);

        $this->post('medical_events', $payload);

        self::assertResponseStatusCodeSame(201);
        $event = $this->em()->getRepository(MedicalEvent::class)->findOneBy(['name' => 'Vermifuge']);
        self::assertFalse($event->isDone());
    }

    /**
     * @param array<string, mixed> $override valeurs remplacées dans le payload valide
     * @param string|null          $remove   clé retirée du payload valide
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testInvalidPayloadIsRejected(string $resource, array $override, ?string $remove, string $path): void
    {
        $payload = array_merge($this->validPayload($resource), $override);
        if (null !== $remove) {
            unset($payload[$remove]);
        }

        $this->post($resource, $payload);

        self::assertResponseStatusCodeSame(422);
        self::assertContains($path, $this->violationPaths());
    }

    /** @return iterable<string, array{string, array<string, mixed>, ?string, string}> */
    public static function provideInvalidPayloads(): iterable
    {
        yield 'animal : nom absent' => ['animals', [], 'name', 'name'];
        yield 'animal : nom vide' => ['animals', ['name' => ''], null, 'name'];
        yield 'animal : espèce absente' => ['animals', [], 'animalType', 'animalType'];
        yield 'animal : naissance absente' => ['animals', [], 'birthdate', 'birthdate'];
        yield 'animal : naissance future' => ['animals', ['birthdate' => (new \DateTime('+2 days'))->format('Y-m-d')], null, 'birthdate'];
        yield 'animal : sexe absent' => ['animals', [], 'gender', 'gender'];
        yield 'animal : sexe inconnu' => ['animals', ['gender' => 'X'], null, 'gender'];

        yield 'échéance : nom absent' => ['medical_events', [], 'name', 'name'];
        yield 'échéance : nom vide' => ['medical_events', ['name' => ''], null, 'name'];
        yield 'échéance : nom trop long' => ['medical_events', ['name' => str_repeat('a', 256)], null, 'name'];
        yield 'échéance : type absent' => ['medical_events', [], 'medicalType', 'medicalType'];
        yield 'échéance : date absente' => ['medical_events', [], 'date', 'date'];
        yield 'échéance : animal absent' => ['medical_events', [], 'animal', 'animal'];

        yield 'plan : nom absent' => ['medical_plans', [], 'name', 'name'];
        yield 'plan : type absent' => ['medical_plans', [], 'medicalType', 'medicalType'];
        yield 'plan : unité absente' => ['medical_plans', [], 'frequency', 'frequency'];
        yield 'plan : unité inconnue' => ['medical_plans', ['frequency' => 'fortnight'], null, 'frequency'];
        yield 'plan : fréquence absente' => ['medical_plans', [], 'frequencyValue', 'frequencyValue'];
        yield 'plan : fréquence nulle' => ['medical_plans', ['frequencyValue' => 0], null, 'frequencyValue'];
        yield 'plan : fréquence trop grande' => ['medical_plans', ['frequencyValue' => 366], null, 'frequencyValue'];
        yield 'plan : début absent' => ['medical_plans', [], 'startsAt', 'startsAt'];
        yield 'plan : animal absent' => ['medical_plans', [], 'animal', 'animal'];

        yield 'poids : valeur absente' => ['weight_records', [], 'weight', 'weight'];
        yield 'poids : valeur négative' => ['weight_records', ['weight' => -1], null, 'weight'];
        yield 'poids : plus de 2 tonnes' => ['weight_records', ['weight' => 2_000_001], null, 'weight'];
        yield 'poids : date absente' => ['weight_records', [], 'recordedAt', 'recordedAt'];
        yield 'poids : date future' => ['weight_records', ['recordedAt' => (new \DateTime('+1 day'))->format(\DATE_ATOM)], null, 'recordedAt'];
        yield 'poids : date dans une heure' => ['weight_records', ['recordedAt' => (new \DateTime('+1 hour'))->format(\DATE_ATOM)], null, 'recordedAt'];
        yield 'poids : date avant la naissance' => ['weight_records', ['recordedAt' => '2019-12-31'], null, 'recordedAt'];
        yield 'poids : animal absent' => ['weight_records', [], 'animal', 'animal'];
    }

    /**
     * Il y a un instant : refusé si la borne était 'today' (minuit). Aujourd'hui en
     * France : refusé peu après minuit si PHP était en UTC. Le jour de la naissance :
     * première date possible.
     */
    #[DataProvider('provideAcceptedWeightDates')]
    public function testWeightDateIsAccepted(string $recordedAt): void
    {
        $this->post('weight_records', [
            ...$this->validPayload('weight_records'),
            'recordedAt' => $recordedAt,
        ]);

        self::assertResponseStatusCodeSame(201);
    }

    /** @return iterable<string, array{string}> */
    public static function provideAcceptedWeightDates(): iterable
    {
        yield 'il y a un instant' => [(new \DateTimeImmutable('-1 second'))->format(\DATE_ATOM)];
        yield "aujourd'hui en France" => [(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d')];
        yield 'le jour de la naissance' => ['2020-01-01'];
    }

    /** La base n'a pas de fuseau : sans conversion, 23 h 30 UTC serait relu 23 h 30 à Paris. */
    public function testDateSentInAnotherTimezoneKeepsItsInstant(): void
    {
        $this->post('weight_records', [
            ...$this->validPayload('weight_records'),
            'recordedAt' => '2026-11-01T23:30:00+00:00',
        ]);
        self::assertResponseStatusCodeSame(201);

        // Oublie l'objet en mémoire, pour relire ce qui a vraiment été enregistré.
        $this->em()->clear();
        $record = $this->em()->getRepository(WeightRecord::class)->findOneBy(['animal' => $this->animal->getId()]);

        self::assertSame('2026-11-02T00:30:00+01:00', $record->getRecordedAt()->format(\DATE_ATOM));
    }

    public function testBreedMustBelongToSpecies(): void
    {
        // Une race d'une espèce, un animal d'une autre : les deux sont créées ici
        // plutôt que lues en base, où le référentiel de races peut être vide.
        $dog = (new AnimalType())->setName('Chien');
        $cat = (new AnimalType())->setName('Chat');
        $breed = (new Breed())->setName('Berger allemand')->setAnimalType($dog);
        foreach ([$dog, $cat, $breed] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();

        $this->post('animals', [
            ...$this->validPayload('animals'),
            'animalType' => '/api/animal_types/'.$cat->getId(),
            'breed' => '/api/breeds/'.$breed->getId(),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertContains('breed', $this->violationPaths());
    }

    /** @return array<string, mixed> */
    private function validPayload(string $resource): array
    {
        $animal = '/api/animals/'.$this->animal->getId();
        $medicalType = '/api/medical_types/'.$this->em()->getRepository(MedicalType::class)->findOneBy([])->getId();

        return match ($resource) {
            'animals' => [
                'name' => 'Degas',
                'gender' => 'F',
                'birthdate' => '2024-01-01',
                'animalType' => '/api/animal_types/'.$this->animal->getAnimalType()->getId(),
            ],
            'medical_events' => [
                'name' => 'Vermifuge',
                'medicalType' => $medicalType,
                'animal' => $animal,
                'date' => '2026-12-20',
                'isDone' => false,
            ],
            'medical_plans' => [
                'name' => 'Antiparasitaire',
                'medicalType' => $medicalType,
                'animal' => $animal,
                'frequency' => 'month',
                'frequencyValue' => 3,
                'startsAt' => '2026-12-20',
            ],
            'weight_records' => [
                'weight' => 12,
                'recordedAt' => '2026-11-01',
                'animal' => $animal,
            ],
        };
    }

    /** @param array<string, mixed> $body */
    private function post(string $resource, array $body): void
    {
        $this->client->request('POST', "/api/$resource", server: [
            'PHP_AUTH_USER' => 'alice@example.com',
            'PHP_AUTH_PW' => $this->password,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    private function violationPaths(): array
    {
        $body = json_decode($this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return array_column($body['violations'] ?? [], 'propertyPath');
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }
}
