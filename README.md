# Ki'soa

Plateforme SaaS de gestion d'élevage porcin, centrée sur l'alimentation des lots
et le suivi des stocks d'aliment.

Projet individuel — Licence 3 SIO, ESMIA, module Framework PHP / Laravel (2026).

- **Affectation** : élevage porcin · module spécialisé *Alimentation* ·
  contrainte : *le stock d'aliment ne doit jamais devenir négatif lors d'une distribution*.
- **Module personnel** : prévision de rupture d'aliment (date de rupture,
  date limite de commande, quantité à commander).
- **Cryptographie** : journal de stock chaîné et scellé par HMAC-SHA256,
  téléphone des utilisateurs chiffré en AES-256.

## Structure du dépôt

| Dossier     | Contenu                                         |
|-------------|-------------------------------------------------|
| `backend/`  | API REST Laravel 13 (authentification Sanctum)  |
| `frontend/` | Application Angular (à venir)                   |
| `docs/`     | Modèle de données et documentation technique    |

## Prérequis

- PHP 8.4 ou plus, extensions `pdo_mysql`, `bcmath`, `mbstring`, `openssl`
- Composer 2
- MySQL 8.0.16 ou plus (les contraintes `CHECK` sont ignorées par les versions antérieures)

## Installation du backend

```bash
cd backend
composer install
cp .env.example .env          # puis renseigner DB_* (base "kisoa")
php artisan key:generate      # clé APP_KEY (chiffrement, sessions)
php artisan ledger:key        # clé LEDGER_KEY (sceaux du journal de stock)
php artisan migrate
```

> **Conservez une copie de `LEDGER_KEY`.** Sans elle, les sceaux existants du
> journal de stock ne peuvent plus être vérifiés. La commande refuse d'écraser
> une clé existante (option `--force` réservée à une base vide).

## Lancement

Trois processus en développement :

```bash
php artisan serve           # API sur http://localhost:8000/api
php artisan queue:work      # worker : alertes, prévisions, contrôles (jobs en file)
php artisan schedule:work   # planificateur : tâches nocturnes
```

En production, le planificateur se lance par une seule entrée cron :
`* * * * * php /chemin/vers/backend/artisan schedule:run`.

### Tâches planifiées

| Heure | Tâche                    | Rôle                                                    |
|-------|--------------------------|---------------------------------------------------------|
| 02:00 | `controle-journal-stock` | Vérifie tous les journaux de stock, alerte si altération |
| 05:00 | `recalcul-previsions`    | Recalcule les prévisions de rupture de tous les aliments |

## Commandes utiles

| Commande                          | Rôle                                                          |
|-----------------------------------|---------------------------------------------------------------|
| `php artisan test`                | Lance les tests automatisés (SQLite en mémoire)               |
| `php artisan stock:verify`        | Vérifie l'intégrité cryptographique des journaux de stock     |
| `php artisan demo:concurrence`    | Démontre deux distributions simultanées des derniers sacs (MySQL) |
| `php artisan ledger:key --show`   | Génère une clé sans modifier `.env`                           |

## Documentation

- [Modèle de données (MCD)](docs/MCD.md)

> Les sections seeders et comptes de démonstration seront complétées avec le jeu
> de données de démonstration.
