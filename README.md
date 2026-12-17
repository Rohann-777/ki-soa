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
| `frontend/` | Application Angular 22 + Angular Material       |
| `docs/`     | Modèle de données (MCD)                         |

## Prérequis

- PHP 8.4 ou plus, extensions `pdo_mysql`, `bcmath`, `mbstring`, `openssl`
  (et `pdo_sqlite` pour les tests automatisés)
- Composer 2
- MySQL 8.0.16 ou plus (les contraintes `CHECK` sont ignorées par les versions antérieures)
- Node.js 22.22, 24.15 ou plus récent, et npm (exigence d'Angular 22)
- Accès à Internet pour les polices et icônes (Google Fonts) ; sans connexion,
  l'interface reste utilisable avec les polices du système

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

## Installation de l'interface

```bash
cd frontend
npm install
```

## Lancement

Quatre processus en développement :

```bash
# backend/
php artisan serve           # API sur http://localhost:8000/api
php artisan queue:work      # worker : alertes, prévisions, contrôles (jobs en file)
php artisan schedule:work   # planificateur : tâches nocturnes

# frontend/
npm start                   # interface sur http://localhost:4200
```

En développement, le serveur Angular transmet les appels `/api` à Laravel
(`frontend/proxy.conf.json`) : l'interface et l'API partagent la même origine,
sans configuration CORS.

En production, le planificateur se lance par une seule entrée cron :
`* * * * * php /chemin/vers/backend/artisan schedule:run`.

### Tâches planifiées

| Heure | Tâche                    | Rôle                                                    |
|-------|--------------------------|---------------------------------------------------------|
| 02:00 | `controle-journal-stock` | Vérifie tous les journaux de stock, alerte si altération |
| 03:00 | `sanctum:prune-expired`  | Supprime les jetons d'accès expirés depuis plus de 24 h  |
| 05:00 | `recalcul-previsions`    | Recalcule les prévisions de rupture de tous les aliments |

## Commandes utiles

| Commande                          | Rôle                                                          |
|-----------------------------------|---------------------------------------------------------------|
| `php artisan test`                | Lance les tests automatisés (SQLite en mémoire)               |
| `npm test -- --watch=false` (dans `frontend/`) | Lance une fois les tests de l'interface (Vitest) ; sans l'option, ils se relancent à chaque modification |
| `php artisan cache:clear`         | Vide le cache (statistiques du tableau de bord, limites de requêtes) |
| `php artisan stock:verify`        | Vérifie l'intégrité cryptographique des journaux de stock     |
| `php artisan demo:concurrence`    | Démontre deux distributions simultanées des derniers sacs (MySQL) |
| `php artisan ledger:key --show`   | Génère une clé sans modifier `.env`                           |

## Interface

Charte rose (couleur de marque) et prune, menthe pour ce qui va bien ; couleurs
des graphiques vérifiées pour les daltonismes, état jamais indiqué par la couleur
seule. À la connexion, un cochon animé (SVG et CSS) suit l'e-mail des yeux, se
cache les yeux pendant la saisie du mot de passe, pleure après un refus et saute
de joie quand la connexion réussit. Les animations se coupent si le système
demande moins de mouvement.

| Fichier | Rôle |
|---|---|
| `frontend/src/styles/_tokens.scss` | Variables de la charte (couleurs, dégradés, rayons, ombres) |
| `frontend/src/styles/_components.scss` | Habillage commun des composants Material |
| `frontend/src/app/shared/pig-mascot/` | Le cochon (dessin, animations, choix de la pose) |
| `frontend/src/app/shared/charts/` | Jauge circulaire et histogramme mensuel |

## Jeu de démonstration

```bash
php artisan migrate:fresh --seed     # environ 45 s : reconstruit la base de démonstration
```

Le jeu de données est **simulé jour par jour au travers des services de
l'application** (verrous, journal de stock scellé, dépenses générées, alertes,
prévisions) : il respecte exactement les mêmes règles qu'une saisie réelle.
Les dates sont relatives au jour de la reconstruction.

| Exploitation | Contenu |
|---|---|
| **Fiompiana Soamiafara** (Antsirabe, engraisseur) | ~7 mois d'historique : 2 lots de porcs charcutiers terminés et vendus, 1 lot de charcutiers et 1 lot de porcelets en cours, 1 lot planifié, 1 bâtiment en maintenance. Fin du scénario : l'inventaire révèle des sacs de provende abîmés par l'humidité → **alerte de stock critique** et prévision « commander maintenant ». |
| **Ferme Tsarahonenana** (Ambatolampy, engraisseur) | 1 lot en cours depuis 45 jours. Sert à démontrer l'**isolation** des données (mêmes noms de lots et d'aliments, invisibles d'une exploitation à l'autre). |

### Comptes de démonstration

Mot de passe commun : **`Kisoa2026!`**

| Rôle | Exploitation | E-mail |
|---|---|---|
| Administrateur | — (plateforme) | `admin@kisoa.test` |
| Responsable | Fiompiana Soamiafara | `haingo@soamiafara.test` |
| Technicien | Fiompiana Soamiafara | `tojo@soamiafara.test` |
| Technicienne | Fiompiana Soamiafara | `mialy@soamiafara.test` |
| Responsable | Ferme Tsarahonenana | `fanja@tsarahonenana.test` |
| Technicien | Ferme Tsarahonenana | `andry@tsarahonenana.test` |

Les adresses utilisent le domaine réservé `.test` : aucune alerte ne peut partir
vers une vraie boîte aux lettres.

## Mise en production : liste de contrôle

- [ ] `APP_ENV=production` et `APP_DEBUG=false` (sinon les erreurs exposent la pile d'appels)
- [ ] `FRONTEND_URL` = l'adresse publique de l'interface (seule origine autorisée par CORS)
- [ ] HTTPS obligatoire (les jetons circulent dans l'en-tête `Authorization`)
- [ ] `APP_KEY` et `LEDGER_KEY` générées une fois, **sauvegardées hors du serveur**
- [ ] `MAIL_*` renseignées, dont `MAIL_FROM_ADDRESS` (avec `MAIL_MAILER=log`, les alertes par
      e-mail ne partent pas : elles sont seulement écrites dans `storage/logs/laravel.log`)
- [ ] Worker de file supervisé (`php artisan queue:work`, par exemple avec Supervisor)
- [ ] Entrée cron du planificateur (contrôle du journal, prévisions, purge des jetons expirés)
- [ ] **Jamais** `--seed` : le jeu de démonstration refuse de toute façon de s'exécuter en production

## Documentation

- [Modèle de données (MCD)](docs/MCD.md)
- [Rapport technique (PDF)](Ki'soa%20%E2%80%94%20Rapport%20technique.pdf) : architecture,
  cryptographie, sécurité, tests, interface en images
