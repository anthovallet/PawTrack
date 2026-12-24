<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use App\Repository\MedicalPlanRepository;
use App\State\MedicalPlanDeleteProcessor;
use App\State\MedicalPlanProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MedicalPlanRepository::class)]
#[ApiFilter(SearchFilter::class, properties: ['animal' => 'exact'])]
#[ApiResource(
    normalizationContext: ['groups' => ['plan:read']],
    // Sans groupe d'écriture, API Platform accepte n'importe quelle propriété
    // accessible — `medicalEvents` compris, qu'un client pourrait alors
    // réaffecter à la main.
    //
    // Un seul groupe pour POST et PATCH : les champs figés en modification ne
    // sont pas retirés du groupe (ils seraient ignorés sans rien dire), ils
    // sont refusés en 422 par MedicalPlanProcessor.
    denormalizationContext: ['groups' => ['plan:write']],
    operations: [
        new GetCollection(),
        new Get(security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')"),
        new Post(
            security: "is_granted('ROLE_USER')",
            // `animal` absent : on laisse passer, la validation (NotNull) répond
            // ensuite en 422. Sans ce garde-fou, l'expression plante en 500.
            securityPostDenormalize: "object.getAnimal() === null or object.getAnimal().getOwner() == user",
            processor: MedicalPlanProcessor::class,
        ),
        // Pas de PUT : il remplace l'objet entier, donc remettrait à zéro le curseur
        // système `lastExecutedAt`. PATCH couvre le besoin.
        //
        // `animal` étant dans le groupe d'écriture, les deux contrôles restent
        // nécessaires : `security` vérifie qu'on possède le plan d'origine,
        // `securityPostDenormalize` qu'on possède l'animal envoyé. Viser l'animal
        // d'un autre compte donne donc 403 avant même le processor ; viser un
        // autre de ses animaux donne 422 (champ figé).
        new Patch(
            security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')",
            securityPostDenormalize: "object.getAnimal() === null or object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')",
            processor: MedicalPlanProcessor::class,
        ),
        new Delete(
            security: "object.getAnimal().getOwner() == user or is_granted('ROLE_ADMIN')",
            processor: MedicalPlanDeleteProcessor::class,
        ),
    ]
)]
class MedicalPlan
{
    /**
     * Unités de récurrence acceptées. `frequency` finit dans un DateTime::modify() :
     * une valeur hors liste ferait échouer le calcul de la prochaine échéance.
     */
    public const FREQUENCY_UNITS = ['day', 'week', 'month', 'year'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['plan:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['plan:read', 'plan:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    #[ORM\ManyToOne(inversedBy: 'medicalPlans')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['plan:read', 'plan:write'])]
    #[Assert\NotNull]
    private ?MedicalType $medicalType = null;

    #[ORM\ManyToOne]
    #[Groups(['plan:read', 'plan:write'])]
    private ?Protection $protection = null;

    // Unité de récurrence, combinée à frequencyValue : ('month', 3) => tous les 3 mois.
    #[ORM\Column(length: 255)]
    #[Groups(['plan:read', 'plan:write'])]
    #[Assert\NotNull]
    #[Assert\Choice(choices: self::FREQUENCY_UNITS)]
    private ?string $frequency = null;

    #[ORM\Column]
    #[Groups(['plan:read', 'plan:write'])]
    #[Assert\NotNull]
    #[Assert\Positive]
    // Au-delà, la prochaine échéance pourrait sortir des dates que MySQL sait
    // stocker (an 9999) : le plan serait créé, puis planterait au premier soin fait.
    #[Assert\LessThanOrEqual(365)]
    private ?int $frequencyValue = null;

    // En écriture seule : le client doit désigner l'animal à la création, mais
    // il consulte toujours les plans depuis la fiche de cet animal — le relire
    // dans chaque réponse n'apprendrait rien.
    #[ORM\ManyToOne(inversedBy: 'medicalPlans')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['plan:write'])]
    #[Assert\NotNull]
    private ?Animal $animal = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['plan:read'])]
    private ?\DateTimeImmutable $lastExecutedAt = null;

    #[ORM\Column()]
    #[Groups(['plan:read', 'plan:write'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $startsAt = null;

    /**
     * @var Collection<int, MedicalEvent>
     */
    #[ORM\OneToMany(targetEntity: MedicalEvent::class, mappedBy: 'medicalPlan')]
    private Collection $medicalEvents;

    public function __construct()
    {
        $this->medicalEvents = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getMedicalType(): ?MedicalType
    {
        return $this->medicalType;
    }

    public function setMedicalType(?MedicalType $medicalType): static
    {
        $this->medicalType = $medicalType;

        return $this;
    }

    public function getFrequency(): ?string
    {
        return $this->frequency;
    }

    public function setFrequency(string $frequency): static
    {
        $this->frequency = $frequency;

        return $this;
    }

    public function getFrequencyValue(): ?int
    {
        return $this->frequencyValue;
    }

    public function setFrequencyValue(int $frequencyValue): static
    {
        $this->frequencyValue = $frequencyValue;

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

    public function getLastExecutedAt(): ?\DateTimeImmutable
    {
        return $this->lastExecutedAt;
    }

    public function setLastExecutedAt(?\DateTimeImmutable $lastExecutedAt): static
    {
        $this->lastExecutedAt = $lastExecutedAt;

        return $this;
    }

     public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(?\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    /**
     * @return Collection<int, MedicalEvent>
     */
    public function getMedicalEvents(): Collection
    {
        return $this->medicalEvents;
    }

    public function addMedicalEvent(MedicalEvent $medicalEvent): static
    {
        if (!$this->medicalEvents->contains($medicalEvent)) {
            $this->medicalEvents->add($medicalEvent);
            $medicalEvent->setMedicalPlan($this);
        }

        return $this;
    }

    public function removeMedicalEvent(MedicalEvent $medicalEvent): static
    {
        if ($this->medicalEvents->removeElement($medicalEvent)) {
            // set the owning side to null (unless already changed)
            if ($medicalEvent->getMedicalPlan() === $this) {
                $medicalEvent->setMedicalPlan(null);
            }
        }

        return $this;
    }

    public function getProtection(): ?Protection
    {
        return $this->protection;
    }

    public function setProtection(?Protection $protection): static
    {
        $this->protection = $protection;

        return $this;
    }

}
