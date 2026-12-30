<?php

namespace App\Service;

use App\ApiResource\ProtectionStatus;
use App\Entity\Protection;

/**
 * Déduit le statut d'une protection à partir du dernier acte réalisé et de la
 * durée retenue.
 *
 * Calcul pur, sans base ni horloge : l'instant courant est passé en paramètre,
 * pour que le statut à une date donnée soit vérifiable.
 */
final class ProtectionStatusCalculator
{
    /** En deçà de ce délai, une protection encore valable est signalée comme bientôt échue. */
    public const EXPIRING_SOON_IN_DAYS = 30;

    /**
     * @param array{frequency: string, value: int}|null $planDuration fréquence du
     *        plan couvrant cette protection, s'il en existe un
     */
    public function build(
        Protection $protection,
        ?\DateTimeImmutable $lastDoneAt,
        ?array $planDuration,
        \DateTimeImmutable $now,
    ): ProtectionStatus {
        // « Jamais reçue » n'est pas « expirée » : primo-vaccination contre
        // simple rappel, les deux protocoles diffèrent.
        if (null === $lastDoneAt) {
            return new ProtectionStatus(
                id: $protection->getCode(),
                protection: $protection,
                status: ProtectionStatus::STATUS_NEVER,
            );
        }

        // La fréquence du plan prime : `defaultFrequency` est commune à tous les
        // animaux, alors que les protocoles varient de l'un à l'autre.
        $expiresAt = $lastDoneAt->modify(sprintf(
            '+%d %s',
            $planDuration['value'] ?? $protection->getDefaultFrequencyValue(),
            $planDuration['frequency'] ?? $protection->getDefaultFrequency(),
        ));

        return new ProtectionStatus(
            id: $protection->getCode(),
            protection: $protection,
            status: $this->statusFor($expiresAt, $now),
            lastDoneAt: $lastDoneAt,
            expiresAt: $expiresAt,
        );
    }

    private function statusFor(\DateTimeImmutable $expiresAt, \DateTimeImmutable $now): string
    {
        // Comparaison au jour près : une protection vaut jusqu'à la fin de son
        // dernier jour, quelle que soit l'heure de la consultation.
        $lastDay = $expiresAt->setTime(0, 0);
        $today = $now->setTime(0, 0);

        if ($lastDay < $today) {
            return ProtectionStatus::STATUS_EXPIRED;
        }

        if ($lastDay < $today->modify(sprintf('+%d days', self::EXPIRING_SOON_IN_DAYS))) {
            return ProtectionStatus::STATUS_EXPIRING_SOON;
        }

        return ProtectionStatus::STATUS_UP_TO_DATE;
    }
}
