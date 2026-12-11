<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProtectionStatus;
use App\Repository\AnimalRepository;
use App\Repository\MedicalEventRepository;
use App\Repository\MedicalPlanRepository;
use App\Repository\ProtectionRepository;
use App\Service\ProtectionStatusCalculator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sert `GET /animals/{animalId}/protection_statuses`.
 *
 * Pour chaque protection concernant l'espèce de l'animal : le dernier acte
 * réalisé qui la portait, plus la durée retenue.
 */
final class ProtectionStatusProvider implements ProviderInterface
{
    public function __construct(
        private readonly AnimalRepository $animalRepository,
        private readonly ProtectionRepository $protectionRepository,
        private readonly MedicalEventRepository $medicalEventRepository,
        private readonly MedicalPlanRepository $medicalPlanRepository,
        private readonly Security $security,
        private readonly ProtectionStatusCalculator $calculator,
    ) {
    }

    /**
     * @return ProtectionStatus[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $animal = $this->animalRepository->find($uriVariables['animalId'] ?? null);

        if (null === $animal) {
            throw new NotFoundHttpException('Animal introuvable.');
        }

        // Pas d'attribut `security:` possible : la ressource n'étant pas une
        // entité, aucun `object` n'existe dans l'expression.
        if ($animal->getOwner() !== $this->security->getUser()) {
            throw new AccessDeniedHttpException("Cet animal n'est pas le vôtre.");
        }

        // Trois requêtes fixes, quel que soit le nombre de protections.
        $protections = $this->protectionRepository->findForAnimalType($animal->getAnimalType());
        $lastDoneAt = $this->medicalEventRepository->findLastDoneAtByProtection($animal);
        $planDurations = $this->medicalPlanRepository->findDurationsByProtection($animal);

        $now = new \DateTimeImmutable();
        $statuses = [];

        foreach ($protections as $protection) {
            $statuses[] = $this->calculator->build(
                $protection,
                $lastDoneAt[$protection->getId()] ?? null,
                $planDurations[$protection->getId()] ?? null,
                $now,
            );
        }

        return $statuses;
    }
}
