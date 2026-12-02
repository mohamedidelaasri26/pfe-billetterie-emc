# Journal des décisions et hypothèses (`docs/DECISIONS.md`)

Ce document consigne les arbitrages fonctionnels et techniques pris tout au long du projet, y compris les réponses justifiées aux **5 « Questions à trancher »** du sujet 1.

---

## Réponses aux 5 « Questions à trancher »

### 1. Le prix d'un billet déjà vendu change-t-il si le tarif est modifié ensuite ?
- **Décision : Non.**
- **Justification** : Au moment de la réservation/validation, le prix applicable (`TarifRepresentation.prixCentimes`) est copié dans `Billet.prixUnitaire` et sommé dans `Commande.montantTotal`. Modifier ultérieurement un tarif ou la grille d'une représentation n'affecte que les futures commandes. Cela garantit la valeur contractuelle du billet émis et la fiabilité des rapports de recettes historiques.

### 2. Une représentation peut-elle utiliser une configuration de salle différente (ex. fosse debout pour un concert) ?
- **Décision : Oui.**
- **Justification** : La `Salle` porte plusieurs `ConfigurationSalle` (par défaut *Assis 400 places*, et *Concert Fosse Debout 150 + Gradins 250*), et chaque `Representation` référence la configuration choisie à sa création. Pour une zone non numérotée (`estNumerotee = false`), les emplacements unitaires sont matérialisés en base sans numéro de fauteuil visible : le client choisit une quantité, tandis que le moteur anti-double-vente, l'expiration et la génération de QR codes restent identiques.

### 3. Que devient une place dont le paiement n'aboutit pas ?
- **Décision : Elle est libérée automatiquement et remise en vente.**
- **Justification** : Lors de la sélection de places, une `Commande` passe au statut `EN_ATTENTE` avec une date limite `expiresAt` fixée à **15 minutes** (`RESERVATION_TTL_MINUTES=15`).
  - Si le paiement échoue explicitement ou si le client annule avant paiement, la commande passe à `ANNULEE`, ses billets passent à `ANNULE` et `verrouActif` passe à `NULL`.
  - Si le délai de 15 minutes expire, un nettoyage automatique (déclenché à la volée avant chaque vérification de disponibilité ainsi que via la commande CLI `app:reservations:expirer`) passe la commande à `EXPIREE` et libère les places (`verrouActif = NULL`).

### 4. Que se passe-t-il pour les billets vendus si une représentation est annulée ?
- **Décision : Tous les billets valides sont invalidés et les commandes payées sont remboursées intégralement.**
- **Justification** : L'annulation d'une `Representation` (`statut = ANNULEE`) s'exécute dans une transaction :
  1. Toute nouvelle vente sur cette représentation est bloquée.
  2. Les commandes `EN_ATTENTE` passent à `EXPIREE` et leurs billets sont annulés.
  3. Les commandes `PAYEE` passent à `REMBOURSEE`, un mouvement `Paiement` de type `REMBOURSEMENT` est enregistré pour le montant total, et tous leurs billets passent à `ANNULE` (`verrouActif = NULL`), invalidant leurs QR codes au contrôle d'accès.

### 5. Qui a le droit de vendre à quel tarif ?
- **Décision : Contrôle strict par rôle côté serveur via `Tarif.rolesAutorises`.**
- **Justification** :
  - `ROLE_CLIENT` (achat en ligne) : accès aux tarifs publics (`PLEIN`, `REDUIT`, `GROUPE` dès `quantiteMin = 5` billets).
  - `ROLE_GUICHETIER` (vente au guichet) : accès aux tarifs publics ainsi qu'aux tarifs `GROUPE` et `INVITATION` (émission de billets gratuits ou exonérés contrôlée par le personnel de la salle).
  - `ROLE_ADMIN` : accès complet à tous les tarifs et à la configuration des grilles tarifaires.
  Cette vérification est appliquée côté serveur lors de la création de commande afin d'empêcher toute manipulation de requête HTTP par un client.

---

## Journal chronologique des décisions techniques

### 2026-12-02 — Initialisation et choix d'architecture
- **Stack retenue** : Symfony 7.4 LTS, PHP 8.3, MySQL 8.0, Doctrine ORM & Migrations, Twig + Bootstrap 5.
- **Pragmatisme architectural** : Architecture classique Symfony (Contrôleurs légers -> Services métier transactionnels -> Repositories Doctrine). Pas de CQRS/DDD lourd afin de rester lisible, maintenable et focalisé sur les règles métier critiques.
- **Devise d'affichage** : Dirham marocain (`MAD`) pour coller au contexte local du challenge, avec stockage en centimes (`int`) pour la précision arithmétique.
- **Environnement de développement** : Conteneurisation Docker dès le départ (`php:8.3-fpm-alpine` + `mysql:8.0`) afin de garantir la parité dev / livraison (Niveau 5).

### 2026-12-02 — Gestion transactionnelle dans `ReservationService` (Niveau 2)
- **Décision** : Utiliser les transactions DBAL explicites (`beginTransaction()` / `commit()` / `rollBack()`) couplées à `LockMode::PESSIMISTIC_WRITE` (`SELECT ... FOR UPDATE`) plutôt que `EntityManager::wrapInTransaction()`.
- **Justification** : `EntityManager::wrapInTransaction()` ferme définitivement l'`EntityManager` dès qu'une exception métier (`BilletterieException`) est levée et annule les écritures d'audit (ex. enregistrement d'un paiement échoué avant libération des places). Les transactions explicites permettent de valider les transitions d'échec/expiration tout en conservant l'`EntityManager` sain.
