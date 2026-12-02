<?php

namespace App\Entity;

use App\Enum\CanalCommande;
use App\Enum\StatutCommande;
use App\Repository\CommandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_commande_reference', fields: ['reference'])]
class Commande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40)]
    private string $reference = '';

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    private ?Utilisateur $client = null;

    #[ORM\ManyToOne]
    private ?Utilisateur $vendeur = null;

    #[ORM\Column(enumType: CanalCommande::class)]
    private CanalCommande $canal = CanalCommande::EN_LIGNE;

    #[ORM\Column(enumType: StatutCommande::class)]
    private StatutCommande $statut = StatutCommande::EN_ATTENTE;

    #[ORM\Column]
    private int $montantTotal = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $payeeAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $annuleeAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Billet> */
    #[ORM\OneToMany(targetEntity: Billet::class, mappedBy: 'commande', cascade: ['persist'])]
    private Collection $billets;

    /** @var Collection<int, Paiement> */
    #[ORM\OneToMany(targetEntity: Paiement::class, mappedBy: 'commande', cascade: ['persist'])]
    private Collection $paiements;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->reference = 'CMD-' . $this->createdAt->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $this->billets = new ArrayCollection();
        $this->paiements = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getClient(): ?Utilisateur
    {
        return $this->client;
    }

    public function setClient(?Utilisateur $client): static
    {
        $this->client = $client;

        return $this;
    }

    public function getVendeur(): ?Utilisateur
    {
        return $this->vendeur;
    }

    public function setVendeur(?Utilisateur $vendeur): static
    {
        $this->vendeur = $vendeur;

        return $this;
    }

    public function getCanal(): CanalCommande
    {
        return $this->canal;
    }

    public function setCanal(CanalCommande $canal): static
    {
        $this->canal = $canal;

        return $this;
    }

    public function getStatut(): StatutCommande
    {
        return $this->statut;
    }

    public function setStatut(StatutCommande $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getMontantTotal(): int
    {
        return $this->montantTotal;
    }

    public function setMontantTotal(int $montantTotal): static
    {
        $this->montantTotal = $montantTotal;

        return $this;
    }

    public function getMontantFormatte(): string
    {
        return number_format($this->montantTotal / 100, 2, ',', ' ') . ' MAD';
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function estExpiree(?\DateTimeImmutable $maintenant = null): bool
    {
        $now = $maintenant ?? new \DateTimeImmutable();

        return $this->statut === StatutCommande::EN_ATTENTE
            && $this->expiresAt !== null
            && $this->expiresAt <= $now;
    }

    public function getPayeeAt(): ?\DateTimeImmutable
    {
        return $this->payeeAt;
    }

    public function setPayeeAt(?\DateTimeImmutable $payeeAt): static
    {
        $this->payeeAt = $payeeAt;

        return $this;
    }

    public function getAnnuleeAt(): ?\DateTimeImmutable
    {
        return $this->annuleeAt;
    }

    public function setAnnuleeAt(?\DateTimeImmutable $annuleeAt): static
    {
        $this->annuleeAt = $annuleeAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, Billet> */
    public function getBillets(): Collection
    {
        return $this->billets;
    }

    public function addBillet(Billet $billet): static
    {
        if (!$this->billets->contains($billet)) {
            $this->billets->add($billet);
            $billet->setCommande($this);
        }

        return $this;
    }

    /** @return Collection<int, Paiement> */
    public function getPaiements(): Collection
    {
        return $this->paiements;
    }

    public function addPaiement(Paiement $paiement): static
    {
        if (!$this->paiements->contains($paiement)) {
            $this->paiements->add($paiement);
            $paiement->setCommande($this);
        }

        return $this;
    }
}
