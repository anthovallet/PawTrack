<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Doctrine\Common\State\RemoveProcessor;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\MedicalPlan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Supprimer un plan, c'est arrêter le soin : son occurrence ouverte part avec
 * lui, et ses rappels en attente avec elle (cascade sur MedicalEvent::reminders).
 *
 * Les échéances faites restent : la colonne `medical_plan_id` est en
 * ON DELETE SET NULL, la base les détache d'elle-même. Sans ce processor, elle
 * détacherait aussi l'occurrence ouverte, qui resterait « à faire » pour
 * toujours et continuerait d'envoyer ses rappels.
 */
final class MedicalPlanDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: RemoveProcessor::class)]
        private readonly ProcessorInterface $innerProcessor,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if ($data instanceof MedicalPlan) {
            // Toutes les échéances non faites, pas seulement « la » première :
            // la règle dit qu'il n'y en a qu'une, mais une suppression ne doit
            // pas laisser d'orpheline le jour où la règle aura été enfreinte.
            foreach ($data->getMedicalEvents() as $event) {
                if (!$event->isDone()) {
                    $this->em->remove($event);
                }
            }
        }

        // Le RemoveProcessor fait remove() + flush() : un seul flush pour tout,
        // donc l'occurrence et le plan disparaissent dans la même transaction.
        return $this->innerProcessor->process($data, $operation, $uriVariables, $context);
    }
}
