<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Animal;
use App\Entity\AnimalType;
use App\Entity\MedicalEvent;
use App\Entity\MedicalPlan;
use App\Entity\MedicalType;
use App\Entity\User;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Ce que MedicalEventProcessor et MedicalPlanProcessor font d'une écriture,
 * vérifié à travers l'API : champs système, cohérence isDone/doneAt, rappels,
 * et récurrence ancrée sur la date de réalisation.
 *
 * Les dates sont loin dans le futur : les rappels d'une échéance passée
 * tomberaient eux aussi dans le passé, ce qui brouillerait les attentes.
 *
 * Chaque test tourne dans une transaction annulée à la fin : rien ne reste en base.
 */
class ProcessorTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $password;
    private User $alice;
    private User $bob;
    private Animal $animal;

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

        $this->alice = $this->makeUser('alice@example.com');
        $this->bob = $this->makeUser('bob@example.com');
        $this->animal = (new Animal())
            ->setName('Vangogh')
            ->setGender('M')
            ->setBirthdate(new \DateTime('2020-01-01'))
            ->setAnimalType($this->em()->getRepository(AnimalType::class)->findOneBy([]))
            ->setOwner($this->alice);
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

    // --- MedicalEventProcessor : champs système ---------------------------

    public function testCreatedByIsTheAuthenticatedUser(): void
    {
        // `createdBy` n'est pas écrivable : la valeur envoyée doit être ignorée.
        $event = $this->createEvent(['createdBy' => "/api/users/{$this->bob->getId()}"]);

        self::assertSame('alice@example.com', $event->getCreatedBy()->getEmail());
    }

    /** Seul un admin peut modifier l'échéance d'un autre : l'auteur d'origine reste. */
    public function testCreatedByIsKeptWhenAnotherUserEdits(): void
    {
        $event = $this->createEvent();
        $this->makeUser('admin@example.com', ['ROLE_ADMIN']);
        $this->em()->flush();

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['description' => 'Relu'], as: 'admin@example.com');

        self::assertResponseIsSuccessful();
        self::assertSame('alice@example.com', $this->reload($event)->getCreatedBy()->getEmail());
    }

    // --- MedicalEventProcessor : cohérence isDone / doneAt -----------------

    public function testDoneEventWithoutDateIsDoneNow(): void
    {
        $before = new \DateTimeImmutable('-1 second');
        $event = $this->createEvent(['isDone' => true]);
        $after = new \DateTimeImmutable('+1 second');

        // Le processor lit l'horloge système : seule une fourchette est vérifiable.
        self::assertNotNull($event->getDoneAt());
        self::assertGreaterThanOrEqual($before, $event->getDoneAt());
        self::assertLessThanOrEqual($after, $event->getDoneAt());
    }

    public function testDoneAtSentByTheClientIsKept(): void
    {
        $event = $this->createEvent(['isDone' => true, 'doneAt' => '2030-01-10']);

        self::assertSame('2030-01-10', $event->getDoneAt()->format('Y-m-d'));
    }

    /** Le formulaire envoie un doneAt résiduel quand la case est décochée. */
    public function testToDoEventLosesItsDoneAt(): void
    {
        $event = $this->createEvent(['isDone' => false, 'doneAt' => '2030-01-10']);

        self::assertNull($event->getDoneAt());
    }

    public function testUndoingADoneEventClearsItsDoneAtAndRestoresReminders(): void
    {
        $event = $this->createEvent(['isDone' => true, 'doneAt' => '2030-01-10']);
        self::assertSame([], $this->pendingReminderDates($event));

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['isDone' => false]);

        self::assertResponseIsSuccessful();
        $event = $this->reload($event);
        self::assertNull($event->getDoneAt());
        self::assertSame(['2030-06-13 08:00', '2030-06-19 08:00'], $this->pendingReminderDates($event));
    }

    public function testEditingADoneEventKeepsItsDoneAt(): void
    {
        $event = $this->createEvent(['isDone' => true, 'doneAt' => '2030-01-10']);

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['description' => 'Bien toléré']);

        self::assertResponseIsSuccessful();
        self::assertSame('2030-01-10', $this->reload($event)->getDoneAt()->format('Y-m-d'));
    }

    // --- MedicalEventProcessor : rappels ----------------------------------

    public function testToDoEventGetsRemindersAtJ7AndJ1(): void
    {
        $event = $this->createEvent(['date' => '2030-06-20']);

        self::assertSame(
            ['2030-06-13 08:00', '2030-06-19 08:00'],
            $this->pendingReminderDates($event),
        );
    }

    public function testDoneEventHasNoPendingReminder(): void
    {
        $event = $this->createEvent(['date' => '2030-06-20']);

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['isDone' => true]);

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->pendingReminderDates($this->reload($event)));
    }

    public function testRescheduledEventMovesItsReminders(): void
    {
        $event = $this->createEvent(['date' => '2030-06-20']);

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['date' => '2030-07-20']);

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['2030-07-13 08:00', '2030-07-19 08:00'],
            $this->pendingReminderDates($this->reload($event)),
        );
    }

    // --- MedicalPlanProcessor et récurrence --------------------------------

    public function testPlanGetsItsFirstOccurrenceOnCreation(): void
    {
        $plan = $this->createPlan();

        $occurrences = $this->occurrencesOf($plan);
        self::assertCount(1, $occurrences);
        self::assertSame('2030-12-01', $occurrences[0]->getDate()->format('Y-m-d'));
        self::assertFalse($occurrences[0]->isDone());
    }

    /**
     * Due le 01/12, faite le 15/12 : la suivante tombe le 15/03 (date de
     * réalisation + 3 mois), pas le 01/03 (date prévue + 3 mois).
     */
    public function testNextOccurrenceIsAnchoredOnTheDoneDate(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['isDone' => true, 'doneAt' => '2030-12-15']);

        self::assertResponseIsSuccessful();
        $plan = $this->reload($plan);
        self::assertSame('2030-12-15', $plan->getLastExecutedAt()->format('Y-m-d'));

        $open = array_values(array_filter($this->occurrencesOf($plan), static fn (MedicalEvent $e): bool => !$e->isDone()));
        self::assertCount(1, $open, 'Un plan a toujours exactement une occurrence ouverte.');
        self::assertSame('2031-03-15', $open[0]->getDate()->format('Y-m-d'));
    }

    /** Le processor resynchronise le plan à chaque écriture : il ne doit jamais dupliquer. */
    public function testEditingADoneOccurrenceDoesNotDuplicateTheNextOne(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['isDone' => true, 'doneAt' => '2030-12-15']);

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['description' => 'Bien toléré']);

        self::assertResponseIsSuccessful();
        $occurrences = $this->occurrencesOf($this->reload($plan));
        self::assertCount(2, $occurrences);
        self::assertCount(1, array_filter($occurrences, static fn (MedicalEvent $e): bool => !$e->isDone()));
    }

    /**
     * Crée une échéance par l'API, puis la relit en base.
     *
     * @param array<string, mixed> $override
     */
    private function createEvent(array $override = []): MedicalEvent
    {
        $this->request('POST', '/api/medical_events', array_merge([
            'name' => 'Vermifuge',
            'medicalType' => $this->medicalTypeIri(),
            'animal' => "/api/animals/{$this->animal->getId()}",
            'date' => '2030-06-20',
        ], $override));

        self::assertResponseStatusCodeSame(201);

        return $this->find(MedicalEvent::class, $this->json()['id']);
    }

    private function createPlan(): MedicalPlan
    {
        $this->request('POST', '/api/medical_plans', [
            'name' => 'Antiparasitaire',
            'medicalType' => $this->medicalTypeIri(),
            'animal' => "/api/animals/{$this->animal->getId()}",
            'frequency' => 'month',
            'frequencyValue' => 3,
            'startsAt' => '2030-12-01',
        ]);

        self::assertResponseStatusCodeSame(201);

        return $this->find(MedicalPlan::class, $this->json()['id']);
    }

    /** @return list<MedicalEvent> */
    private function occurrencesOf(MedicalPlan $plan): array
    {
        return $this->em()->getRepository(MedicalEvent::class)->findBy(['medicalPlan' => $plan], ['date' => 'ASC']);
    }

    /** @return list<string> */
    private function pendingReminderDates(MedicalEvent $event): array
    {
        $dates = [];
        foreach ($event->getReminders() as $reminder) {
            if (null === $reminder->getSentAt()) {
                $dates[] = $reminder->getScheduledAt()->format('Y-m-d H:i');
            }
        }
        sort($dates);

        return $dates;
    }

    /** @param array<string, mixed> $body */
    private function request(string $method, string $uri, array $body, string $as = 'alice@example.com'): void
    {
        $this->client->request($method, $uri, server: [
            'PHP_AUTH_USER' => $as,
            'PHP_AUTH_PW' => $this->password,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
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
     * Relit une entité en base, sans la copie gardée en mémoire par Doctrine.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function find(string $class, int $id): object
    {
        $this->em()->clear();
        $entity = $this->em()->find($class, $id);
        self::assertNotNull($entity);

        return $entity;
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function reload(object $entity): object
    {
        return $this->find($entity::class, $entity->getId());
    }

    private function medicalTypeIri(): string
    {
        return '/api/medical_types/'.$this->em()->getRepository(MedicalType::class)->findOneBy([])->getId();
    }

    /** @param list<string> $roles */
    private function makeUser(string $email, array $roles = []): User
    {
        $user = (new User())->setEmail($email)->setRoles($roles);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $this->password));
        $this->em()->persist($user);

        return $user;
    }
}
