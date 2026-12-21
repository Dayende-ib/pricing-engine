# Pricing Engine

[![Tests](https://github.com/Dayende-ib/pricing-engine/actions/workflows/tests.yml/badge.svg)](https://github.com/Dayende-ib/pricing-engine/actions/workflows/tests.yml)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Livewire 4](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![PHPStan](https://img.shields.io/badge/PHPStan-Larastan-2A5EA7)
[![Licence MIT](https://img.shields.io/badge/licence-MIT-blue.svg)](LICENSE)

Moteur de chiffrage de projets logiciels pour freelances et petites agences.
À partir d'une liste de fonctionnalités, il estime les heures, applique la complexité
et le risque, ajoute les coûts externes, puis propose **trois prix** (plancher, cible,
premium) avec un détail ligne par ligne de chaque calcul.

> **Statut :** le moteur de calcul, le modèle de données et l'authentification sont en place
> et testés. L'interface de création de devis est en cours de développement.

## Pourquoi ce projet

Chiffrer un projet « au feeling » mène soit à des devis trop bas, soit à des clients perdus.
Ce moteur rend le prix **explicable** : chaque montant du devis peut être justifié au client
par une ligne du détail.

## Comment le prix est calculé

```mermaid
flowchart LR
    F[Fonctionnalités<br/>heures × quantité] --> H[Heures de base]
    H --> A[Heures ajustées<br/>× complexité × risque]
    A --> D[Coût de développement<br/>× taux horaire]
    D --> C[Coût avant marge]
    E[Coûts externes<br/>sur la durée du projet] --> C
    J[Ajustements<br/>% ou montant fixe] --> C
    R[Réserve de risque<br/>% du coût dev] --> C
    C --> P1[Prix plancher]
    C --> P2[Prix cible]
    C --> P3[Prix premium]
```

| Étape | Règle |
|---|---|
| Complexité | Faible ×1,00, Normale ×1,10, Élevée ×1,25, Très élevée ×1,40 |
| Risque | Faible ×1,00, Moyen ×1,10, Élevé ×1,20 |
| Marge | `prix = coût / (1 - marge)`, avec une marge minimale, cible et premium par profil |
| Arrondi | Arrondi commercial au palier supérieur (XOF, EUR, USD) |

Chaque résultat contient un `breakdown` qui explique chaque étape (par exemple
`Coût développement : 120 h × 15 000 XOF/h`).

## Architecture

```
app/
├── DTOs/Pricing/        Entrées et sorties typées (PricingInput, PricingResult, PriceBreakdown…)
├── Enums/               Complexité, risque, statut de devis, source d'estimation (IA, manuel, modèle, historique)
├── Models/              Project, Feature, Quote, QuoteItem, PricingProfile, ExternalCost, AIAnalysis…
└── Services/Pricing/
    ├── PricingEngine.php         Orchestration du calcul complet
    ├── HourEstimator.php         Somme des heures estimées
    ├── RiskCalculator.php        Facteurs et ajustements
    ├── MarginCalculator.php      Prix plancher, cible, premium
    └── PriceRangeCalculator.php  Arrondi commercial
```

Le moteur est découplé de Laravel : chaque service est une classe pure, injectée dans
`PricingEngine` et testée unitairement. Le modèle `AIAnalysis` et la source d'estimation
`IA` préparent l'estimation automatique des heures à partir d'un cahier des charges.

## Stack

- **Back-end :** PHP 8.3, Laravel 13, Fortify (authentification, 2FA, passkeys)
- **Front-end :** Livewire 4, Flux, Vite
- **Qualité :** PHPUnit, Laravel Pint, PHPStan (Larastan), GitHub Actions

## Démarrage local

Prérequis : PHP 8.3, Composer 2, Node.js 22.

```bash
git clone https://github.com/Dayende-ib/pricing-engine.git
cd pricing-engine
composer setup     # dépendances, .env, clé, migrations, build front
composer dev       # serveur de développement
```

## Tests et qualité

```bash
composer test          # style (Pint), analyse statique (PHPStan) puis tests
php artisan test       # tests uniquement
```

Les services de calcul sont couverts par des tests unitaires dans
`tests/Unit/Services/Pricing/`. La CI exécute le style, l'analyse statique, les migrations
et les tests à chaque push et pull request.

## Feuille de route

- [x] Moteur de calcul et détail ligne par ligne
- [x] Modèle de données (projets, fonctionnalités, devis, profils de prix)
- [x] Authentification avec 2FA et passkeys
- [ ] Interface de création de devis
- [ ] Estimation des heures par IA à partir d'un cahier des charges
- [ ] Export PDF du devis

## Licence

[MIT](LICENSE)
