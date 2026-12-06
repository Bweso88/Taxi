# TAXI MANAGER — Architecture, base de données et règles de calcul

> Gestion et rentabilité d'une flotte de taxis · République du Congo · FCFA (XAF) · français.
> Statut : **MVP livré** (6 modules prioritaires + maintenance, rapports, exports). Date : 29/11/2026.

L'application répond à tout moment à cinq questions :

| Question | Où |
|---|---|
| Combien chaque taxi rapporte-t-il ? | Flotte → fiche véhicule, rapport « Rentabilité par taxi » |
| Combien dépense-t-on pour chaque taxi ? | Fiche véhicule (répartition), Finances → Dépenses |
| Combien doit-on payer à chaque chauffeur ? | Finances → Commissions (prévisionnel puis validé) |
| Combien les chauffeurs nous doivent-ils ? | Finances → Dettes, KPI « Dettes chauffeurs » |
| Combien le propriétaire gagne-t-il réellement ? | Tableau de bord → « Résultat net propriétaire » |

---

## 1. Vue d'ensemble

```
┌──────────────────────────────┐
│ App mobile Flutter           │   Propriétaire / gestionnaire : Accueil · Flotte · Finances · Rapports
│ (Android / iOS)              │   Chauffeur : Accueil · Mes recettes · Mes finances · Mon profil
└──────────────┬───────────────┘
               │ HTTPS / JSON — API REST /api/v1, jeton Sanctum par appareil
┌──────────────▼───────────────┐
│ Backend Laravel 13 (PHP 8.3) │   Monolithe modulaire, calculs centralisés dans des services
│ DomPDF · Laravel Excel       │   PDF (reçus, rapports) et Excel via liens signés (15–30 min)
└──────────────┬───────────────┘
               │
        MySQL 8 (production) — également testé sur PostgreSQL 16 et SQLite
```

### Écart assumé par rapport au cahier des charges

Le cahier des charges prévoyait une interface **Blade / Bootstrap**. Vous avez demandé une **application
mobile** et fourni des maquettes mobiles Stitch : l'interface est donc une app **Flutter**, et Laravel
expose une **API REST**. Toute la logique (calculs, contrôles, verrouillages) reste côté serveur : une
interface web Blade ou un back-office pourra être ajouté plus tard sur la même API sans rien recalculer.

## 2. Backend — organisation

```
backend/app/Modules/
├── Core/          Period (mois comptable), Money (FCFA entiers), PeriodLock, Phone,
│                  DateOnly (cast), Auditable / Cancellable, Setting, AuditLog
├── Identity/      User, rôles, connexion (e-mail ou téléphone), comptes du personnel
├── Fleet/         Vehicle, Driver, VehicleAssignment, VehicleDowntime ; affectations, statuts
├── Revenue/       DailyRevenue ; saisie, déclaration chauffeur, validation, complément remis
├── Expense/       Expense, ExpenseCategory ; justificatif, approbation
├── DriverAccount/ DriverTransaction (avances, prêts, remboursements, retenues) + DriverLedger
├── Payroll/       DriverPayroll, DriverPayment, MonthlyClosure ; PayrollCalculator, ValidatePayroll,
│                  RecordPayment, CloseMonth
├── Maintenance/   MaintenanceRecord ; AlertService (alertes calculées)
├── Reporting/     FinanceSummary, VehicleFinancials, DriverFinancials, DashboardService,
│                  ReportBuilder (12 rapports), export Excel
└── DriverSpace/   Espace chauffeur (/me/…) : le chauffeur est déduit du jeton
```

Chaque module : `Models/ Actions/ Http/{Controllers,Requests,Resources}/ Policies/ Enums/ Services/ routes/`.
Contrôleurs fins → **Actions** (opérations, transactions SQL) → **Services** (calculs purs).
Validation en **FormRequest**, sortie en **API Resource**, autorisations en **Policy**.

## 3. Base de données

Montants : **entiers en FCFA** (`BIGINT UNSIGNED`). Le franc CFA n'a pas de subdivision utilisée ;
les entiers évitent toute erreur d'arrondi. Taux : `DECIMAL(5,2)`. Dates : format `AAAA-MM-JJ`.

| Table | Rôle | Points clés |
|---|---|---|
| `users` | Comptes (propriétaire, gestionnaire, chauffeur) | `role`, `email` / `phone` uniques, `is_active` |
| `settings` | Paramètres | taux par défaut (25 %), nom, téléphone du gestionnaire |
| `audit_logs` | Journal | qui, quoi, avant / après, motif, IP |
| `vehicles` | Taxis | immatriculation et châssis uniques, statut, suppression logique |
| `drivers` | Chauffeurs | `user_id` (accès app), taux propre ou null = défaut |
| `vehicle_assignments` | Historique des affectations | `ends_on` null = en cours ; jamais écrasé |
| `vehicle_downtimes` | Périodes d'immobilisation | ouvertes / fermées par les changements de statut |
| `daily_revenues` | Recettes journalières | `amount` (générée) ≠ `remitted_amount` (remise) ; taux figé ; statut déclarée / validée |
| `expense_categories` | Catégories | 6 groupes : carburant, entretien, réparations, quotidien, administratif, général |
| `expenses` | Dépenses | véhicule ou générale, litres × prix, justificatif, approbation |
| `driver_transactions` | Compte chauffeur | avance, prêt, recette non remise, retenue exceptionnelle (débits) ; remboursement, retenue sur commission (crédits) |
| `driver_payrolls` | Rémunérations mensuelles validées | unique (chauffeur, mois) ; détail du calcul figé en JSON |
| `driver_payments` | Paiements | n° de reçu unique, total ≤ net à payer |
| `maintenance_records` | Interventions | système (mécanique, électrique, carrosserie, pneus), pièce, quantité ; coût = **une** dépense liée (`expense_id` unique) ; échéances date / km |
| `monthly_closures` | Clôtures | unique par mois ; synthèse figée |
| `vehicle_insurances` | Assurances | période, prime (dépense liée unique) |
| `app_notifications`, `app_notification_reads` | Rappels | clé unique par rappel ; lu / non lu par utilisateur |
| `business_debts`, `debt_installments`, `debt_payments` | Dettes de l'entreprise | échéancier, remboursements annulables avec motif |
| `personal_access_tokens` | Jetons Sanctum | un par appareil |

Correspondance avec la liste du cahier des charges :

| Demandé | Réalisé |
|---|---|
| `roles` | Colonne `users.role` + enum `Role` + policies (3 profils fixes : une table n'apporterait rien) |
| `driver_debts`, `driver_deductions` | `driver_transactions` (un seul grand livre : débits et crédits) |
| `driver_commissions` | `driver_payrolls` (commission, retenues, net, payé, dette reportée) |
| `maintenance_alerts` | Calculées à la volée par `AlertService` (une alerte stockée peut devenir fausse) |

Toutes les relations ont leurs clés étrangères (`restrict` sur les données financières) et index.

## 4. Règles de calcul

Tous les calculs sont dans `FinanceSummary`, `DriverLedger` et `PayrollCalculator`, jamais dans les
contrôleurs ni dans l'app. Seules les recettes **validées et non annulées** comptent.

### 4.1 Partage des recettes

```
Commission chauffeur   = Σ recettes × taux du chauffeur (taux figé sur chaque recette)
Part propriétaire      = Recettes − Commission
Résultat propriétaire  = Part propriétaire − Dépenses d'exploitation
```

Exemple : 1 200 000 de recettes → commission 300 000 → part propriétaire 900 000 → dépenses 250 000
→ **résultat 650 000**. Les dépenses ne sont **jamais** déduites de la commission.
Arrondi : au franc le plus proche, par groupe de taux (un changement de taux en cours de mois est respecté).

### 4.2 Recettes générées ≠ argent remis

Chaque recette a un montant généré et un montant remis. `Reste à remettre = généré − remis`. Un
complément peut être enregistré ensuite. À la validation de la paie, le reste non remis devient une
dette « Recette non remise » du chauffeur, donc il est compté **une seule fois**.

**Remise d'enveloppes.** Chaque jour travaillé correspond à une enveloppe ; le chauffeur remet ses
enveloppes en fin de semaine. Une recette couvre donc une période (du … au …, dans un même mois car la
paie est mensuelle) avec un **nombre d'enveloppes** (= jours travaillés, au plus un par jour) et un
montant total ; le contenu de chaque enveloppe n'est pas saisi. Deux recettes ne peuvent pas couvrir
les mêmes jours. L'alerte « Enveloppes non remises » signale chaque taxi actif sans remise pour la
semaine écoulée (lundi → dimanche). La saisie d'une seule journée reste possible.

### 4.3 Avance ≠ dépense : le compte du chauffeur

```
Dette = Σ débits (avances, prêts, recettes non remises, retenues exceptionnelles)
      − Σ crédits (remboursements, retenues sur commission)
```

Les remboursements sont imputés aux créances par ordre d'échéance : chaque avance affiche son
« remboursé » et son « reste ». Exemple Jean : 30 000 + 20 000 + 50 000 avancés, 20 000 remboursés →
dette **80 000**. Un remboursement ne peut pas dépasser la dette.

### 4.4 Rémunération mensuelle

```
Retenues     = min(Commission, Recettes non remises du mois + Dettes exigibles à la fin du mois)
Net à payer  = Commission − Retenues            (jamais négatif)
Dette reportée = Dette totale + Non remis − Retenues
```

Une dette est « exigible » si sa date prévue de remboursement (ou, à défaut, sa date) tombe dans le
mois. Exemple §8 : commission 300 000, avances 50 000 + prêt 50 000 − remboursé 20 000 → retenues
80 000 → **net 220 000**. Si les dettes dépassent la commission, net = 0 et le reste est reporté.

**Valider** une rémunération (transaction SQL, verrou sur le chauffeur) : transfère les restes non
remis en dette, fige le calcul, inscrit la retenue comme crédit au compte (elle ne peut donc plus être
retenue le mois suivant). Les paiements (total ou partiel) ne peuvent pas dépasser le net.

### 4.5 Clôture et verrouillage

La clôture d'un mois terminé valide les rémunérations restantes, fige la synthèse et **verrouille**
toute création, modification ou annulation datée de ce mois. Les recettes d'un chauffeur sont aussi
verrouillées dès que sa paie du mois est validée. Conditions : mois terminé, mois précédent clôturé,
aucune recette déclarée ni demande d'avance en attente.

### 4.6 Réparations et pièces

L'écran « Analyse des réparations » (et le rapport « Réparations et pièces ») donne, pour un mois :
le coût total, la répartition **par système** (mécanique, électrique, carrosserie, pneumatiques),
le coût **par taxi**, les **pièces achetées** (quantité, prix moyen unitaire) et les **pièces
rachetées** : même pièce achetée au moins deux fois pour un même taxi sur les 12 derniers mois
(noms comparés sans tenir compte des majuscules ni des espaces). Le coût vient de la dépense liée à
l'intervention : il n'est jamais compté deux fois.

### 4.7 Assurances, vidanges et rappels

- **Assurance** de chaque taxi (assureur, police, début, fin, prime). La prime devient une dépense
  « Assurance » du véhicule. Rappels **14 jours** puis **7 jours** avant la fin, puis à l'expiration.
- **Vidange mensuelle** à jour fixe par taxi (ex. le 15 de chaque mois). Une échéance est faite si une
  vidange est enregistrée entre 7 jours avant et la veille de l'échéance suivante moins 7 jours.
  Rappel **7 jours** avant, puis en cas de retard.
- **Notifications** : une notification n'est jamais créée deux fois (clé unique). Elles sont créées
  chaque matin à 7 h (`taxi:reminders`, planificateur Laravel) et aussi recalculées à chaque ouverture
  de l'app : elles arrivent même si le planificateur n'est pas activé sur le serveur. L'état « lu »
  est propre à chaque utilisateur. Chaque nouveau rappel est aussi envoyé en **notification push**
  (Firebase Cloud Messaging, API HTTP v1, compte de service) aux téléphones du personnel enregistrés
  (`device_tokens`) ; les jetons refusés par Firebase sont supprimés. Sans configuration Firebase, le
  push est désactivé et les rappels restent visibles dans l'application.

### 4.8 Dettes de l'entreprise (créanciers)

Prêts et crédits contractés par l'entreprise (achat ou réparation d'un taxi…) : créancier, objet,
véhicule, montant emprunté, total à rembourser (intérêts compris), **échéancier** (mensualités égales,
l'arrondi sur la dernière, ou échéances détaillées). Les remboursements sont imputés aux échéances
dans l'ordre ; chaque échéance est payée, partielle, à venir, proche (J-7) ou impayée. Rappels 7 jours
avant chaque échéance et en cas d'impayé.

Traitement financier : le **remboursement du capital n'est pas une dépense d'exploitation** (il ne
change pas le résultat), mais il sort de la caisse (colonne « Remb. emprunts » du rapport de caisse).
Les intérêts (total − capital) sont affichés comme charge financière de la dette. Gestion réservée au
propriétaire ; consultation par le gestionnaire et les lecteurs.

### 4.8 bis Suivi de position des chauffeurs (désactivé par défaut)

Module `Tracking`. Interrupteur `tracking_enabled` (paramètre, `'0'` par défaut) réservé au
propriétaire ; tant qu'il est à `'0'`, l'interface est masquée et l'API répond 403. Règles :
- le chauffeur donne son **accord explicite** une fois (`drivers.tracking_consent_at`) ;
- la position n'est envoyée **que pendant le service** (`driver_shifts` : début / fin par le
  chauffeur, fin automatique à la déconnexion ou à la désactivation du suivi) ; une notification
  permanente « en service » reste affichée sur le téléphone (service de premier plan Android) ;
- points envoyés par lots (`location_points`), intervalle `tracking_interval_minutes` (5 par défaut) ;
- consultation **propriétaire uniquement** (dernière position, trajet du jour ouvert dans Google Maps) ;
- purge automatique des points de plus de 90 jours (`taxi:purge-locations`, chaque jour à 3 h).

### 4.9 Synthèse — exemple de novembre (3 taxis)

| Indicateur | Montant |
|---|---|
| Recettes totales | 3 600 000 |
| Commissions chauffeurs | 900 000 |
| Part propriétaire | 2 700 000 |
| Dépenses | −750 000 |
| **Résultat d'exploitation** | **1 950 000** |
| Avances non récupérées (créances, hors charges) | 150 000 |

Ces exemples sont vérifiés par les tests automatisés (`tests/Feature/PayrollCalculationTest.php`).

## 5. Rôles et permissions

| Action | Propriétaire | Gestionnaire | Lecteur | Chauffeur |
|---|:-:|:-:|:-:|:-:|
| Consulter tableau de bord, flotte, recettes, dépenses, dettes, salaires et restes à payer, réparations, rapports PDF / Excel | ✓ | ✓ | ✓ | — |
| Véhicules, chauffeurs, affectations (création, modification) | ✓ | — | — | — |
| Saisir recettes, dépenses, remboursements, maintenance, statut véhicule | ✓ | ✓ | — | — |
| Avance / prêt / retenue exceptionnelle | validé d'office | soumis à validation | — | demande |
| Valider avances et dépenses, rémunérations, paiements, clôture | ✓ | — | — | — |
| Corriger / annuler une recette validée | ✓ | — | — | — |
| Déclarer sa recette, consulter ses recettes, commission, dettes, paiements | — | — | — | ✓ (les siennes) |
| Paramètres, comptes du personnel, journal d'audit | ✓ | lecture | lecture | — |

Le **lecteur** (par exemple un associé ou un membre de la famille) consulte toute l'activité, mais
aucune saisie ni validation : l'API le refuse (policies) et l'app masque les boutons correspondants.
Les comptes lecteurs sont créés par le propriétaire (Rapports → Paramètres → Comptes du personnel).

Sécurité : jetons Sanctum par appareil (révoqués à la désactivation d'un compte), limitation des
tentatives de connexion, liens de téléchargement signés et temporaires, aucune suppression
d'opération financière (annulation avec motif, auteur et date, inscrite au journal).

## 6. API (extrait)

| Domaine | Routes |
|---|---|
| Session | `POST auth/login`, `POST auth/logout`, `GET me` |
| Tableau de bord | `GET dashboard?period=AAAA-MM`, `GET alerts` |
| Flotte | `vehicles` (CRUD, `status`, `financials`, `history`, `assignments`, `maintenance`), `drivers` (CRUD, `financials`) |
| Recettes | `revenues` (liste filtrée + totaux, saisie, `validate`, `remit`, `cancel`) |
| Dépenses | `expenses` (saisie multipart avec justificatif, `approve`, `cancel`, `receipt`), `expense-categories` |
| Chauffeurs | `driver-transactions` (`approve`, `reject`, `cancel`), `driver-debts` |
| Paie | `payrolls` (prévisionnel / validé), `payrolls/{id}/payments`, `payments/{id}/receipt-link`, `closures` |
| Rapports | `reports`, `reports/{type}`, `reports/{type}/link?format=pdf|xlsx` |
| Espace chauffeur | `me/dashboard`, `me/revenues`, `me/finances`, `me/advance-requests`, `me/vehicle` |
| Paramètres | `settings`, `users`, `audit-logs` |

## 7. Application mobile

```
mobile/lib/
├── core/        api (Dio + erreurs Laravel), theme (palette Stitch), format (FCFA, dates FR),
│                widgets (en-tête, cartes KPI, graphiques, formulaires), router (go_router)
└── features/
    ├── auth/    connexion, session (Riverpod)
    ├── staff/   dashboard, fleet, finances (recettes, dépenses, dettes, commissions), reports, operations
    ├── driver/  accueil, mes recettes (déclaration), mes finances (demande d'avance), mon profil
    └── shared/  modèles et dépôts d'accès à l'API
```

Les écrans suivent les 9 maquettes Stitch (vert #087A42, blanc, montants tabulaires en FCFA).
Différences volontaires avec les maquettes :

- **Exemples sénégalais remplacés** (plaques « DK- », numéros +221, Orange Money) par des données
  congolaises : +242, MTN Mobile Money, Airtel Money.
- **« Rappels de recette à 20:00 »** (profil) : non affiché, faute de notifications programmées.
  Pas d'interrupteur factice.
- **« Mot de passe oublié »** : explique que le propriétaire réinitialise le mot de passe (pas d'envoi
  d'e-mail configuré).
- **Acomptes** : un acompte versé en cours de mois est une **avance sur commission** (retenue à la
  paie), conformément au §7 du cahier des charges.

## 8. Limites connues et suite

- **Back-office web** : non inclus (toutes les fonctions sont dans l'app). À ajouter si besoin (Filament).
- **Notifications push** (rappel de déclaration, alertes) : non incluses.
- **Mode hors ligne** : les saisies nécessitent une connexion.
- **Réinitialisation du mot de passe par e-mail ou SMS** : non incluse.
- **Clôture** : une clôture est définitive ; une procédure de réouverture tracée pourra être ajoutée.
