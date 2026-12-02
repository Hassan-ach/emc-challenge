# Covoiturage régional — Challenge PFE EMC

## Sujet choisi

**Sujet 3 — Plateforme de covoiturage régional.**

Une plateforme où un conducteur publie un trajet interurbain avec des étapes, et où un
passager réserve une **portion** de ce trajet — sans surréservation, même quand plusieurs
personnes réservent au même moment. Le paiement est simulé.

## Niveaux atteints

| Niveau | Thème | État |
|---|---|---|
| 1 | Modéliser | ✅ Entités, migrations, fixtures, back-office (CRUD véhicules et utilisateurs à ajouter) |
| 2 | Faire respecter les règles | ✅ Règles et tests, dont une course réelle entre deux processus |
| 3 | En faire un produit | ✅ Comptes, recherche, réservation, espace conducteur, profils et avis |
| 4 | S'ouvrir au monde | ✅ Nominatim, OSRM et carte Leaflet (limiteur global à 1 req/s à renforcer) |
| 5 | Livrer | ✅ Docker Compose, `INSTALL.md`, script `./setup.sh` (à rejouer sur machine propre) |

## Ce qui fonctionne

- **Données** : villes marocaines, véhicules, conducteurs, trajets avec étapes horodatées,
  réservations, paiements simulés, avis — le tout en attributs Doctrine, une migration MySQL
  et des fixtures réalistes chargées via le service de réservation.
- **Règles métier** : occupation calculée par segment, 1 à 4 places contiguës, prix figé à la
  réservation en centimes entiers, annulation passager (100 % / 50 % / 0 % selon l'heure
  d'embarquement) et annulation conducteur (100 %), avis après trajet effectué seulement,
  verrou `SELECT … FOR UPDATE` comme première instruction de la transaction.
- **Parcours** : recherche départ/arrivée/date, réservation d'une portion, espace conducteur
  avec liste des trajets, manifeste des passagers et historique, profils avec notes et avis,
  back-office EasyAdmin.
- **API externes** : géocodage Nominatim (cache 30 jours, User-Agent dédié), itinéraire OSRM
  pour le prix suggéré et la géométrie stockée, carte Leaflet lue depuis cette géométrie.
- **Internationalisation** : français, anglais, arabe avec mise en page RTL.
- **Interface** : thème Vantage (fond bleu-nuit, Geologica, un seul signal vert lime),
  hero à nuage de points du corridor Agadir → Ouarzazate → Marrakech.

## Reste à faire

- [ ] Limiteur Nominatim partagé entre requêtes et processus (le délai actuel est par instance)
- [ ] CRUD EasyAdmin des véhicules et des utilisateurs
- [ ] Test distinct de chevauchement simulé en plus de la course réelle
- [ ] Mesure de couverture (pilote pcov/xdebug indisponible dans le conteneur)
- [ ] Note conceptuelle d'une page (PDF) et archive ZIP des traces d'IA pour l'envoi
- [ ] Pousser le dernier commit avant la date limite

## Lancer le projet

Voir [`INSTALL.md`](INSTALL.md). En résumé, sur une machine avec Docker :

```sh
git clone https://github.com/Hassan-ach/emc-challenge.git
cd emc-challenge
./setup.sh
```

Puis ouvrir http://localhost:8000 et http://localhost:8000/admin/fr. Le script crée `.env`,
démarre les conteneurs, applique les migrations et charge les fixtures sur une base vierge.
Les instructions pour macOS, Windows PowerShell et Windows Git Bash/WSL sont dans
[`INSTALL.md`](INSTALL.md).

## Tests et qualité

```sh
docker compose exec -T app bin/phpunit
docker compose exec -T app composer phpstan
docker compose exec -T app php bin/console lint:twig templates
```

Suite verte : 253 tests, 717 assertions.

## Captures

### Accueil — recherche et corridor mesuré

![Accueil du site](assets/home.png)

### Recherche d'un trajet

![Résultats de recherche](assets/search_result.png)

### Fiche trajet — étapes, prix et carte

![Fiche d'un trajet](assets/trip.png)

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données et choix de conception
- [`docs/ERD.md`](docs/ERD.md) — schéma physique, index et requêtes
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions et réponses aux questions à trancher
- [`INSTALL.md`](INSTALL.md) — installation, comptes de démo et dépannage
- [`AGENTS.md`](AGENTS.md) — consignes de travail du dépôt
