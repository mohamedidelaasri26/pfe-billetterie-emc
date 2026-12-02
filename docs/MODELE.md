# Modèle de données — Billetterie d'une salle de spectacle

## Vue d'ensemble

Le modèle de données répond au besoin de gérer une salle de spectacle polyvalente de **400 places** accueillant des concerts, pièces de théâtre et conférences, avec vente **en ligne** et **au guichet**.

Les principes structurants du modèle sont :
1. **Réutilisabilité de la salle et flexibilité des configurations** : une `Salle` possède une ou plusieurs `ConfigurationSalle` (ex. *Assis numéroté 400 places* ou *Concert fosse debout 150 + gradins 250*), chacune découpée en `Zone` et en `Place`.
2. **Séparation claire entre offre, tarification et ventes** : un `Evenement` se décline en `Representation`, et chaque `Representation` définit ses prix par zone et par tarif via `TarifRepresentation`.
3. **Intégrité absolue contre les doubles ventes** : chaque `Billet` porte un attribut nullable `verrouActif` (`true`/`1` tant que le billet est réservé, valide ou utilisé ; `NULL` lorsqu'il est annulé ou expiré) couplé à un index d'unicité MySQL `UNIQUE(representation_id, place_id, verrou_actif)`.
4. **Immutabilité comptable** : le prix payé (`prixUnitaire`) est copié sur le `Billet` lors de la commande, afin de préserver l'historique des ventes et recettes même si la grille tarifaire évolue ensuite.

---

## Diagramme Entité-Relation (Mermaid)

```mermaid
erDiagram
    UTILISATEUR {
        int id PK
        string email UK
        json roles
        string password
        string nom
        string prenom
        string telephone
        datetime created_at
    }

    SALLE {
        int id PK
        string nom
        string adresse
        int capacite_max
    }

    CONFIGURATION_SALLE {
        int id PK
        int salle_id FK
        string nom
        int capacite_totale
        bool est_defaut
    }

    ZONE {
        int id PK
        int configuration_id FK
        string nom
        string code
        int capacite
        bool est_numerotee
        string couleur_plan
    }

    PLACE {
        int id PK
        int zone_id FK
        string rangee
        int numero
        string code
        int pos_x
        int pos_y
    }

    EVENEMENT {
        int id PK
        string titre
        text description
        string categorie
        int duree_minutes
        string affiche_url
        bool actif
    }

    REPRESENTATION {
        int id PK
        int evenement_id FK
        int configuration_salle_id FK
        datetime date_heure
        string statut
    }

    TARIF {
        int id PK
        string code UK
        string libelle
        json roles_autorises
        int quantite_min
        bool actif
    }

    TARIF_REPRESENTATION {
        int id PK
        int representation_id FK
        int zone_id FK
        int tarif_id FK
        int prix_centimes
    }

    COMMANDE {
        int id PK
        string reference UK
        int client_id FK
        int vendeur_id FK
        string canal
        string statut
        int montant_total
        datetime expires_at
        datetime payee_at
        datetime annulee_at
        datetime created_at
    }

    BILLET {
        int id PK
        int commande_id FK
        int representation_id FK
        int place_id FK
        int tarif_id FK
        int prix_unitaire
        string statut
        bool verrou_actif
        string code_qr UK
    }

    PAIEMENT {
        int id PK
        int commande_id FK
        string type
        string mode
        int montant
        string statut
        string reference_externe
        datetime created_at
    }

    SALLE ||--o{ CONFIGURATION_SALLE : "possède"
    CONFIGURATION_SALLE ||--o{ ZONE : "contient"
    ZONE ||--o{ PLACE : "regroupe"
    EVENEMENT ||--o{ REPRESENTATION : "programme"
    CONFIGURATION_SALLE ||--o{ REPRESENTATION : "utilise"
    REPRESENTATION ||--o{ TARIF_REPRESENTATION : "définit"
    ZONE ||--o{ TARIF_REPRESENTATION : "tarife"
    TARIF ||--o{ TARIF_REPRESENTATION : "applique"
    UTILISATEUR ||--o{ COMMANDE : "achète (client)"
    UTILISATEUR ||--o{ COMMANDE : "encaisse (vendeur)"
    COMMANDE ||--o{ BILLET : "contient"
    REPRESENTATION ||--o{ BILLET : "émet"
    PLACE ||--o{ BILLET : "occupe"
    TARIF ||--o{ BILLET : "facture"
    COMMANDE ||--o{ PAIEMENT : "trace"
```

---

## Explication des choix de conception

### 1. Montants stockés en centimes (`int`)
Tous les montants (`prixCentimes`, `prixUnitaire`, `montantTotal`, `montant`) sont stockés sous forme d'entiers en centimes (ex. `15000` pour `150,00 MAD`). Cela évite toute erreur d'arrondi liée aux nombres à virgule flottante.

### 2. Verrouillage des places via `verrouActif` + contrainte `UNIQUE`
Une place peut être réservée, puis libérée (panier expiré ou commande annulée), puis vendue à un autre client. Une simple contrainte `UNIQUE(representation_id, place_id)` bloquerait la revente tout en gardant l'historique.

En MySQL 8, un index `UNIQUE(representation_id, place_id, verrou_actif)` autorise autant de lignes annulées que nécessaire lorsque `verrou_actif IS NULL`, mais garantit **au niveau du moteur InnoDB** qu'il ne peut exister au plus **qu'un seul billet actif (`verrou_actif = 1`)** par couple `(representation, place)`. En complément, le service de réservation exécute un verrouillage pessimiste (`SELECT ... FOR UPDATE`) dans une transaction Doctrine.

### 3. Zones assises numérotées et fosse debout unifiées
Lorsque `Zone.estNumerotee` vaut `false` (ex. *Fosse debout*), les emplacements de capacité sont tout de même matérialisés par des lignes `Place` (`FOSSE-001` à `FOSSE-150`). Sur l'interface client, l'utilisateur sélectionne simplement une quantité ; côté métier, le service alloue les places libres disponibles avec exactement le même mécanisme de transaction, d'expiration, de QR code et de statistiques de remplissage.

### 4. Traçabilité des paiements et remboursements
L'entité `Paiement` distingue les mouvements `PAIEMENT` et `REMBOURSEMENT` ainsi que le mode (`CARTE`, `ESPECES`, `SIMULATION`), ce qui rend les calculs de chiffre d'affaires net et les annulations auditables.
