# Ki'soa — Modèle de données

Contexte : élevage porcin. Module spécialisé : **alimentation**.
Contrainte métier : **le stock d'aliment ne doit jamais devenir négatif lors d'une distribution**.
Module personnel : **prévision de rupture d'aliment**.

## Principe SaaS

Chaque table métier porte une clé `farm_id` vers l'exploitation (`farms`).
Un utilisateur ne voit et ne modifie que les données de son exploitation ;
ce contrôle est fait côté serveur (scope global + Policies).
L'administrateur est un compte plateforme sans exploitation (`farm_id` nul).

## Diagramme entité–relation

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

    FEED_DISTRIBUTIONS ||--|| STOCK_MOVEMENTS : "génère"
    STOCK_MOVEMENTS |o--o| EXPENSES : "justifie (achat)"
    BATCH_OUTPUTS |o--o| REVENUES : "justifie (vente)"

    FARMS {
        bigint id PK
        string name
        string location
        enum type "naisseur | engraisseur | naisseur_engraisseur"
        int capacity "places"
        bigint manager_id FK "users"
        enum status
        int target_coverage_days "couverture cible du stock"
    }
    USERS {
        bigint id PK
        bigint farm_id FK "nul pour l'admin"
        string name
        string email UK
        string password
        enum role "admin | manager | technician"
        bool is_active
    }
    BUILDINGS {
        bigint id PK
        bigint farm_id FK
        string code
        string name
        enum type "maternite | post_sevrage | engraissement | verraterie | quarantaine"
        int capacity
        string location
        enum state
        date commissioned_at
    }
    PRODUCTIONS {
        bigint id PK
        bigint farm_id FK
        string name
        string unit
        text description
    }
    BATCHES {
        bigint id PK
        bigint farm_id FK
        bigint building_id FK
        bigint production_id FK
        string code
        date started_at
        date expected_end_at
        date ended_at
        enum status "planned | active | completed | cancelled"
        int initial_headcount
        int current_headcount
        decimal initial_avg_weight_kg
    }
    ACTIVITIES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint user_id FK
        enum type
        datetime performed_at
        text description
        decimal cost
    }
    INPUTS {
        bigint id PK
        bigint farm_id FK
        string name
        enum category "aliment | medicament | veterinaire | desinfectant | carburant | consommable"
        string unit
        decimal quantity_available "CHECK >= 0"
        decimal alert_threshold
        decimal unit_price
        decimal package_size
        int lead_time_days
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint farm_id FK
        bigint input_id FK
        bigint batch_id FK "nullable"
        bigint user_id FK
        enum type "initial | entry | exit | consumption | adjustment"
        decimal quantity
        decimal stock_before
        decimal stock_after
        string reason
        datetime moved_at
    }
    FEED_DISTRIBUTIONS {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        bigint input_id FK
        bigint user_id FK
        bigint stock_movement_id FK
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
        date starts_at
        date ends_at "nullable"
    }
    BATCH_OUTPUTS {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK
        enum type "sale | mortality | culling"
        int head_count
        decimal total_weight_kg
        date occurred_at
    }
    EXPENSES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK "nullable"
        bigint stock_movement_id FK "nullable"
        enum category
        string label
        decimal amount
        date spent_at
    }
    REVENUES {
        bigint id PK
        bigint farm_id FK
        bigint batch_id FK "nullable"
        bigint batch_output_id FK "nullable"
        enum category
        string label
        decimal amount
        date received_at
    }
    STOCK_FORECASTS {
        bigint id PK
        bigint farm_id FK
        bigint input_id FK
        decimal avg_daily_consumption
        enum method "history | theoretical"
        decimal days_remaining
        date stockout_date
        date order_deadline
        decimal suggested_order_quantity
        datetime computed_at
    }
```

## Règles métier portées par le modèle

1. **Stock jamais négatif** : une distribution est enregistrée dans une transaction
   qui verrouille la ligne de l'intrant (`SELECT … FOR UPDATE`), vérifie la quantité
   disponible, crée la distribution et le mouvement de consommation puis décrémente
   le stock. Une contrainte `CHECK (quantity_available >= 0)` sert de dernier filet.
2. **Concurrence** : le verrou de ligne sérialise deux distributions simultanées
   sur le même aliment ; la seconde lit le stock déjà diminué et est refusée si
   la quantité ne suffit plus.
3. **Pas de double comptage financier** : la dépense d'aliment naît à l'achat
   (mouvement `entry`), pas à la consommation. Le coût alimentaire d'un lot est
   calculé (quantités distribuées × prix unitaire).
4. **Effectif d'un lot** : `current_headcount = initial_headcount − Σ batch_outputs.head_count`.
5. **Prévision de rupture** (module personnel) :
   - consommation journalière = moyenne des distributions des 14 derniers jours,
     ou à défaut Σ (ration × effectif) des lots actifs ;
   - jours restants = stock ÷ consommation journalière ;
   - date limite de commande = date de rupture − délai de réapprovisionnement ;
   - quantité suggérée = conso × (délai + couverture cible) − stock,
     arrondie au conditionnement supérieur.
