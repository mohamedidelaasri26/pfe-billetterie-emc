<?php

namespace App\Entity;

use App\Repository\ZoneRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ZoneRepository::class)]
class Zone
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'zones')]
    #[ORM\JoinColumn(nullable: false)]
    private ?ConfigurationSalle $configuration = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $nom = '';

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    private string $code = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $capacite = 0;

    #[ORM\Column]
    private bool $estNumerotee = true;

    #[ORM\Column(length: 20)]
    private string $couleurPlan = '#3b82f6';

    /** @var Collection<int, Place> */
    #[ORM\OneToMany(targetEntity: Place::class, mappedBy: 'zone', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['posY' => 'ASC', 'posX' => 'ASC', 'numero' => 'ASC'])]
    private Collection $places;

    public function __construct()
    {
        $this->places = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConfiguration(): ?ConfigurationSalle
    {
        return $this->configuration;
    }

    public function setConfiguration(?ConfigurationSalle $configuration): static
    {
        $this->configuration = $configuration;

        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper($code);

        return $this;
    }

    public function getCapacite(): int
    {
        return $this->capacite;
    }

    public function setCapacite(int $capacite): static
    {
        $this->capacite = $capacite;

        return $this;
    }

    public function isEstNumerotee(): bool
    {
        return $this->estNumerotee;
    }

    public function setEstNumerotee(bool $estNumerotee): static
    {
        $this->estNumerotee = $estNumerotee;

        return $this;
    }

    public function getCouleurPlan(): string
    {
        return $this->couleurPlan;
    }

    public function setCouleurPlan(string $couleurPlan): static
    {
        $this->couleurPlan = $couleurPlan;

        return $this;
    }

    /** @return Collection<int, Place> */
    public function getPlaces(): Collection
    {
        return $this->places;
    }

    public function addPlace(Place $place): static
    {
        if (!$this->places->contains($place)) {
            $this->places->add($place);
            $place->setZone($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
