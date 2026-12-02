# Covoiturage régional — Challenge PFE EMC

## Sujet

**Sujet 3 — Plateforme de covoiturage régional.**

Un conducteur publie un trajet entre villes marocaines avec des étapes et un prix. Un
passager recherche un trajet et réserve une portion entre deux de ces étapes. Le paiement
est simulé, les annulations suivent des règles explicites et chacun peut laisser un avis
après le trajet.

## Niveaux atteints

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | ✅ |
| 2 | Faire respecter les règles | ✅ |
| 3 | En faire un produit | ✅ |
| 4 | S'ouvrir au monde | ✅ |
| 5 | Livrer | ✅ |

## Ce qui fonctionne

- **Données et règles** : occupation calculée par segment, 1 à 4 places contiguës, prix figé
  à la réservation en centimes entiers, verrou `SELECT … FOR UPDATE` sur le trajet, aucune
  surréservation même avec deux réservations simultanées, annulation passager (100 % / 50 % /
  0 %) et conducteur (100 %), avis après trajet effectué uniquement.
- **Parcours** : recherche par départ, arrivée et date, réservation d'une portion, espace
  conducteur avec passagers et historique, profils avec notes et avis, back-office EasyAdmin.
- **API externes** : Nominatim pour le géocodage, OSRM pour le prix suggéré, carte Leaflet
  lue depuis la géométrie enregistrée avec le trajet.
- **Interface** : thème Vantage, français / anglais / arabe avec mise en page RTL.

## Captures

### Accueil

![Accueil du site](assets/home.png)

### Recherche d'un trajet

![Résultats de recherche](assets/search_result.png)

### Fiche trajet

![Fiche d'un trajet](assets/trip.png)

## Lancer le projet

```sh
git clone https://github.com/Hassan-ach/emc-challenge.git
cd emc-challenge
./setup.sh
```

Ouvrir ensuite http://localhost:8000 et http://localhost:8000/admin/fr.

Le script crée `.env`, démarre Docker, applique les migrations et charge les données de
démonstration sur une base vierge. Les instructions pour Windows PowerShell et Windows
Git Bash/WSL, les comptes de démonstration et le dépannage sont dans [`INSTALL.md`](INSTALL.md).

## Livrables d'envoi

La note conceptuelle d'une page est dans
[`docs/note-conceptuelle.pdf`](docs/note-conceptuelle.pdf). Les traces d'usage de l'IA sont
dans [`docs/ai-logs/`](docs/ai-logs/), avec l'archive prête à joindre
[`ai-traces.zip`](docs/ai-logs/ai-traces.zip). Ces deux fichiers accompagnent l'email d'envoi.

## Documentation

[`docs/MODELE.md`](docs/MODELE.md) · [`docs/ERD.md`](docs/ERD.md) ·
[`docs/DECISIONS.md`](docs/DECISIONS.md) · [`INSTALL.md`](INSTALL.md)
