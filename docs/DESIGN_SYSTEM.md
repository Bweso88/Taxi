---
name: "TAXI MANAGER — Design System"
description: "Système de design SaaS moderne, minimaliste et financier pour la gestion de flotte de taxis TAXI MANAGER (vert #087A42 et blanc)."
---

## Overview

**TAXI MANAGER** (*« Gérez vos taxis. Maîtrisez vos revenus. »*) est une plateforme SaaS professionnelle de gestion financière et de flotte de taxis. L'interface privilégie la clarté comptable, la hiérarchie visuelle aérée et la rapidité d'exécution, tant sur ordinateur (propriétaire et gestionnaires) que sur mobile (chauffeurs).

Le style repose sur une esthétique **Modern SaaS** épurée : fonds blancs (`#FFFFFF`) et gris très clair (`#F5F7F6`), cartes à coins légèrement arrondis et ombres discrètes, dominées par le vert institutionnel (`#087A42`) et le vert forêt (`#064E32`), avec un rouge modéré (`#DC4545`) réservé aux dépenses et alertes critiques.

## Colors

La palette officielle de **TAXI MANAGER** repose sur le vert et le blanc :

- **Vert principal (`#087A42`) & Vert foncé (`#064E32`) :** Boutons d'action principaux, navigation active, recettes et résultats nets positifs.
- **Vert clair (`#E8F5ED`) & Vert accent (`#19B96B`) :** Fonds de badges positifs, survols, graphiques et indicateurs de croissance.
- **Blanc (`#FFFFFF`) & Gris clair (`#F5F7F6`) :** Surfaces de cartes et arrière-plan de travail aéré.
- **Rouge (`#DC4545`) & Orange (`#F59E0B`) :** Dépenses, dettes, alertes de maintenance et avertissements.

```yaml
colors:
  accent: "#19B96B"
  on-accent: "#05422B"
  accent-container: "#FEF3C7"
  on-accent-container: "#78350F"
  tint: "#E8F5ED"
  on-tint: "#064E32"
  success: "#087A42"
  on-success: "#FFFFFF"
  warning: "#B45309"
  on-warning: "#FFFFFF"
  light:
    primary: "#087A42"
    on-primary: "#FFFFFF"
    primary-container: "#064E32"
    on-primary-container: "#FFFFFF"
    secondary: "#064E32"
    on-secondary: "#FFFFFF"
    secondary-container: "#E8F5ED"
    on-secondary-container: "#064E32"
    error: "#DC4545"
    on-error: "#101010"
    error-container: "#FEE2E2"
    on-error-container: "#991B1B"
    background: "#F5F7F6"
    on-background: "#0F172A"
    surface: "#FFFFFF"
    surface-dim: "#E2E8F0"
    surface-bright: "#FFFFFF"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#F5F7F6"
    surface-container: "#E8F5ED"
    surface-container-high: "#E2E8F0"
    surface-container-highest: "#CBD5E1"
    on-surface: "#0F172A"
    surface-variant: "#E2E8F0"
    on-surface-variant: "#5B697E"
    outline: "#64748B"
    outline-variant: "#E2E8F0"
    inverse-surface: "#064E32"
    inverse-on-surface: "#FFFFFF"
    inverse-primary: "#19B96B"
  dark:
    primary: "#19B96B"
    on-primary: "#05422B"
    primary-container: "#087A42"
    on-primary-container: "#E8F5ED"
    secondary: "#E8F5ED"
    on-secondary: "#064E32"
    secondary-container: "#064E32"
    on-secondary-container: "#E8F5ED"
    error: "#FCA5A5"
    on-error: "#7F1D1D"
    error-container: "#991B1B"
    on-error-container: "#FEE2E2"
    background: "#0B1510"
    on-background: "#F1F5F9"
    surface: "#111F17"
    surface-dim: "#0B1510"
    surface-bright: "#1E3327"
    surface-container-lowest: "#08100C"
    surface-container-low: "#111F17"
    surface-container: "#16291F"
    surface-container-high: "#1E3327"
    surface-container-highest: "#274032"
    on-surface: "#F1F5F9"
    surface-variant: "#274032"
    on-surface-variant: "#97A5BA"
    outline: "#64748B"
    outline-variant: "#274032"
    inverse-surface: "#F1F5F9"
    inverse-on-surface: "#0F172A"
    inverse-primary: "#087A42"
```

## Typography

La typographie repose sur **Inter** pour l'ensemble de l'interface SaaS (titres, indicateurs KPI, libellés et corps de texte), associée à **JetBrains Mono** pour les immatriculations et alignements numériques précis. Tous les montants en **FCFA** utilisent `tabular-nums`.

```yaml
typography:
  display-lg:
    fontFamily: "Inter"
    fontSize: 36px
    fontWeight: 700
    lineHeight: 44px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Inter"
    fontSize: 28px
    fontWeight: 700
    lineHeight: 34px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Inter"
    fontSize: 24px
    fontWeight: 700
    lineHeight: 32px
    letterSpacing: -0.25px
  headline-md:
    fontFamily: "Inter"
    fontSize: 20px
    fontWeight: 600
    lineHeight: 28px
    letterSpacing: -0.1px
  title-lg:
    fontFamily: "Inter"
    fontSize: 18px
    fontWeight: 600
    lineHeight: 24px
    letterSpacing: 0px
  title-md:
    fontFamily: "Inter"
    fontSize: 16px
    fontWeight: 600
    lineHeight: 22px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Inter"
    fontSize: 15px
    fontWeight: 400
    lineHeight: 22px
    letterSpacing: 0px
  body-md:
    fontFamily: "Inter"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 20px
    letterSpacing: 0px
  body-sm:
    fontFamily: "Inter"
    fontSize: 13px
    fontWeight: 400
    lineHeight: 18px
    letterSpacing: 0px
  label-lg:
    fontFamily: "Inter"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 20px
    letterSpacing: 0px
  label-md:
    fontFamily: "Inter"
    fontSize: 12px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.1px
  label-sm:
    fontFamily: "Inter"
    fontSize: 12px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.1px
  mono-md:
    fontFamily: "JetBrains Mono"
    fontSize: 13px
    fontWeight: 500
    lineHeight: 18px
    letterSpacing: 0px
  mono-sm:
    fontFamily: "JetBrains Mono"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0px
```

## Layout & Spacing

Sur ordinateur, une barre latérale fixe à gauche (`256px`) encadre la zone centrale fluide (`#F5F7F6`) organisée en grille 12 colonnes avec gouttières de `16px` et marges de `24px`. Sur mobile, la navigation bascule vers une barre inférieure à 4 onglets.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 32px
  page-margin: 24px
```

## Elevation & Depth

Surfaces blanches (`#FFFFFF`) sur fond gris clair (`#F5F7F6`), délimitées par des bordures fines (`1px` `#E2E8F0`) et des ombres très discrètes sur les cartes interactives et modales.

## Shapes

Coins légèrement arrondis : `10px` (`md`) pour les cartes et graphiques, `8px` (`DEFAULT`) pour les boutons et champs de saisie, `6px` (`sm`) pour les badges de plaque, et `9999px` (`full`) pour les pastilles de statut.

```yaml
rounded:
  sm: 6px
  DEFAULT: 8px
  md: 10px
  lg: 14px
  xl: 20px
  full: 9999px
```

## Motion & Micro-interaction

Transitions sobres et rapides (`100ms` pour les boutons et onglets, `220ms` pour les panneaux), sans aucune animation superflue.

```yaml
motion:
  state-change:
    duration: 100ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 220ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 150ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

## Voice & Content Strategy

- **Ton :** Professionnel, clair et orienté décision financière.
- **Devise :** Tous les montants sont exprimés en **FCFA** (ex. `1 200 000 FCFA`), avec séparateur de milliers par espace.
- **Différenciation visuelle :** Vert (`#087A42`) pour les recettes et résultats positifs ; rouge (`#DC4545`) pour les dépenses, dettes et alertes ; orange (`#F59E0B`) pour les avertissements et échéances.

## Components

This design system includes the following components in `components/`:
- `button`: `components/button.html` — `button-primary`, `button-secondary`, `button-icon`, `button-with-icon`
- `typography`: `components/typography.html` — `typography-display`, `typography-body`, `typography-label`, `typography-mono`
- `card`: `components/card.html` — `card-elevated`, `card-action`, `card-interactive-2`
- `badge`: `components/badge.html` — `badge-success`, `badge-warning`, `badge-error`, `badge-status`, `badge-numeric`, `badge-dot`
- `table`: `components/table.html` — `table-standard`
