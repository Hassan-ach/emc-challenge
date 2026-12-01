# Covoiturage régional — Challenge PFE EMC

## Sujet choisi

**Sujet 3 — Plateforme de covoiturage régional.**

Une plateforme où un conducteur publie un trajet interurbain avec des étapes, et où un
passager réserve une **portion** de ce trajet — sans surréservation, même quand plusieurs
personnes réservent au même moment.

## Niveaux atteints

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | à faire |
| 2 | Faire respecter les règles | à faire |
| 3 | En faire un produit | à faire |
| 4 | S'ouvrir au monde | à faire |
| 5 | Livrer | à faire |

## Ce qui fonctionne

Rien pour l'instant côté application. Le dépôt contient uniquement la **documentation de
conception** : le modèle de données, le schéma physique et le journal des décisions.

## Reste à faire

- [ ] Squelette Symfony 7.4 et environnement Docker
- [ ] Entités Doctrine et migrations
- [ ] Services métier (réservation, annulation, remboursement) et leurs tests
- [ ] Recherche, parcours de réservation, espaces conducteur et passager, profils, avis
- [ ] Back-office (EasyAdmin)
- [ ] Intégrations OSRM / Nominatim / carte Leaflet
- [ ] `INSTALL.md` et validation de l'installation sur une machine propre

## Lancer le projet

Voir `INSTALL.md` (à venir).

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données et choix de conception
- [`docs/ERD.md`](docs/ERD.md) — schéma physique, index et requêtes
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions
- [`AGENTS.md`](AGENTS.md) — consignes de travail du dépôt
