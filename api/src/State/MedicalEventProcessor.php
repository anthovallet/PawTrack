<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\MedicalEvent;
use App\Repository\MedicalEventRepository;
use App\Service\MedicalPlanRunner;
use App\Service\ReminderScheduler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Renseigne côté serveur les champs qui ne peuvent pas être confiés au client :
 * `createdBy` (donnée de sécurité) et `doneAt` (dérivée de `isDone`), puis fait
 * avancer le soin récurrent dont l'événement est issu.
 */
final class MedicalEventProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly LockedFields $lockedFields,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly MedicalEventRepository $medicalEventRepository,
        private readonly MedicalPlanRunner $planRunner,
        private readonly ReminderScheduler $reminderScheduler,
    ) {
    }

    /**
     * Champs qu'une échéance engendrée par un plan tient de lui : les changer la
     * sortirait de sa série tout en la laissant rattachée au plan.
     *
     * @var array<string, string> propriété => libellé de l'erreur
     */
    private const PLAN_LOCKED_FIELDS = [
        'medicalType' => 'Le type est fixé par le soin récurrent dont cette échéance est issue.',
        'protection' => 'La protection est fixée par le soin récurrent dont cette échéance est issue.',
        'animal' => "L'animal est fixé par le soin récurrent dont cette échéance est issue.",
    ];

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MedicalEvent
    {
        // Copie prise avant dénormalisation : absente à la création.
        $previous = $context['previous_data'] ?? null;
        if ($previous instanceof MedicalEvent && null !== $previous->getMedicalPlan()) {
            // La date prévue reste libre : reporter un rendez-vous est un usage
            // normal, et la série s'ancre sur `doneAt`, pas sur elle.
            $this->lockedFields->assertUnchanged($previous, $data, self::PLAN_LOCKED_FIELDS);
            $this->assertCanBeUndone($previous, $data);
        }

        // Uniquement à la création : sur un PATCH, l'objet dénormalisé est
        // l'entité existante, dont l'auteur d'origine doit être préservé.
        if (null === $data->getCreatedBy()) {
            $data->setCreatedBy($this->security->getUser());
        }

        if ($data->isDone()) {
            // Un événement déjà fait qu'on remodifie garde sa date de réalisation.
            $data->setDoneAt($data->getDoneAt() ?? new \DateTimeImmutable());
        } else {
            $data->setDoneAt(null);
        }

        // Remet les rappels en accord avec l'échéance. Appelé sans condition :
        // création, changement de date, validation, dé-validation donnent tous
        // le même appel, c'est le scheduler qui constate ce qu'il y a à faire.
        $this->reminderScheduler->sync($data);

        // Tout ou rien : un échec après le premier flush laisserait le plan avec
        // deux occurrences ouvertes, ou aucune. wrapInTransaction() fait le
        // dernier flush lui-même.
        $this->em->wrapInTransaction(function () use ($data, $previous): void {
            $this->em->persist($data);
            $this->em->flush();

            // L'ordre compte : la suite interroge la base, il faut donc que le flush
            // ci-dessus ait déjà enregistré l'échéance qu'on vient de modifier.
            $plan = $data->getMedicalPlan();

            if (null !== $plan) {
                // Le curseur suit la date réelle de réalisation, pas la date prévue :
                // un vermifuge dû le 28/07 mais fait le 16/08 décale toute la série.
                // Il est recalculé, et non copié depuis l'échéance reçue : corriger
                // un ancien soin le ramènerait sinon en arrière.
                $previousCursor = $plan->getLastExecutedAt();
                $cursor = $this->medicalEventRepository->findLastDoneAt($plan);
                $plan->setLastExecutedAt($cursor);

                if ($data->isDone()) {
                    // Date de réalisation corrigée : l'échéance suivante, déjà créée,
                    // se décale avec elle. Comparaison au jour : le formulaire renvoie
                    // `doneAt` sans l'heure, ce n'est pas une correction.
                    if ($previousCursor?->format('Y-m-d') !== $cursor?->format('Y-m-d')) {
                        $this->planRunner->applyPlanChanges($plan, rename: false, reschedule: true);
                    }
                } elseif ($previous instanceof MedicalEvent && $previous->isDone()) {
                    // Soin dé-validé : il redevient l'occurrence ouverte du plan, celle
                    // que sa validation avait engendrée n'a plus lieu d'être.
                    $this->planRunner->removeOtherOpenOccurrences($plan, $data);
                }

                $this->planRunner->syncPlan($plan);
            }
        });

        return $data;
    }

    /**
     * Seul le dernier soin fait d'un plan peut redevenir « à faire ». Rouvrir un
     * soin plus ancien donnerait deux occurrences ouvertes, ou ferait perdre
     * l'échéance qu'un soin plus récent a engendrée.
     *
     * @throws ValidationException
     */
    private function assertCanBeUndone(MedicalEvent $previous, MedicalEvent $data): void
    {
        if (!$previous->isDone() || $data->isDone()) {
            return;
        }

        // Rien n'est encore enregistré : la base connaît toujours ce soin comme fait.
        $lastDoneAt = $this->medicalEventRepository->findLastDoneAt($previous->getMedicalPlan());

        if ($previous->getDoneAt()?->format('Y-m-d') < $lastDoneAt?->format('Y-m-d')) {
            throw new ValidationException(new ConstraintViolationList([
                new ConstraintViolation(
                    'Un soin plus récent a déjà été fait : celui-ci ne peut pas redevenir « à faire ».',
                    null,
                    [],
                    $data,
                    'isDone',
                    false,
                ),
            ]));
        }
    }
}
