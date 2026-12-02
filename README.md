# Billetterie d'une salle de spectacle — PFE Challenge EMC (Sujet 1)

Application web de billetterie en ligne et au guichet pour une salle de spectacle de **400 places** (concerts, pièces de théâtre, conférences), développée avec **Symfony 7.4**, **PHP 8.3**, **MySQL 8** et **Doctrine ORM**.

## Documentation de conception
- [Modèle de données (`docs/MODELE.md`)](docs/MODELE.md)
- [Décisions d'architecture et réponses aux 5 « Questions à trancher » (`docs/DECISIONS.md`)](docs/DECISIONS.md)

## Avancement (en cours de développement)
- [x] Initialisation Symfony 7.4, environnement Docker PHP/MySQL, documentation d'architecture
- [ ] Niveau 1 : Modèle de données, migrations, fixtures (400 places) et back-office
- [ ] Niveau 2 : Règles métier (anti double-vente, expiration, annulation/remboursement) et tests PHPUnit
- [ ] Niveau 3 : Rôles, plan de salle interactif, billets QR code et tableau de bord
- [ ] Niveau 5 : Livraison Docker clé en main (`INSTALL.md`)
- [ ] Niveau 4 : Synchronisation Google Sheets

## Lancement rapide (développement)
```bash
cp .env.example .env.local
docker compose up -d --build
```
