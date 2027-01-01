<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Animal;
use App\Entity\AnimalType;
use App\Entity\MedicalEvent;
use App\Entity\MedicalPlan;
use App\Entity\MedicalType;
use App\Entity\Protection;
use App\Entity\Reminder;
use App\Entity\User;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** Corriger un ancien soin ne doit pas ramener le curseur du plan en arrière. */
    public function testEditingAnOldDoneOccurrenceKeepsTheCursorOnTheLatestOne(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');
        $this->markOccurrenceDone($this->occurrencesOf($this->reload($plan))[1], '2031-03-20');

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['description' => 'Bien toléré']);

        self::assertResponseIsSuccessful();
        self::assertSame('2031-03-20', $this->reload($plan)->getLastExecutedAt()->format('Y-m-d'));
    }

    /** Une date saisie trop tard puis corrigée : le curseur doit pouvoir reculer. */
    public function testCorrectingTheLatestDoneDateMovesTheCursorBack(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['doneAt' => '2030-12-01']);

        self::assertResponseIsSuccessful();
        self::assertSame('2030-12-01', $this->reload($plan)->getLastExecutedAt()->format('Y-m-d'));
    }

    /** Fait le 15/12 puis corrigé au 01/12 : la suivante passe du 15/03 au 01/03, rappels compris. */
    public function testCorrectingTheLatestDoneDateReschedulesTheNextOccurrence(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['doneAt' => '2030-12-01']);

        self::assertResponseIsSuccessful();
        $occurrences = $this->occurrencesOf($this->reload($plan));
        self::assertCount(2, $occurrences);
        self::assertSame('2031-03-01', $occurrences[1]->getDate()->format('Y-m-d'));
        self::assertSame(['2031-02-22 08:00', '2031-02-28 08:00'], $this->pendingReminderDates($occurrences[1]));
    }

    /**
     * Le formulaire renvoie `doneAt` sans l'heure : le même jour n'est pas une
     * correction, l'échéance suivante reportée à la main garde sa date.
     */
    public function testResendingTheSameDoneDayKeepsAManuallyMovedNextOccurrence(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15T14:30:00');
        $next = $this->occurrencesOf($this->reload($plan))[1];
        $this->request('PATCH', "/api/medical_events/{$next->getId()}", ['date' => '2031-03-25']);
        self::assertResponseIsSuccessful();

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['description' => 'Bien toléré', 'doneAt' => '2030-12-15']);

        self::assertResponseIsSuccessful();
        self::assertSame('2031-03-25', $this->reload($next)->getDate()->format('Y-m-d'));
    }

    /** Le soin dé-validé redevient l'occurrence ouverte : la suivante disparaît avec ses rappels. */
    public function testUndoingADoneOccurrenceRemovesTheNextOne(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');
        $next = $this->occurrencesOf($this->reload($plan))[1];
        $nextId = $next->getId();
        $reminderIds = array_map(static fn (Reminder $r): int => $r->getId(), $next->getReminders()->toArray());
        self::assertCount(2, $reminderIds);

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['isDone' => false]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertNull($this->em()->find(MedicalEvent::class, $nextId));
        foreach ($reminderIds as $id) {
            self::assertNull($this->em()->find(Reminder::class, $id));
        }
        $occurrences = $this->occurrencesOf($this->find(MedicalPlan::class, $plan->getId()));
        self::assertCount(1, $occurrences);
        self::assertSame($first->getId(), $occurrences[0]->getId());
        self::assertSame('2030-12-01', $occurrences[0]->getDate()->format('Y-m-d'));
    }

    /** Rouvrir un ancien soin ferait perdre l'échéance engendrée par le plus récent. */
    public function testUndoingAnOldDoneOccurrenceIsRefused(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');
        $this->markOccurrenceDone($this->occurrencesOf($this->reload($plan))[1], '2031-03-20');

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['isDone' => false]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['isDone'], array_column($this->json()['violations'], 'propertyPath'));
        $this->em()->clear();
        $occurrences = $this->occurrencesOf($this->find(MedicalPlan::class, $plan->getId()));
        self::assertCount(3, $occurrences);
        self::assertTrue($occurrences[0]->isDone());
        self::assertSame('2031-06-20', $occurrences[2]->getDate()->format('Y-m-d'));
        self::assertCount(2, $this->pendingReminderDates($occurrences[2]));
    }

    /** Dé-valider le seul soin fait : le plan n'a plus jamais été exécuté. */
    public function testUndoingTheOnlyDoneOccurrenceClearsTheCursor(): void
    {
        $plan = $this->createPlan();
        $first = $this->occurrencesOf($plan)[0];
        $this->markOccurrenceDone($first, '2030-12-15');

        $this->request('PATCH', "/api/medical_events/{$first->getId()}", ['isDone' => false]);

        self::assertResponseIsSuccessful();
        self::assertNull($this->reload($plan)->getLastExecutedAt());
    }

    /**
     * Supprimer un plan supprime son occurrence ouverte (et ses rappels en
     * attente), mais garde les échéances faites : c'est l'historique du carnet.
     * Elles deviennent des échéances sans plan, comme une saisie manuelle.
     */
    public function testDeletingAPlanKeepsItsHistoryAndRemovesItsOpenOccurrence(): void
    {
        $plan = $this->createPlan();
        $done = $this->occurrencesOf($plan)[0];
        $this->request('PATCH', "/api/medical_events/{$done->getId()}", ['isDone' => true, 'doneAt' => '2030-12-15']);

        // La suivante, engendrée par le processor, porte ses rappels J-7 et J-1.
        $open = $this->occurrencesOf($this->reload($plan))[1];
        $reminderIds = array_map(static fn (Reminder $r): int => $r->getId(), $open->getReminders()->toArray());
        self::assertCount(2, $reminderIds);

        $this->request('DELETE', "/api/medical_plans/{$plan->getId()}", []);

        self::assertResponseStatusCodeSame(204);
        $this->em()->clear();
        self::assertNull($this->em()->find(MedicalPlan::class, $plan->getId()));
        self::assertNull($this->em()->find(MedicalEvent::class, $open->getId()), "L'occurrence ouverte part avec le plan.");
        foreach ($reminderIds as $id) {
            self::assertNull($this->em()->find(Reminder::class, $id), 'Ses rappels en attente aussi.');
        }

        $done = $this->find(MedicalEvent::class, $done->getId());
        self::assertNull($done->getMedicalPlan(), "L'échéance faite reste, détachée du plan.");
    }

    // --- MedicalPlanProcessor : modification d'un plan ----------------------

    /** Seule l'occurrence ouverte suit le plan : l'historique ne bouge pas. */
    public function testRenamingAPlanRenamesOnlyItsOpenOccurrence(): void
    {
        $plan = $this->createPlan();
        $this->markFirstOccurrenceDone($plan, '2030-12-15');

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['name' => 'Vermifuge']);

        self::assertResponseIsSuccessful();
        [$done, $open] = $this->occurrencesOf($this->reload($plan));
        self::assertSame('Antiparasitaire', $done->getName());
        self::assertSame('Vermifuge', $open->getName());
    }

    /** Faite le 15/12, tous les 3 mois → 15/03 ; passée à 1 mois → 15/01, rappels compris. */
    public function testChangingTheFrequencyReschedulesTheOpenOccurrence(): void
    {
        $plan = $this->createPlan();
        $this->markFirstOccurrenceDone($plan, '2030-12-15');

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['frequencyValue' => 1]);

        self::assertResponseIsSuccessful();
        $open = $this->occurrencesOf($this->reload($plan))[1];
        self::assertSame('2031-01-15', $open->getDate()->format('Y-m-d'));
        self::assertSame(['2031-01-08 08:00', '2031-01-14 08:00'], $this->pendingReminderDates($open));
    }

    /** Une échéance reportée à la main garde sa date quand on renomme le plan. */
    public function testRenamingAPlanKeepsAManuallyMovedDate(): void
    {
        $plan = $this->createPlan();
        $open = $this->occurrencesOf($plan)[0];
        $this->request('PATCH', "/api/medical_events/{$open->getId()}", ['date' => '2030-12-20']);
        self::assertResponseIsSuccessful();

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['name' => 'Vermifuge']);

        self::assertResponseIsSuccessful();
        self::assertSame('2030-12-20', $this->reload($open)->getDate()->format('Y-m-d'));
    }

    public function testStartsAtCanChangeUntilThePlanIsFirstDone(): void
    {
        $plan = $this->createPlan();

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['startsAt' => '2031-01-10']);

        self::assertResponseIsSuccessful();
        self::assertSame('2031-01-10', $this->occurrencesOf($this->reload($plan))[0]->getDate()->format('Y-m-d'));
    }

    /** Après une réalisation, la série s'ancre sur lastExecutedAt : startsAt ne sert plus. */
    public function testStartsAtIsLockedOnceThePlanWasDone(): void
    {
        $plan = $this->createPlan();
        $this->markFirstOccurrenceDone($plan, '2030-12-15');

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['startsAt' => '2031-01-10']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['startsAt'], array_column($this->json()['violations'], 'propertyPath'));
        self::assertSame('2030-12-01', $this->reload($plan)->getStartsAt()->format('Y-m-d'));
    }

    /**
     * Le formulaire renvoie tous ses champs : la même date, dénormalisée en un
     * nouvel objet, ne doit pas passer pour une modification (piège du `===`).
     */
    public function testResendingTheSameStartsAtIsNotAChange(): void
    {
        $plan = $this->createPlan();
        $this->markFirstOccurrenceDone($plan, '2030-12-15');

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", ['name' => 'Vermifuge', 'startsAt' => '2030-12-01']);

        self::assertResponseIsSuccessful();
    }

    /** Les champs qui définissent la série sont refusés en 422, pas ignorés. */
    #[DataProvider('provideLockedFields')]
    public function testThePlanLockedFieldsCannotChange(string $field): void
    {
        $plan = $this->createPlan();

        $this->request('PATCH', "/api/medical_plans/{$plan->getId()}", [$field => $this->otherValueFor($field)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$field], array_column($this->json()['violations'], 'propertyPath'));
    }

    // --- MedicalEventProcessor : échéance issue d'un plan -------------------

    #[DataProvider('provideLockedFields')]
    public function testAPlanOccurrenceLockedFieldsCannotChange(string $field): void
    {
        $open = $this->occurrencesOf($this->createPlan())[0];

        $this->request('PATCH', "/api/medical_events/{$open->getId()}", [$field => $this->otherValueFor($field)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$field], array_column($this->json()['violations'], 'propertyPath'));
    }

    /**
     * Les trois champs figés, un par un : le contrôle passe par un getter
     * construit à partir du nom, une faute de frappe ne doit pas passer.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideLockedFields(): iterable
    {
        yield 'type' => ['medicalType'];
        yield 'protection' => ['protection'];
        yield 'animal' => ['animal'];
    }

    /** Le formulaire renvoie le type inchangé avec le reste : ce n'est pas une modification. */
    public function testAPlanOccurrenceAcceptsItsOwnTypeAndANewDate(): void
    {
        $open = $this->occurrencesOf($this->createPlan())[0];

        $this->request('PATCH', "/api/medical_events/{$open->getId()}", [
            'medicalType' => $this->medicalTypeIri(),
            'animal' => "/api/animals/{$this->animal->getId()}",
            'date' => '2030-12-20',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('2030-12-20', $this->reload($open)->getDate()->format('Y-m-d'));
    }

    public function testAManualEventCanChangeItsType(): void
    {
        $event = $this->createEvent();

        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['medicalType' => $this->otherMedicalTypeIri()]);

        self::assertResponseIsSuccessful();
    }

    private function markFirstOccurrenceDone(MedicalPlan $plan, string $doneAt): void
    {
        $this->markOccurrenceDone($this->occurrencesOf($plan)[0], $doneAt);
    }

    private function markOccurrenceDone(MedicalEvent $event, string $doneAt): void
    {
        $this->request('PATCH', "/api/medical_events/{$event->getId()}", ['isDone' => true, 'doneAt' => $doneAt]);
        self::assertResponseIsSuccessful();
    }

    /**
     * Une valeur valide, différente de celle de createPlan() : un autre type,
     * une protection (le plan n'en a pas), un autre animal du même compte.
     */
    private function otherValueFor(string $field): string
    {
        return match ($field) {
            'medicalType' => $this->otherMedicalTypeIri(),
            'protection' => '/api/protections/'.$this->em()->getRepository(Protection::class)->findOneBy([])->getId(),
            'animal' => '/api/animals/'.$this->makeAnimal('Degas')->getId(),
        };
    }

    private function makeAnimal(string $name): Animal
    {
        // Rechargés : find() a pu vider l'EntityManager, et Doctrine refuse de
        // lier une nouvelle entité à des objets qu'il ne connaît plus.
        $reference = $this->reload($this->animal);
        $animal = (new Animal())
            ->setName($name)
            ->setGender('F')
            ->setBirthdate(new \DateTime('2021-01-01'))
            ->setAnimalType($reference->getAnimalType())
            ->setOwner($reference->getOwner());
        $this->em()->persist($animal);
        $this->em()->flush();

        return $animal;
    }

    private function otherMedicalTypeIri(): string
    {
        $types = $this->em()->getRepository(MedicalType::class)->findBy([], ['id' => 'ASC'], 2);
        self::assertCount(2, $types, 'Il faut au moins deux types médicaux en base de test.');

        return '/api/medical_types/'.$types[1]->getId();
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
        // Ordre explicite : otherMedicalTypeIri() doit toujours désigner un autre type.
        return '/api/medical_types/'.$this->em()->getRepository(MedicalType::class)->findOneBy([], ['id' => 'ASC'])->getId();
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
