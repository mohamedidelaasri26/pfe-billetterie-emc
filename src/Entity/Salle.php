<?php

namespace App\Entity;

use App\Repository\SalleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SalleRepository::class)]
class Salle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private string $nom = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $adresse = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $capaciteMax = 400;

    /** @var Collection<int, ConfigurationSalle> */
    #[ORM\OneToMany(targetEntity: ConfigurationSalle::class, mappedBy: 'salle', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $configurations;

    public function __construct()
    {
        $this->configurations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getAdresse(): string
    {
        return $this->adresse;
    }

    public function setAdresse(string $adresse): static
    {
        $this->adresse = $adresse;

        return $this;
    }

    public function getCapaciteMax(): int
    {
        return $this->capaciteMax;
    }

    public function setCapaciteMax(int $capaciteMax): static
    {
        $this->capaciteMax = $capaciteMax;

        return $this;
    }

    /** @return Collection<int, ConfigurationSalle> */
    public function getConfigurations(): Collection
    {
        return $this->configurations;
    }

    public function addConfiguration(ConfigurationSalle $configuration): static
    {
        if (!$this->configurations->contains($configuration)) {
            $this->configurations->add($configuration);
            $configuration->setSalle($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
