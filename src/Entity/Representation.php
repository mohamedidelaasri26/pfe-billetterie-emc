<?php

namespace App\Entity;

use App\Enum\StatutRepresentation;
use App\Repository\RepresentationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RepresentationRepository::class)]
class Representation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'representations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Evenement $evenement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?ConfigurationSalle $configurationSalle = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateHeure;

    #[ORM\Column(enumType: StatutRepresentation::class)]
    private StatutRepresentation $statut = StatutRepresentation::OUVERTE;

    /** @var Collection<int, TarifRepresentation> */
    #[ORM\OneToMany(targetEntity: TarifRepresentation::class, mappedBy: 'representation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $tarifRepresentations;

    /** @var Collection<int, Billet> */
    #[ORM\OneToMany(targetEntity: Billet::class, mappedBy: 'representation')]
    private Collection $billets;

    public function __construct()
    {
        $this->dateHeure = new \DateTimeImmutable('+7 days');
        $this->tarifRepresentations = new ArrayCollection();
        $this->billets = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEvenement(): ?Evenement
    {
        return $this->evenement;
    }

    public function setEvenement(?Evenement $evenement): static
    {
        $this->evenement = $evenement;

        return $this;
    }

    public function getConfigurationSalle(): ?ConfigurationSalle
    {
        return $this->configurationSalle;
    }

    public function setConfigurationSalle(?ConfigurationSalle $configurationSalle): static
    {
        $this->configurationSalle = $configurationSalle;

        return $this;
    }

    public function getDateHeure(): \DateTimeImmutable
    {
        return $this->dateHeure;
    }

    public function setDateHeure(\DateTimeImmutable $dateHeure): static
    {
        $this->dateHeure = $dateHeure;

        return $this;
    }

    public function getStatut(): StatutRepresentation
    {
        return $this->statut;
    }

    public function setStatut(StatutRepresentation $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function estOuverteALaVente(): bool
    {
        return $this->statut === StatutRepresentation::OUVERTE;
    }

    /** @return Collection<int, TarifRepresentation> */
    public function getTarifRepresentations(): Collection
    {
        return $this->tarifRepresentations;
    }

    public function addTarifRepresentation(TarifRepresentation $tarifRepresentation): static
    {
        if (!$this->tarifRepresentations->contains($tarifRepresentation)) {
            $this->tarifRepresentations->add($tarifRepresentation);
            $tarifRepresentation->setRepresentation($this);
        }

        return $this;
    }

    /** @return Collection<int, Billet> */
    public function getBillets(): Collection
    {
        return $this->billets;
    }

    public function __toString(): string
    {
        return ($this->evenement?->getTitre() ?? 'Représentation') . ' — ' . $this->dateHeure->format('d/m/Y H:i');
    }
}
