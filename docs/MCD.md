# Ki'soa — Modèle de données

Contexte : élevage porcin. Module spécialisé : **alimentation**.
Contrainte métier : **le stock d'aliment ne doit jamais devenir négatif lors d'une distribution**.
Module personnel : **prévision de rupture d'aliment**.

## Principe SaaS

Chaque table métier porte une clé `farm_id` vers l'exploitation (`farms`).
Un utilisateur ne voit et ne modifie que les données de son exploitation ;
ce contrôle est fait côté serveur (scope global + Policies).
L'administrateur est un compte plateforme sans exploitation (`farm_id` nul).

## Conventions

- Noms techniques en anglais (conventions Laravel), interface en français.
- Les valeurs à choix fermé (types, statuts, catégories) sont stockées en `string`
  et typées côté PHP par des *backed enums* (`app/Enums`).
- Suffixe `_on` : date seule ; suffixe `_at` : date et heure.
- Quantités : `decimal(12,3)` ; montants (Ariary) : `decimal(14,2)`.

## Diagramme entité–relation

Pour la lisibilité, le diagramme ne trace le lien vers `FARMS` que pour les tables
de premier niveau : les autres tables métier portent aussi un `farm_id` (visible
dans leurs attributs). Le lien vers l'auteur (`user_id`) des sorties de lot,
dépenses et recettes n'est pas tracé non plus, et les colonnes `created_at` et
`updated_at` sont omises.

```mermaid
erDiagram
    FARMS ||--o{ USERS : "emploie"
    FARMS ||--o{ BUILDINGS : "possède"
    FARMS ||--o{ PRODUCTIONS : "définit"
    FARMS ||--o{ INPUTS : "stocke"
    FARMS ||--o{ EXPENSES : "engage"
    FARMS ||--o{ REVENUES : "encaisse"
    USERS |o--o{ FARMS : "est responsable de"

    BUILDINGS ||--o{ BATCHES : "héberge"
    PRODUCTIONS ||--o{ BATCHES : "concerne"

    BATCHES ||--o{ ACTIVITIES : "fait l'objet de"
    BATCHES ||--o{ FEED_DISTRIBUTIONS : "reçoit"
    BATCHES ||--o{ RATIONS : "suit"
    BATCHES ||--o{ BATCH_OUTPUTS : "produit"
    BATCHES |o--o{ STOCK_MOVEMENTS : "consomme"
    BATCHES |o--o{ EXPENSES : "coûte"
    BATCHES |o--o{ REVENUES : "rapporte"

    USERS ||--o{ ACTIVITIES : "réalise"
    USERS ||--o{ FEED_DISTRIBUTIONS : "enregistre"
    USERS ||--o{ STOCK_MOVEMENTS : "enregistre"

    INPUTS ||--o{ STOCK_MOVEMENTS : "trace"
    INPUTS ||--o{ FEED_DISTRIBUTIONS : "est distribué"
    INPUTS ||--o{ RATIONS : "compose"
    INPUTS ||--o| STOCK_FORECASTS : "est prévu"

    STOCK_MOVEMENTS |o--o| STOCK_MOVEMENTS : "chaîne (previous_hash)"
    FEED_DISTRIBUTIONS ||--|| STOCK_MOVEMENTS : "génère"
    STOCK_MOVEMENTS |o--o| EXPENSES : "justifie (achat)"
    ACTIVITIES |o--o| EXPENSES : "justifie (coût)"
    BATCH_OUTPUTS |o--o| REVENUES : "justifie (vente)"

    FARMS {
        bigint id PK
        string name
        string location
        string type "farrow | finish | farrow_to_finish"
        int capacity "places"
        bigint manager_id FK "users, nullable"
        string status "active | suspended | archived"
        smallint target_coverage_days "couverture cible du stock"
    }
    USERS {
        bigint id PK
        bigint farm_id FK "nul pour l'admin"
        string name
        string email UK
        string password "bcrypt"
        string role "admin | manager | technician"
        text phone "CHIFFRÉ AES-256"
        bool is_active
    }
    BUILDINGS {
        bigint id PK
        bigint farm_id FK
        string code "unique par exploitation"
        string name
        string type "farrowing | nursery | finishing | gestation | quarantine"
        int capacity
        string location
        string state "operational | maintenance | out_of_service"
        date commissioned_on
    }
    PRODUCTIONS {
        bigint id PK
        bigint farm_id FK
        string name "unique par exploitation"
        string unit
        text description
    }
    BATCHES {
        bigint id PK
        bigint farm_id FK
        bigint building_id FK
        bigint production_id FK
        string code "unique par exploitation"
        date started_on
        date expected_end_on
        date ended_on
        string status "planned | active | completed | cancelled"
        int initial_headcount
        int current_headcount
        decimal initial_avg_weight_kg
        text notes
    }
    ACTIVITIES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint user_id FK
        string type "cleaning | vaccination | weighing | treatment | weaning | transfer | maintenance | observation"
        datetime performed_at
        text description
        decimal cost
    }
    INPUTS {
        bigint id PK
        bigint farm_id FK
        string name "unique par exploitation"
        string category "feed | medicine | veterinary | disinfectant | fuel | consumable"
        string unit
        decimal quantity_available "CHECK >= 0"
        decimal alert_threshold
        decimal unit_price
        decimal package_size
        smallint lead_time_days
        bool is_active
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint farm_id FK
        bigint input_id FK
        bigint batch_id FK "nullable"
        bigint user_id FK
        string type "initial | entry | exit | consumption | adjustment"
        decimal quantity "variation signée"
        decimal stock_before
        decimal stock_after
        decimal unit_price "nullable"
        string reason
        datetime moved_at
        char previous_hash "64 hex, unique avec input_id"
        char hash "64 hex, HMAC-SHA256, unique"
    }
    FEED_DISTRIBUTIONS {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint input_id FK
        bigint user_id FK
        bigint stock_movement_id FK "unique"
        decimal quantity_kg
        datetime distributed_at
        text notes
    }
    RATIONS {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint input_id FK
        decimal kg_per_head_per_day
        date starts_on
        date ends_on "nullable"
    }
    BATCH_OUTPUTS {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint user_id FK
        string type "sale | mortality | culling"
        int head_count
        decimal total_weight_kg
        date occurred_on
        text notes
    }
    EXPENSES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK "nullable"
        bigint stock_movement_id FK "nullable, unique"
        bigint activity_id FK "nullable, unique"
        bigint user_id FK
        string category "feed | health | labor | energy | transport | maintenance | other"
        string label
        decimal amount
        date spent_on
    }
    REVENUES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK "nullable"
        bigint batch_output_id FK "nullable, unique"
        bigint user_id FK
        string category "pig_sale | piglet_sale | breeder_sale | manure_sale | other"
        string label
        decimal amount
        date received_on
    }
    STOCK_FORECASTS {
        bigint id PK
        bigint farm_id FK
        bigint input_id FK "unique"
        decimal avg_daily_consumption
        string method "history | theoretical"
        decimal days_remaining "nul si aucune consommation"
        date stockout_on
        date order_deadline_on
        decimal suggested_order_quantity
        datetime computed_at
    }
```

## Règles métier portées par le modèle

1. **Stock jamais négatif** : une distribution est enregistrée dans une transaction
   qui verrouille la ligne de l'intrant (`SELECT … FOR UPDATE`), vérifie la quantité
   disponible, crée le mouvement de consommation scellé, décrémente le stock, puis
   enregistre la distribution rattachée à ce mouvement. Trois contraintes `CHECK`
   servent de dernier filet : `inputs.quantity_available >= 0`,
   `stock_movements.stock_after >= 0` et `stock_after = stock_before + quantity`.
2. **Concurrence** : le verrou de ligne sérialise deux distributions simultanées
   sur le même aliment ; la seconde lit le stock déjà diminué et est refusée si
   la quantité ne suffit plus.
3. **Mouvements immuables** : un mouvement de stock n'est jamais modifié ni supprimé
   (la table n'a d'ailleurs pas de colonne `updated_at`) ; une erreur se corrige par
   un mouvement d'ajustement. La quantité est une variation signée :
   `stock_after = stock_before + quantity`.
4. **Pas de double comptage financier** : la dépense d'aliment naît à l'achat
   (mouvement `entry`), pas à la consommation. Le coût alimentaire d'un lot est
   calculé (consommations × prix unitaire scellé sur chaque mouvement).
   Une activité avec un coût génère une dépense liée (`activity_id`), tenue à jour
   dans la même transaction ; une vente génère une recette liée (`batch_output_id`).
   Ces écritures générées ne se modifient qu'à la source.
5. **Effectif d'un lot** : `current_headcount = initial_headcount − Σ batch_outputs.head_count`.
6. **Prévision de rupture** (module personnel) :
   - consommation journalière = moyenne des distributions des 14 derniers jours
     (ou depuis la première distribution si elle est plus récente), dès que l'on
     dispose d'au moins 3 jours d'historique ; à défaut, Σ (ration en vigueur ×
     effectif) des lots en cours ;
   - jours restants = stock ÷ consommation journalière ;
   - date de rupture = aujourd'hui + jours restants ;
   - date limite de commande = date de rupture − délai de réapprovisionnement ;
   - quantité suggérée = conso × (délai + couverture cible) − stock,
     arrondie au conditionnement supérieur ;
   - une seule prévision par intrant, recalculée en file après chaque mouvement
     de stock et pour tous les intrants chaque nuit à 05:00.

## Cryptographie

### Intégrité : journal de stock chaîné et scellé

Chaque mouvement de stock est scellé par un HMAC et lié au mouvement précédent
**du même intrant** :

```
hash(n) = HMAC-SHA256( LEDGER_KEY, JSON{ previous_hash, farm_id, input_id, batch_id,
          user_id, type, quantity, stock_before, stock_after, unit_price, reason, moved_at } )
```

- La représentation est un JSON à clés ordonnées, décimaux normalisés (`12.500`) :
  une simple concaténation `a|b|c` serait ambiguë si un motif contenait `|`.
- Le premier mouvement d'un intrant a pour `previous_hash` la valeur « genèse »
  (64 zéros).
- L'index unique `(input_id, previous_hash)` interdit qu'une chaîne se divise en
  deux branches, même en cas d'erreur de programmation.
- La clé `LEDGER_KEY` est stockée hors de la base (`.env`) et distincte d'`APP_KEY` :
  un accès en écriture à MySQL ne suffit pas pour recalculer des sceaux valides.
- La chaîne est construite sous le même verrou de ligne que celui qui protège le stock
  (règle 2) : deux mouvements simultanés ne peuvent pas désigner le même précédent.
- La vérification contrôle pour chaque intrant : le sceau de chaque mouvement,
  le chaînage `previous_hash`, la continuité `stock_before(n) = stock_after(n-1)`
  et l'égalité entre `inputs.quantity_available` et le dernier `stock_after`.
- Implémentation : `LedgerSigner` (sceau), `LedgerVerifier` (contrôle),
  commande `php artisan stock:verify`, route `GET /api/inputs/{id}/ledger`.
- Contrôle automatique chaque nuit à 02:00 : en cas d'altération, les responsables
  de l'exploitation concernée sont alertés (dans l'interface et par e-mail) et
  l'incident est consigné dans le journal de sécurité.

### Confidentialité : chiffrement de données personnelles

`users.phone` est chiffré par le cast `encrypted` de Laravel (AES-256-CBC avec
authentification MAC, clé `APP_KEY`). La base ne contient que le texte chiffré ;
l'application le déchiffre à la lecture.

## Tables techniques

Hors du modèle métier, l'application utilise les tables standard de Laravel :

| Table | Rôle |
|---|---|
| `personal_access_tokens` | Jetons Sanctum (empreinte SHA-256 du jeton, expiration après 8 h, purge chaque nuit à 03:00) |
| `notifications` | Alertes affichées dans l'interface : stock critique, altération du journal de stock |
| `jobs`, `failed_jobs`, `job_batches` | File de tâches : alertes, prévisions, contrôles du journal |
| `cache`, `cache_locks` | Statistiques du tableau de bord par exploitation, limites de requêtes, verrous des tâches uniques |
| `password_reset_tokens`, `sessions` | Créées par Laravel, non utilisées par l'API (authentification par jeton) |
