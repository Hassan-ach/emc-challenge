# Installation — Covoiturage régional

## Prérequis

- Docker Engine avec le plugin Compose (ou Docker Desktop sur macOS et Windows), Git.
- Les ports **8000** (application) et **3306** (MySQL) libres sur la machine.
- Sur Windows, les commandes ci-dessous fonctionnent depuis **PowerShell** ; si vous avez
  **Git Bash** ou **WSL**, vous pouvez utiliser directement le script `./setup.sh` comme sur macOS.

## Téléchargement du projet

```sh
git clone https://github.com/Hassan-ach/emc-challenge.git
cd emc-challenge
```

## Installation en une commande — macOS, Linux, Windows Git Bash / WSL

Ouvrez un terminal dans le dossier du projet et lancez :

```sh
./setup.sh
```

Si vous obtenez `permission denied`, rendez le script exécutable une fois :

```sh
chmod +x setup.sh
```

`setup.sh` effectue, dans l'ordre :

1. copie `.env.example` vers `.env` si celui-ci n'existe pas (valeurs de développement uniquement) ;
2. construit et démarre les conteneurs avec `docker compose up -d --build` ;
3. attend que PHP et MySQL soient prêts ;
4. applique les migrations Doctrine ;
5. charge les fixtures **uniquement si la base est vide** (comptage des villes), afin de ne jamais écraser des données existantes ;
6. affiche les adresses et les comptes de démonstration.

Un second lancement de `./setup.sh` est sans danger : les migrations sont idempotentes et les fixtures sont ignorées dès que des villes existent.

## Installation depuis PowerShell (Windows)

Ouvrez PowerShell dans le dossier du projet et exécutez ces lignes une par une :

```powershell
copy .env.example .env
docker compose up -d --build
docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec -T app php bin/console doctrine:fixtures:load --no-interaction
```

La dernière commande charge les données de démonstration : ne l'exécutez que sur une base neuve, car elle remplace les données existantes.

Pour relancer la démo sans réinitialiser la base :

```powershell
docker compose up -d
```

## Accès

| Ressource | Adresse |
|---|---|
| Application | http://localhost:8000 |
| Back-office | http://localhost:8000/admin/fr |
| MySQL | `127.0.0.1:3306`, base `covoiturage` |

## Comptes de démonstration

| Rôle | Identifiant | Mot de passe |
|---|---|---|
| Administrateur | `admin@covoiturage.local` | `adminpass` |
| Conductrice | `salma@example.com` | `userpass` |
| Conducteur | `amine@example.com` | `userpass` |
| Passagère | `sofia@example.com` | `userpass` |
| Passager | `yassine@example.com` | `userpass` |

Les mots de passe ci-dessus sont ceux des comptes de démonstration créés par les fixtures. Le paiement est simulé : aucun vrai paiement n'est effectué.

## Vérification

```sh
docker compose exec -T app bin/phpunit
docker compose exec -T app composer phpstan
docker compose exec -T app php bin/console lint:twig templates
docker compose exec -T app php bin/console doctrine:migrations:status
```

La suite contient 253 tests (717 assertions), dont une course réelle entre deux processus pour une seule place disponible.

## Dépannage

| Symptôme | Cause probable | Correction |
|---|---|---|
| `required variable is missing a value` au lancement | `.env` absent | `cp .env.example .env` (macOS/Linux/Git Bash) ou `copy .env.example .env` (PowerShell), puis relancer l'installation |
| `permission denied` sur `./setup.sh` | Script non exécutable | `chmod +x setup.sh` |
| Port 8000 ou 3306 déjà occupé | Un autre service local | Arrêter ce service ou modifier le mapping dans `docker-compose.yml` |
| `Access denied for user 'covoiturage'` | `.env` modifié sans recréer le volume MySQL | `docker compose down -v`, puis relancer l'installation (efface la base locale) |
| Migration déjà appliquée | Base existante | Normal : `doctrine:migrations:migrate` ne refait rien |
| Fixtures non chargées | Base non vide | Normal : le script ne charge les fixtures que sur une base vierge |
| Page blanche ou erreur 500 | Cache Twig/Container périmé | `docker compose exec -T app php bin/console cache:clear` |
| Cartes ou géocodage indisponibles | Réseau sortant bloqué | Vérifier l'accès à `nominatim.openstreetmap.org` et `router.project-osrm.org` ; le prix bascule en estimation locale et un message l'indique |
