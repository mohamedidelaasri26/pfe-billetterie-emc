<?php

namespace App\Entity;

use App\Enum\StatutBillet;
use App\Repository\BilletRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: BilletRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_billet_code_qr', fields: ['codeQr'])]
#[ORM\UniqueConstraint(name: 'uniq_billet_place_active', columns: ['representation_id', 'place_id', 'verrou_actif'])]
class Billet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'billets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Commande $commande = null;

    #[ORM\ManyToOne(inversedBy: 'billets')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Representation $representation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Place $place = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Tarif $tarif = null;

    /** Prix unitaire figé au moment de la réservation (en centimes) */
    #[ORM\Column]
    private int $prixUnitaire = 0;

    #[ORM\Column(enumType: StatutBillet::class)]
    private StatutBillet $statut = StatutBillet::RESERVE;

    /**
     * Vaut true tant que le billet occupe la place (RESERVE, VALIDE, UTILISE),
     * et NULL dès qu'il est ANNULE afin de permettre la revente via MySQL UNIQUE.
     */
    #[ORM\Column(nullable: true)]
    private ?bool $verrouActif = true;

    #[ORM\Column(length: 64)]
    private string $codeQr = '';

    public function __construct()
    {
        $this->codeQr = Uuid::v4()->toRfc4122();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): ?Commande
    {
        return $this->commande;
    }

    public function setCommande(?Commande $commande): static
    {
        $this->commande = $commande;

        return $this;
    }

    public function getRepresentation(): ?Representation
    {
        return $this->representation;
    }

    public function setRepresentation(?Representation $representation): static
    {
        $this->representation = $representation;

        return $this;
    }

    public function getPlace(): ?Place
    {
        return $this->place;
    }

    public function setPlace(?Place $place): static
    {
        $this->place = $place;

        return $this;
    }

    public function getTarif(): ?Tarif
    {
        return $this->tarif;
    }

    public function setTarif(?Tarif $tarif): static
    {
        $this->tarif = $tarif;

        return $this;
    }

    public function getPrixUnitaire(): int
    {
        return $this->prixUnitaire;
    }

    public function setPrixUnitaire(int $prixUnitaire): static
    {
        $this->prixUnitaire = $prixUnitaire;

        return $this;
    }

    public function getPrixFormatte(): string
    {
        return number_format($this->prixUnitaire / 100, 2, ',', ' ') . ' MAD';
    }

    public function getStatut(): StatutBillet
    {
        return $this->statut;
    }

    public function setStatut(StatutBillet $statut): static
    {
        $this->statut = $statut;
        $this->verrouActif = ($statut === StatutBillet::ANNULE) ? null : true;

        return $this;
    }

    public function isVerrouActif(): ?bool
    {
        return $this->verrouActif;
    }

    public function getCodeQr(): string
    {
        return $this->codeQr;
    }

    public function setCodeQr(string $codeQr): static
    {
        $this->codeQr = $codeQr;

        return $this;
    }
}
