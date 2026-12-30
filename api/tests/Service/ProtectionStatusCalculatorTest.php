<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\ApiResource\ProtectionStatus;
use App\Entity\Protection;
use App\Service\ProtectionStatusCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le statut d'une protection à une date donnée. Calcul pur : ni base, ni
 * horloge, l'instant courant est fixé au 01/06/2030 à 9 h 30. L'heure compte :
 * à minuit pile, une comparaison à la seconde près passerait inaperçue.
 */
final class ProtectionStatusCalculatorTest extends TestCase
{
    private const NOW = '2030-06-01 09:30';

    public function testNeverReceivedProtectionHasNoDates(): void
    {
        $status = $this->build(lastDoneAt: null);

        self::assertSame(ProtectionStatus::STATUS_NEVER, $status->status);
        self::assertNull($status->lastDoneAt);
        self::assertNull($status->expiresAt);
    }

    /**
     * Durée par défaut de la protection : 1 an.
     */
    #[DataProvider('provideStatuses')]
    public function testStatusDependsOnTheExpiryDate(string $lastDoneAt, string $expectedExpiresAt, string $expectedStatus): void
    {
        $status = $this->build(lastDoneAt: $lastDoneAt);

        self::assertSame($expectedExpiresAt, $status->expiresAt->format('Y-m-d'));
        self::assertSame($expectedStatus, $status->status);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideStatuses(): iterable
    {
        yield 'échue depuis un mois' => ['2029-05-01', '2030-05-01', ProtectionStatus::STATUS_EXPIRED];
        yield 'échue la veille' => ['2029-05-31', '2030-05-31', ProtectionStatus::STATUS_EXPIRED];
        // Une protection qui échoit aujourd'hui vaut encore aujourd'hui.
        yield 'échoit aujourd\'hui' => ['2029-06-01', '2030-06-01', ProtectionStatus::STATUS_EXPIRING_SOON];
        yield 'échoit aujourd\'hui, acte daté du soir' => ['2029-06-01 18:00', '2030-06-01', ProtectionStatus::STATUS_EXPIRING_SOON];
        yield 'échue la veille, acte daté du soir' => ['2029-05-31 18:00', '2030-05-31', ProtectionStatus::STATUS_EXPIRED];
        yield 'échoit dans 14 jours' => ['2029-06-15', '2030-06-15', ProtectionStatus::STATUS_EXPIRING_SOON];
        yield 'échoit dans 29 jours' => ['2029-06-30', '2030-06-30', ProtectionStatus::STATUS_EXPIRING_SOON];
        // Le seuil est exclusif : à 30 jours pile, la protection est encore à jour.
        yield 'échoit dans 30 jours' => ['2029-07-01', '2030-07-01', ProtectionStatus::STATUS_UP_TO_DATE];
        yield 'échoit dans deux mois' => ['2029-08-01', '2030-08-01', ProtectionStatus::STATUS_UP_TO_DATE];
    }

    /**
     * Le plan de l'animal (tous les 3 mois) prime sur la durée par défaut (1 an) :
     * faite le 15/01, la protection échoit le 15/04, pas le 15/01 suivant.
     */
    public function testPlanFrequencyOverridesTheDefaultDuration(): void
    {
        $status = $this->build(lastDoneAt: '2030-01-15', planDuration: ['frequency' => 'month', 'value' => 3]);

        self::assertSame('2030-04-15', $status->expiresAt->format('Y-m-d'));
        self::assertSame(ProtectionStatus::STATUS_EXPIRED, $status->status);
    }

    public function testStatusCarriesTheProtectionAndItsCode(): void
    {
        $status = $this->build(lastDoneAt: '2029-08-01');

        self::assertSame('rage', $status->id);
        self::assertSame('rage', $status->protection->getCode());
        self::assertSame('2029-08-01', $status->lastDoneAt->format('Y-m-d'));
    }

    /** @param array{frequency: string, value: int}|null $planDuration */
    private function build(?string $lastDoneAt, ?array $planDuration = null): ProtectionStatus
    {
        $protection = (new Protection())
            ->setCode('rage')
            ->setName('Rage')
            ->setCategory('vaccine')
            ->setDefaultFrequency('year')
            ->setDefaultFrequencyValue(1);

        return (new ProtectionStatusCalculator())->build(
            $protection,
            null === $lastDoneAt ? null : new \DateTimeImmutable($lastDoneAt),
            $planDuration,
            new \DateTimeImmutable(self::NOW),
        );
    }
}
