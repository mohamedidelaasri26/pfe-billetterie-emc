<?php

namespace App\Entity;

use App\Repository\TarifRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TarifRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_tarif_code', fields: ['code'])]
class Tarif
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    private string $code = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $libelle = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $rolesAutorises = ['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'];

    #[ORM\Column]
    #[Assert\Positive]
    private int $quantiteMin = 1;

    #[ORM\Column]
    private bool $actif = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper(trim($code));

        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** @return list<string> */
    public function getRolesAutorises(): array
    {
        return $this->rolesAutorises;
    }

    /** @param list<string> $rolesAutorises */
    public function setRolesAutorises(array $rolesAutorises): static
    {
        $this->rolesAutorises = array_values(array_unique($rolesAutorises));

        return $this;
    }

    public function estAutorisePourRoles(array $userRoles): bool
    {
        return count(array_intersect($this->rolesAutorises, $userRoles)) > 0;
    }

    public function getQuantiteMin(): int
    {
        return $this->quantiteMin;
    }

    public function setQuantiteMin(int $quantiteMin): static
    {
        $this->quantiteMin = $quantiteMin;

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

    public function __toString(): string
    {
        return $this->libelle;
    }
}
