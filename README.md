# Billetterie d'une salle de spectacle — PFE Challenge EMC (Sujet 1)

Application web de billetterie en ligne et au guichet pour une salle de spectacle polyvalente de **400 places** (concerts, théâtre, conférences), développée avec **Symfony 7.4**, **PHP 8.3**, **MySQL 8.0** et **Doctrine ORM**.

---

## Niveaux atteints

- [x] **Niveau 1 — Modéliser** : Schéma relationnel complet (12 entités), migrations MySQL, fixtures réalistes (salle 400 places, 2 configurations *Assis* et *Fosse debout + Gradins*, événements, grilles tarifaires, ventes), back-office CRUD.
- [x] **Niveau 2 — Règles métier & Tests** : Anti double-vente par verrouillage pessimiste (`SELECT ... FOR UPDATE`) + contrainte SQL `UNIQUE(representation_id, place_id, verrou_actif)`, réservation temporaire de **15 minutes** avec libération automatique, gestion d'échec de paiement, annulation & remboursement (commande et représentation entière), **10 tests PHPUnit** (43 assertions) sur MySQL 8.
- [x] **Niveau 3 — En faire un produit** : Authentification et rôles (`ROLE_CLIENT`, `ROLE_GUICHETIER`, `ROLE_ADMIN`), plan de salle interactif par zone et rangée, vente au guichet, contrôle d'accès QR code, billets HTML imprimables et **PDF téléchargeables avec QR code**, tableau de bord (taux de remplissage par représentation et par zone, recettes par tarif).
- [x] **Niveau 5 — Livrer** : Stack Docker complète (`php` + `nginx` + `mysql`) démarrable en une commande avec migrations et fixtures automatiques, et guide [`INSTALL.md`](INSTALL.md).
- [x] **Niveau 4 — S'ouvrir au monde** : Synchronisation automatique des ventes et remboursements vers Google Sheets via JWT Service Account / API Sheets v4 (avec mode fallback/journalisation locale si aucun secret JSON n'est configuré).

**Tous les niveaux (1 à 5) sont implémentés et couverts par 12 tests PHPUnit.**

---

## Architecture et documentation

- [`docs/MODELE.md`](docs/MODELE.md) : Diagramme Entité-Relation Mermaid et justification des choix de modélisation.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) : Journal chronologique des décisions et réponses justifiées aux **5 « Questions à trancher »** du sujet.
- [`INSTALL.md`](INSTALL.md) : Guide d'installation pas à pas, comptes de démonstration et dépannage.

---

## Lancement rapide

```bash
git clone https://github.com/mohamedidelaasri26/pfe-billetterie-emc.git
cd pfe-billetterie-emc
docker compose up -d --build
```

Ouvrez ensuite [http://localhost:8080](http://localhost:8080).

### Lancer les tests automatisés

```bash
docker compose exec php php bin/console --env=test doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/phpunit --testdox
```
