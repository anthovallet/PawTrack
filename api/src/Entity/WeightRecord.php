<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\WeightRecordRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: WeightRecordRepository::class)]
#[ApiResource(
    denormalizationContext: ['groups' => ['weight:write']],
    operations: [
        new GetCollection(),
        new Get(security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')"),
        // `security` s'évalue avant dénormalisation, quand l'objet n'existe pas
        // encore : le contrôle de propriété passe par securityPostDenormalize.
        new Post(
            security: "is_granted('ROLE_USER')",
            // `animal` absent : on laisse passer, la validation (NotNull) répond
            // ensuite en 422. Sans ce garde-fou, l'expression plante en 500.
            securityPostDenormalize: "object.getAnimal() === null or object.getAnimal().getOwner() == user",
        ),
        // `animal` étant modifiable, on vérifie l'animal d'origine puis celui de destination.
        new Patch(
            security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')",
            securityPostDenormalize: "object.getAnimal() === null or object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')",
        ),
        new Delete(security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')"),
    ]
)]
#[ApiFilter(SearchFilter::class, properties: ['animal' => 'exact'])]
#[ApiFilter(OrderFilter::class, properties: ['recordedAt'])]
class WeightRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['weight:write'])]
    #[Assert\NotNull]
    // En grammes : un entier exact, sans arrondi de décimal, et assez fin pour
    // un chaton comme pour un cheval. La borne (2 t) couvre les chevaux de trait
    // et reste loin du maximum de la colonne INT, qui renverrait sinon une 500.
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(2_000_000)]
    private ?int $weight = null;

    #[ORM\Column]
    #[Groups(['weight:write'])]
    #[Assert\NotNull]
    // Pas 'today' (minuit) : la date peut porter une heure, et une pesée faite plus
    // tôt dans la journée serait refusée. Les deux heures de marge couvrent l'écart
    // entre la France et PHP, en UTC : peu après minuit, la date du jour envoyée
    // par le formulaire y est encore celle du lendemain.
    #[Assert\LessThanOrEqual('+2 hours', message: 'La date de pesée ne peut pas être dans le futur.')]
    private ?\DateTimeImmutable $recordedAt = null;

    #[ORM\ManyToOne(inversedBy: 'weightRecords')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['weight:write'])]
    #[Assert\NotNull]
    private ?Animal $animal = null;

    /** Un animal ne peut pas être pesé avant sa naissance. */
    #[Assert\Callback]
    public function validateRecordedAt(ExecutionContextInterface $context): void
    {
        $birthdate = $this->animal?->getBirthdate();
        // Champs manquants : NotNull s'en charge déjà.
        if (null === $this->recordedAt || null === $birthdate) {
            return;
        }

        if ($this->recordedAt < $birthdate) {
            $context->buildViolation('La date de pesée ne peut pas précéder la naissance.')
                ->atPath('recordedAt')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWeight(): ?int
    {
        return $this->weight;
    }

    public function setWeight(int $weight): static
    {
        $this->weight = $weight;

        return $this;
    }

    public function getRecordedAt(): ?\DateTimeImmutable
    {
        return $this->recordedAt;
    }

    public function setRecordedAt(\DateTimeImmutable $recordedAt): static
    {
        $this->recordedAt = $recordedAt;

        return $this;
    }

    public function getAnimal(): ?Animal
    {
        return $this->animal;
    }

    public function setAnimal(?Animal $animal): static
    {
        $this->animal = $animal;

        return $this;
    }
}
