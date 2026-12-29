<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class KernelTest extends KernelTestCase
{
    private string $initialTimezone;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected function setUp(): void
    {
        $this->initialTimezone = date_default_timezone_get();
        // Un serveur en UTC, comme le conteneur : sans ça, le test passerait par
        // hasard sur une machine déjà réglée à l'heure française.
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set($this->initialTimezone);
    }

    /** « 8 h » désigne 8 h en France, été comme hiver, quel que soit le serveur. */
    #[DataProvider('provideEightOClock')]
    public function testHoursAreFrenchHours(string $date, string $expectedUtc): void
    {
        self::bootKernel();

        $at = (new \DateTimeImmutable($date))->setTime(8, 0);

        self::assertSame($expectedUtc, $at->setTimezone(new \DateTimeZone('UTC'))->format('H:i'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideEightOClock(): iterable
    {
        yield 'hiver' => ['2026-12-28', '07:00'];
        yield 'été' => ['2026-07-01', '06:00'];
    }
}
