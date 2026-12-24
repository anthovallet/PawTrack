<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\MedicalPlan;
use App\Service\MedicalPlanRunner;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création et modification d'un soin récurrent.
 *
 * À la création, le plan reçoit sa première échéance tout de suite plutôt qu'au
 * passage nocturne de `app:plans:run` : une automatisation qui n'affiche rien
 * pendant vingt-quatre heures passe pour cassée.
 *
 * À la modification, l'occurrence ouverte suit le plan (nom, date), et les
 * champs qui définissent la série sont refusés en 422 s'ils changent.
 */
final class MedicalPlanProcessor implements ProcessorInterface
{
    /**
     * Champs qui définissent la série : les changer la rendrait incohérente
     * avec son historique.
     */
    private const LOCKED_FIELDS = [
        'medicalType' => 'Le type ne peut pas changer : il définit le soin récurrent.',
        'protection' => 'La protection ne peut pas changer : elle définit le soin récurrent.',
        'animal' => "L'animal ne peut pas changer : son historique resterait chez le premier.",
    ];

    /**
     * Une fois le plan réalisé, la série s'ancre sur `lastExecutedAt` et
     * `startsAt` n'est plus jamais lu : le modifier n'aurait aucun effet.
     */
    private const STARTS_AT_LOCKED = [
        'startsAt' => 'La première échéance ne peut plus changer : le soin a déjà été réalisé.',
    ];

    public function __construct(
        private readonly LockedFields $lockedFields,
        private readonly EntityManagerInterface $em,
        private readonly MedicalPlanRunner $runner,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MedicalPlan
    {
        // Copie du plan prise avant dénormalisation : absente à la création.
        $previous = $context['previous_data'] ?? null;

        if ($previous instanceof MedicalPlan) {
            $locked = null === $previous->getLastExecutedAt()
                ? self::LOCKED_FIELDS
                : self::LOCKED_FIELDS + self::STARTS_AT_LOCKED;
            $this->lockedFields->assertUnchanged($previous, $data, $locked);

            // `!=` et non `!==` sur les dates : voir LockedFields::differ().
            $this->runner->applyPlanChanges(
                $data,
                rename: $previous->getName() !== $data->getName(),
                reschedule: $previous->getFrequency() !== $data->getFrequency()
                    || $previous->getFrequencyValue() !== $data->getFrequencyValue()
                    || $previous->getStartsAt() != $data->getStartsAt(),
            );
        }

        $this->em->persist($data);
        $this->em->flush();

        // Après le flush : syncPlan() interroge la base pour savoir si le plan a
        // déjà une échéance ouverte, ce qui suppose qu'il y existe.
        $this->runner->syncPlan($data);
        $this->em->flush();

        return $data;
    }
}
