<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\MedicalPlan;
use App\Service\MedicalPlanRunner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Création et modification d'un soin récurrent.
 *
 * À la création, le plan reçoit sa première échéance tout de suite plutôt qu'au
 * passage nocturne de `app:plans:run` : une automatisation qui n'affiche rien
 * pendant vingt-quatre heures passe pour cassée.
 *
 * À la modification, l'occurrence ouverte suit le plan (nom, date). Les champs
 * verrouillés en permanence le sont par le groupe `plan:update` ; celui qui ne
 * l'est que selon l'état du plan, `startsAt`, l'est ici.
 */
class MedicalPlanProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MedicalPlanRunner $runner,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MedicalPlan
    {
        // Copie du plan prise avant dénormalisation : absente à la création.
        $previous = $context['previous_data'] ?? null;

        if ($previous instanceof MedicalPlan) {
            $this->assertStartsAtIsStillEditable($previous, $data);

            // `!=` et non `!==` sur les dates : `===` compare l'instance, et le
            // formulaire renvoie toujours `startsAt`, dénormalisé en un nouvel
            // objet. La même date passerait pour une modification.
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

    /**
     * Une fois le plan réalisé, la série s'ancre sur `lastExecutedAt` et
     * `startsAt` n'est plus jamais lu : le modifier n'aurait aucun effet.
     * Mieux vaut un refus explicite qu'une modification qui ne fait rien.
     */
    private function assertStartsAtIsStillEditable(MedicalPlan $previous, MedicalPlan $plan): void
    {
        if (null === $previous->getLastExecutedAt() || $previous->getStartsAt() == $plan->getStartsAt()) {
            return;
        }

        // Une ValidationException plutôt qu'une simple 422 : la réponse porte
        // des `violations`, que le front place sous le champ concerné.
        throw new ValidationException(new ConstraintViolationList([
            new ConstraintViolation(
                'La première échéance ne peut plus changer : le soin a déjà été réalisé.',
                null,
                [],
                $plan,
                'startsAt',
                $plan->getStartsAt(),
            ),
        ]));
    }
}
