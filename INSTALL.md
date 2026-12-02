# Guide d'installation (`INSTALL.md`)

Ce guide permet d'installer et de démarrer l'application **Billetterie — Salle EMC Souss Massa** sur une machine propre en une seule commande grâce à Docker Compose.

---

## 1. Prérequis

- **Docker** (24+ ou Docker Desktop) et **Docker Compose v2** (`docker compose version`)
- **Git**
- Ports disponibles sur la machine hôte :
  - `8080` (application web Nginx / Symfony)
  - `3307` (MySQL 8 exposé optionnellement vers l'hôte)

Aucun PHP, Composer ni MySQL local n'est requis sur le poste hôte.

---

## 2. Installation et démarrage en une commande

```bash
git clone https://github.com/mohamedidelaasri26/pfe-billetterie-emc.git
cd pfe-billetterie-emc
cp .env.example .env.local
docker compose up -d --build
```

> **Note** : même sans copier `.env.example` vers `.env.local`, `docker-compose.yml` fournit des valeurs de développement prêtes à l'emploi.

### Ce que fait automatiquement le démarrage :
1. Construit l'image PHP 8.3 FPM (`pdo_mysql`, `intl`, `zip`, `gd`, `opcache`) et démarre MySQL 8.0 + Nginx.
2. Installe automatiquement les dépendances Composer si le dossier `vendor/` est absent.
3. Attend que MySQL soit sain puis exécute les migrations Doctrine (`doctrine:migrations:migrate`).
4. Si la base est vide, charge automatiquement les données de démonstration (`doctrine:fixtures:load`) :
   - 1 salle de **400 places** avec 2 configurations (*Théâtre assis 400 places* et *Concert Fosse 160 + Gradins 240*)
   - 3 événements, 4 représentations, 4 tarifs, 4 comptes utilisateurs et des ventes initiales.

Une fois les conteneurs démarrés (environ 30 à 60 secondes au premier lancement), ouvrez :
- **Application web** : [http://localhost:8080](http://localhost:8080)

---

## 3. Comptes de démonstration

| Rôle | Email | Mot de passe | Périmètre |
|---|---|---|---|
| **Administrateur** | `admin@billetterie.local` | `Admin123!` | Tableau de bord, back-office, annulation de représentations, guichet |
| **Guichetier** | `guichet@billetterie.local` | `Guichet123!` | Vente au guichet, tarif `INVITATION`, espèces, contrôle QR code |
| **Client** | `client@billetterie.local` | `Client123!` | Plan de salle, réservation 15 min, paiement, billets QR/PDF, annulation |
| **Client 2** | `client2@billetterie.local` | `Client123!` | Compte client secondaire pour tester la concurrence |

Des boutons de pré-remplissage rapide sont disponibles directement sur la page `/connexion`.

---

## 4. Commandes utiles

### Exécuter les tests automatisés (PHPUnit)
```bash
docker compose exec php php bin/console --env=test doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/phpunit --testdox
```

### Réinitialiser la base de démonstration
```bash
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

### Exécuter manuellement l'expiration des réservations (> 15 min)
```bash
docker compose exec php php bin/console app:reservations:expirer
```

### Consulter les logs
```bash
docker compose logs -f php nginx
```

### Activer la synchronisation Google Sheets (optionnel — Niveau 4)
1. Créez un compte de service Google Cloud avec l'API **Google Sheets** activée et partagez votre feuille de calcul (avec écriture) à l'adresse email du compte de service.
2. Placez le fichier JSON téléchargé dans `config/secrets/google-service-account.json` (ignoré par Git).
3. Dans `.env.local`, activez :
   ```dotenv
   GOOGLE_SHEETS_ENABLED=true
   GOOGLE_SHEETS_SPREADSHEET_ID=votre_spreadsheet_id
   GOOGLE_SHEETS_RANGE=Ventes!A:I
   ```
   En l'absence de clé JSON, l'application bascule proprement en mode fallback/journalisation sans bloquer les ventes.

---

## 5. Dépannage courant

- **Le port `8080` est déjà occupé** : modifiez `"8080:80"` en `"8081:80"` dans `docker-compose.yml` puis relancez `docker compose up -d`.
- **Erreur de droits sur `var/cache` ou `var/log`** :
  ```bash
  docker compose exec php chmod -R 777 var
  ```
- **La base `billetterie_test` n'existe pas (si le volume MySQL existait avant l'ajout de `init.sql`)** :
  ```bash
  docker compose exec mysql mysql -uroot -proot_dev -e "CREATE DATABASE IF NOT EXISTS billetterie_test; GRANT ALL PRIVILEGES ON billetterie_test.* TO 'billetterie'@'%'; FLUSH PRIVILEGES;"
  ```
- **Repartir de zéro (suppression des volumes)** :
  ```bash
  docker compose down -v
  docker compose up -d --build
  ```
