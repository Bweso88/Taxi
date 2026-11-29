# TAXI MANAGER — consignes pour les agents

Gestion d'une flotte de taxis (Congo, FCFA). Monorepo : `backend/` (Laravel 13, API REST, MySQL),
`mobile/` (Flutter 3.50, Riverpod 3, go_router). Lire `docs/ARCHITECTURE.md` avant toute évolution.

## Règles financières (non négociables)
- Montants en **entiers FCFA**. Arrondi au franc via `Money::percent`.
- Tout calcul financier vit dans `FinanceSummary`, `DriverLedger` ou `PayrollCalculator` : jamais dans
  un contrôleur, une resource ou l'app mobile.
- Recette générée ≠ montant remis ; avance / prêt ≠ dépense ; part propriétaire ≠ résultat.
- Les dépenses d'exploitation ne sont jamais déduites de la commission (sauf retenue exceptionnelle explicite).
- Aucune suppression d'opération financière : annulation tracée (`Cancellable`). Toute modification est
  journalisée (`Auditable`). Vérifier `PeriodLock::assertOpen` avant toute écriture datée.
- Pas de bouton factice ni de fonction simulée. Données de démo marquées « démo ».

## Backend
- Code par module : `app/Modules/<Module>/{Models,Actions,Http,Policies,Enums,Services,routes}`.
  Contrôleurs fins → Actions (transactions SQL) → Services ; FormRequest ; API Resource ; Policy
  (enregistrée dans `AppServiceProvider`).
- Routes de module montées dans `routes/api.php` sous `/api/v1`.
- Tests : `cd backend && vendor/bin/pest` (SQLite en mémoire par défaut) ; style : `vendor/bin/pint`.
- Colonnes de date : cast `DateOnly` (stockage AAAA-MM-JJ sur tous les SGBD).

## Mobile
- Material via `package:material_ui/material_ui.dart` (et non `flutter/material.dart`) ;
  localisation : `GlobalMaterialLocalizations.delegates`.
- `cd mobile && flutter analyze && flutter test` ; format : `dart format -l 120 lib test`.
- Les tests d'écran utilisent les réponses réelles de l'API dans `test/fixtures/` (via `FakeApiClient`).
