# TAXI MANAGER

Application de gestion et de rentabilité d'une flotte de taxis — République du Congo, montants en FCFA.

> **État : MVP livré.** Tableau de bord, taxis et chauffeurs, recettes quotidiennes, dépenses, avances
> et dettes, rémunérations mensuelles et clôture, maintenance, analyse des réparations et alertes,
> assurances et vidanges mensuelles avec rappels, dettes de l'entreprise (créanciers, échéanciers),
> 14 rapports PDF / Excel. Quatre profils : propriétaire, gestionnaire, lecteur (consultation seule), chauffeur.

**Espace propriétaire / gestionnaire** — tableau de bord, flotte, finances, rémunération d'un chauffeur, rapports

![Espace propriétaire](docs/screenshots/espace-proprietaire.png)

**Espace chauffeur** — accueil, déclaration de recette, fiche de paie et dettes, profil

![Espace chauffeur](docs/screenshots/espace-chauffeur.png)

## Documentation

- [Architecture, schéma de base de données, règles de calcul, rôles](docs/ARCHITECTURE.md)
- [Design system (maquettes Stitch)](docs/DESIGN_SYSTEM.md) · [maquettes de référence](docs/ui-references/)

## Structure

```
backend/   API REST Laravel 13 (PHP 8.3) — MySQL 8 en production
mobile/    Application Flutter 3.50 (Android / iOS) — Riverpod, go_router, Dio
docs/      Architecture, design system, maquettes, captures
```

## Démarrer en local

### Prérequis

PHP 8.3+, Composer, MySQL 8 (ou Docker), Flutter 3.50.

### Backend

```bash
docker compose up -d                       # MySQL 8 (bases taxi_manager et taxi_manager_test)
cd backend
composer install
cp .env.example .env && php artisan key:generate
# Renseigner TAXI_ADMIN_EMAIL et TAXI_ADMIN_PASSWORD (compte du propriétaire) dans .env
php artisan migrate --seed                 # paramètres, catégories de dépenses, compte propriétaire
php artisan db:seed --class=DemoSeeder     # facultatif : données de démonstration
php artisan serve                          # http://localhost:8000
```

Sans MySQL, pour un essai rapide : `DB_CONNECTION=sqlite` dans `.env`, puis `touch database/database.sqlite`.

**Comptes de démonstration** (mot de passe `Demo1234!`, données fictives) :

| Profil | Identifiant |
|---|---|
| Propriétaire | `demo.proprietaire@taxi-manager.test` |
| Gestionnaire | `demo.gestionnaire@taxi-manager.test` |
| Lecteurs (consultation seule) | `demo.lecteur1@taxi-manager.test`, `demo.lecteur2@taxi-manager.test` |
| Chauffeurs | `06 600 00 01` à `06 600 00 04` |

Le mois précédent est clôturé et payé ; le mois en cours est ouvert, avec une recette et une demande
d'avance en attente de validation.

### Mobile

```bash
cd mobile
flutter pub get
flutter run                                                    # émulateur Android → 10.0.2.2:8000
flutter run --dart-define=API_BASE_URL=http://<IP>:8000/api/v1 # téléphone sur le même réseau
```

En production, compiler avec l'URL HTTPS de l'API : `--dart-define=API_BASE_URL=https://…/api/v1`.

### Tests et qualité

```bash
cd backend && vendor/bin/pest && vendor/bin/pint --test   # 150 tests (calculs financiers, droits, API)
cd mobile && flutter analyze && flutter test               # 35 tests (calculs, écrans, formulaires)
```

## Mise en production

### Backend sur Laravel Cloud

1. Créer l'application à partir du dépôt (le projet Laravel est dans `backend/`).
2. Ajouter une base **MySQL** et un **bucket** de stockage (justificatifs, photos).
3. Variables d'environnement : `APP_KEY`, `APP_LOCALE=fr`, `APP_TIMEZONE=Africa/Brazzaville`,
   `TAXI_ADMIN_EMAIL`, `TAXI_ADMIN_PASSWORD` (mot de passe fort, à retirer après le premier déploiement).
4. Commande de déploiement : `php artisan migrate --force --seed` (jamais le `DemoSeeder` en production).
5. Facultatif : activer le **planificateur** (scheduler) pour créer les rappels chaque matin à 7 h.
   Sans lui, les rappels sont créés à l'ouverture de l'app.

Les fichiers vont sur le disque par défaut (`FILESYSTEM_DISK`) : sur Laravel Cloud, le bucket attaché
(disque `private`). Sans bucket, ils seraient perdus à chaque déploiement. Les fichiers restent privés et sont servis par l'API (droits vérifiés ou
lien signé temporaire).

### Application mobile avec Codemagic

Le fichier [`codemagic.yaml`](codemagic.yaml) définit trois workflows, tous lancés à la main :

| Workflow | Déclenchement | Résultat |
|---|---|---|
| `mobile-tests` | manuel (les tests tournent déjà sur GitHub Actions) | format, analyse, tests |
| `android-test` | manuel | APK de test, sans keystore (installation directe) |
| `android-release` | manuel | APK (installation directe) et AAB (Play Store) signés |

À configurer une fois dans Codemagic : un groupe de variables `taxi_manager` contenant `API_BASE_URL`
(adresse HTTPS de l'API, ex. `https://…/api/v1`) et une clé de signature Android nommée
`taxi_manager_keystore`. Gardez une copie de ce keystore : il est indispensable pour publier les
mises à jour. iOS demande un compte Apple Developer ; le workflow correspondant sera ajouté le moment venu.

### Notifications push (Firebase)

Les rappels (assurances, vidanges, échéances des dettes) sont aussi envoyés sur les téléphones du
propriétaire, des gestionnaires et des lecteurs, même app fermée. Sans Firebase, ils restent visibles
dans l'app (cloche).

1. Sur [console.firebase.google.com](https://console.firebase.google.com) : créer un projet, puis
   **ajouter une application Android** avec le nom de package `cg.taximanager.taxi_manager`.
2. **Codemagic**, groupe `taxi_manager` : `FIREBASE_API_KEY`, `FIREBASE_APP_ID`,
   `FIREBASE_MESSAGING_SENDER_ID`, `FIREBASE_PROJECT_ID` (Paramètres du projet → Général → Vos
   applications ; ou dans le fichier `google-services.json` : `current_key`, `mobilesdk_app_id`,
   `project_number`, `project_id`). Puis recompiler l'APK.
3. **Laravel Cloud** (secret) : Paramètres du projet → Comptes de service → **Générer une clé privée**,
   puis, à partir du fichier JSON : `FIREBASE_PROJECT_ID`, `FIREBASE_CLIENT_EMAIL` et
   `FIREBASE_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----\n…\n-----END PRIVATE KEY-----\n"` (valeur
   `private_key` copiée telle quelle, entre guillemets). Redéployer.

### Suivi de position des chauffeurs (inactif)

Développé mais **désactivé**. Pour l'activer : propriétaire → **Rapports → Paramètres →
« Suivi de position des chauffeurs »**. Les chauffeurs voient alors sur leur accueil
« Commencer mon service » (accord demandé la première fois) ; le propriétaire voit les positions
via l'icône 📍 de l'écran Flotte. Le désactiver termine les services en cours et masque tout.

## Les trois distinctions respectées

- **Recettes générées ≠ argent remis** : chaque recette garde les deux montants ; le reste non remis
  est suivi, puis retenu une seule fois sur la commission.
- **Avance ≠ dépense** : une avance est une créance sur le chauffeur, jamais une charge du taxi.
- **Part propriétaire ≠ bénéfice** : le résultat est la part propriétaire moins les dépenses.

## Points à connaître

- **Interface** : application mobile (et non Blade comme prévu au départ dans le cahier des charges),
  conformément aux maquettes fournies. L'API permet d'ajouter un back-office web plus tard.
- **Opérations financières** : jamais supprimées, seulement annulées (motif, auteur, date, journal).
  Un mois clôturé est verrouillé.
- **Non inclus dans ce MVP** : notifications push, mode hors ligne, réinitialisation du mot de passe
  par e-mail / SMS, back-office web. Voir [Limites et suite](docs/ARCHITECTURE.md#8-limites-connues-et-suite).
