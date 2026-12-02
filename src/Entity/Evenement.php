<?php

namespace App\Entity;

use App\Enum\CategorieEvenement;
use App\Repository\EvenementRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EvenementRepository::class)]
class Evenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    private string $titre = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private string $description = '';

    #[ORM\Column(enumType: CategorieEvenement::class)]
    private CategorieEvenement $categorie = CategorieEvenement::CONCERT;

    #[ORM\Column]
    #[Assert\Positive]
    private int $dureeMinutes = 90;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $afficheUrl = null;

    #[ORM\Column]
    private bool $actif = true;

    /** @var Collection<int, Representation> */
    #[ORM\OneToMany(targetEntity: Representation::class, mappedBy: 'evenement', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['dateHeure' => 'ASC'])]
    private Collection $representations;

    public function __construct()
    {
        $this->representations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCategorie(): CategorieEvenement
    {
        return $this->categorie;
    }

    public function setCategorie(CategorieEvenement $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    public function getDureeMinutes(): int
    {
        return $this->dureeMinutes;
    }

    public function setDureeMinutes(int $dureeMinutes): static
    {
        $this->dureeMinutes = $dureeMinutes;

        return $this;
    }

    public function getAfficheUrl(): ?string
    {
        return $this->afficheUrl;
    }

    public function setAfficheUrl(?string $afficheUrl): static
    {
        $this->afficheUrl = $afficheUrl;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /** @return Collection<int, Representation> */
    public function getRepresentations(): Collection
    {
        return $this->representations;
    }

    public function addRepresentation(Representation $representation): static
    {
        if (!$this->representations->contains($representation)) {
            $this->representations->add($representation);
            $representation->setEvenement($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->titre;
    }
}
