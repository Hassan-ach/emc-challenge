# Journal des décisions — Plateforme de covoiturage régional

> Journal daté des décisions de conception et des hypothèses retenues.
> Le modèle est décrit dans [`MODELE.md`](./MODELE.md), le schéma physique dans
> [`ERD.md`](./ERD.md).

**Convention.** Chaque décision porte un identifiant (`D-xx`) et indique : la décision,
sa justification, et sa conséquence. Une décision prise ne se rediscute pas sans une
nouvelle entrée datée.

---

## Cadre du projet

| Élément | Valeur |
|---|---|
| Sujet | **Sujet 3 — Plateforme de covoiturage régional** |
| Stack imposée | Symfony 7.4 · PHP 8.2+ · MySQL 8 · Doctrine ORM + migrations |
| Front | Twig + Stimulus, Leaflet/OpenStreetMap |
| Échéance | 2 décembre 2026, 22 h 00 (heure du Maroc) |
| Budget de travail | ≈ 24 h → application démontrable, pas un produit fini |

**Principe directeur (D-02) :** simplifier l'*implémentation*, jamais l'*idée centrale*.
Trois niveaux solides valent mieux que cinq niveaux bâclés.

---

## 1. Cadrage et périmètre

### D-01 — Sujet retenu : le covoiturage · 01/12/2026
Covoiturage choisi parmi les quatre sujets. C'est celui dont le cœur métier
(disponibilité par tronçon) est le plus démonstratif, au prix d'une difficulté plus élevée.
Risque assumé et compensé par les coupes des décisions suivantes.

### D-02 — Discipline de périmètre · 01/12/2026
Chaque heure est investie dans : le modèle par tronçon, ses tests, la documentation,
l'historique Git et Docker. Le reste est minimal.

### D-03 — Principe central : un trajet est une suite ordonnée d'arrêts · 01/12/2026
Un trajet est une liste ordonnée de villes ; chaque paire consécutive forme un tronçon.
Une réservation n'occupe que les tronçons contigus de sa portion. Les places sont comptées
**par tronçon**.
*Conséquence :* une même place peut être revendue sur des portions successives — c'est la
valeur du produit, et la règle du niveau 2 en découle directement.

### D-04 — L'admin est un outil d'exploitation, pas un rôle produit · 01/12/2026
Le sujet ne cite que conducteur et passager au niveau 3. L'administrateur existe
uniquement pour satisfaire le back-office du niveau 1.
*Conséquence :* ~5 écrans, environ une heure de travail, pas de fonctionnalités inventées.

### D-05 — Les villes sont créées uniquement par l'administrateur · 01/12/2026
Les conducteurs ne peuvent pas créer de ville.
*Justification :* des doublons (`Marrakech` / `marrakech`) cassent silencieusement la
recherche, qui s'appuie sur l'identifiant de la ville.

### D-06 — Ordre du parcours, avec gardes · 01/12/2026
`Admin → Villes` → `Conducteur → Véhicule` → `Conducteur → Trajet`.
- Moins de 2 villes : publication désactivée avec un message explicite.
- Aucun véhicule : redirection vers « Ajouter un véhicule ».
- Aucun résultat de recherche : état vide explicite, jamais une page blanche.

## 2. Modèle de données

### D-07 — Formulaire véhicule · 01/12/2026
Champs : marque, modèle, immatriculation (unique), places totales (2–9), propriétaire =
utilisateur courant.
`Trip.seats_offered` correspond aux places **passagers**, au maximum `vehicle.seats − 1`
(le conducteur n'est pas un passager). Modifier les places d'un véhicule n'affecte que
les trajets futurs : chaque trajet fige sa capacité.

### D-08 — Formulaire trajet · 01/12/2026
Champs : véhicule (parmi les siens), ville de départ, ville d'arrivée (différente),
0 à 3 arrêts intermédiaires ordonnés (aucun doublon), horaire de départ, horaire
d'arrivée, places offertes, prix.
Pas de glisser-déposer : l'ordre des lignes du formulaire est l'ordre du trajet.

### D-09 — Le serveur calcule, le conducteur ne saisit pas · 01/12/2026
À la soumission : distance routière OSRM sur la chaîne d'arrêts → distances par tronçon
→ horaires interpolés → `price_per_km` dérivé → capacité figée.
Si OSRM échoue : repli haversine × 1,25, trajet marqué `distance_estimated` et
**publié quand même**.
*Justification :* une démonstration ne doit jamais être bloquée par une API gratuite.

*Amendé par D-29 (OSRM est aussi appelé par l'aperçu, avant la création).*

### D-14 — Chaîne d'arrêts et modèle temporel · 01/12/2026
- **Ensemble ordonné, pas liste chaînée** : l'ordre est la colonne `position`, pas un
  pointeur `next_stop_id`. La recherche « A avant B » devient une comparaison de
  positions ; un pointeur imposerait un CTE récursif, empêcherait le tri SQL et
  autoriserait des cycles.
- **Chaque arrêt porte le tronçon suivant** : `leg_to_next_km`, `leg_to_next_price`
  (nullable). Invariant : un seul arrêt terminal par trajet.
- **`scheduled_at` absolu par arrêt** (et non une durée relative) : la recherche par jour
  reste un intervalle indexé, et un trajet de nuit traverse minuit sans ambiguïté.
- Le conducteur saisit **départ et arrivée** ; le serveur interpole les arrêts
  intermédiaires par la distance et **force le dernier arrêt sur l'arrivée déclarée**.
- Les prix de tronçon sont dérivés du prix total et **somment exactement au total** ;
  le dernier tronçon absorbe l'arrondi.
- Stockage en **UTC**, affichage en `Africa/Casablanca`.

### D-15 — Entité Booking et source de vérité de l'occupation · 01/12/2026
`trip_id` est **obligatoire** : une position n'a de sens qu'à l'intérieur d'un trajet.
`Booking` porte `from_position`, `to_position`, `seats`, `price`.
**Pas de table de tronçons matérialisée** : l'occupation d'un tronçon est calculée à
partir des réservations qui le couvrent.
*Justification :* une seule source de vérité, donc pas de compteur à maintenir ni de dérive.
*Intégrité :* index unique `(trip_id, position)` sur `trip_stop`, et vérification
applicative que les deux positions appartiennent au trajet.

### D-17 — Granularité d'une réservation · 01/12/2026
Une réservation = un compte, **1 à n places**, **une plage contiguë** de tronçons.
Une famille de 4 remplit un véhicule de 4 places en une seule réservation.
- `seats ≤ min(places libres) sur chaque tronçon de la plage`, pas seulement le premier.
- Deux plages disjointes = deux réservations distinctes.
- L'annulation porte sur **toutes** les places de la réservation. Pas d'annulation partielle.

*Amendé par D-30 (plafond de 4 places et règles de réservation).*

## 3. Règles et cycle de vie

### D-10 — Un trajet n'est modifiable que sans réservation · 01/12/2026
Tant qu'un trajet n'a **aucune** réservation, il est modifiable. Dès la première
réservation, il devient immuable : le formulaire disparaît, seule reste l'action
« Annuler le trajet ».

### D-11 — Réponse à la question 3 du sujet · 01/12/2026
Aucune modification silencieuse : un conducteur qui doit changer un trajet **annule**
(toutes les réservations sont annulées, les paiements remboursés, les places libérées)
puis **republie**.
*Justification :* un système de notification et de remboursement partiel serait impossible
à tester correctement dans le temps imparti ; l'annulation est un comportement explicite
et vérifiable.

### D-12 — Bande de prix définie par l'administrateur · 01/12/2026
L'administrateur fixe un **couloir de prix au kilomètre** (min/max). Un trajet dont le
tarif dérivé sort de la bande est **refusé à la publication**.
Il s'agit d'une **bande de prix, pas d'une commission** : aucune commission n'est
prélevée (le paiement est simulé, une commission serait une comptabilité non démontrable).
- Unité : **MAD par kilomètre** (une seule bande vaut pour un trajet de 80 km comme de 400 km).
- Stockage : entité `PlatformSetting` (ligne unique), éditable par l'admin.
- Le conducteur saisit un **prix total par place** ; le formulaire affiche le tarif au km
  dérivé et le valide en direct.
- Bornes **incluses**, comparaison en **centimes entiers**.
- Message de refus avec la fourchette concrète pour ce trajet (« pour 400 km : 100–240 MAD »).
- **Aucun effet rétroactif** : changer la bande ne modifie pas les trajets existants.

### D-13 — La marge horaire est purement visuelle · 01/12/2026
Les horaires des arrêts intermédiaires sont des estimations : ils s'affichent
`≈ 13:30 (±15 min)`. Le départ et l'arrivée, déclarés par le conducteur, s'affichent
**exactement**, sans `≈`.
La marge n'influence **aucune logique** : ni la recherche par date, ni la limite de
réservation, ni la clôture du trajet, ni les délais d'annulation.
*Limite assumée :* une seule valeur globale, donc un trajet de 6 h porte la même marge
qu'un trajet de 40 min.

### D-16 — Concurrence : transaction + verrou sur la ligne `trip` · 01/12/2026
Une transaction seule **ne suffit pas** : deux lectures simultanées voient la même
occupation et insèrent toutes les deux.
Séquence retenue :
```
BEGIN;
SELECT id FROM trip WHERE id = :trip FOR UPDATE;   -- point de sérialisation
SELECT … FROM booking WHERE chevauchement …;
-- calcul par tronçon ; si dépassement → ROLLBACK
INSERT INTO booking …;
COMMIT;
```
- Portée du verrou : **la ligne du trajet** (grossier, assumé).
- Écarté : verrouiller seulement les réservations chevauchantes (rien à verrouiller s'il
  n'en existe aucune — problème du phantom) ; `SERIALIZABLE` (gestion des interblocages).
- *Compromis documenté :* verrou grossier acceptable à ce niveau de concurrence ; à
  l'échelle, il faudrait le découper par tronçon.

*Amendé par D-31 (le verrou doit être la première instruction de la transaction).*

### D-19 — Autorité sur la distance et le prix · 01/12/2026
OSRM est appelé **uniquement à la création du trajet**. Jamais à la réservation, à
l'affichage d'une liste, ni au rendu d'une page.
Le prix de la réservation est **copié** : une modification ultérieure du tarif ou de la
bande ne change pas un billet vendu.
*Justification :* l'API externe sort du chemin critique ; l'historique reste reproductible.

*Amendé par D-29 (OSRM est aussi appelé à l'aperçu, avant création).*

### D-21 — Clôture du trajet par le conducteur · 01/12/2026
Le **propriétaire** du trajet marque le trajet terminé (`completed_at`). Un conducteur
sait quand la course s'est réellement terminée ; une horloge ne le sait pas.
- Gardes : propriétaire uniquement, et seulement **après l'heure de départ**.
- Les avis se débloquent à la clôture.
- Les réservations n'ont pas de statut « terminée » propre : il est dérivé du trajet.
- *Mode de défaillance identifié :* si le conducteur n'agit jamais, les avis resteraient
  bloqués — corrigé par D-27.

### D-27 — Clôture hybride · 01/12/2026
Deux chemins vers « terminé », le premier qui survient :
1. **Explicite** : le propriétaire clique sur « Terminer » → `completed_at` renseigné.
2. **Automatique** : si `completed_at` est vide et
   `now ≥ dernier_arrêt.scheduled_at + X`, le trajet est terminé.

- **X** est un nouveau paramètre `PlatformSetting.auto_complete_after_minutes`
  (défaut 120, éditable par l'admin).
- **X n'est pas la marge d'affichage** (D-13) : l'une est une tolérance de rendu, l'autre
  un délai métier. Deux champs distincts, jamais fusionnés.
- Ne s'applique qu'aux trajets non annulés.
- La règle des avis utilise le même prédicat : les avis ne peuvent jamais rester bloqués.
- *Implémentation :* évalué à la lecture
  (`completed_at IS NOT NULL OR now ≥ arrivée + X`) — **aucune tâche planifiée**.

### D-24 — Avis · 01/12/2026
Avis **mutuels** : passager → conducteur et conducteur → passager.
Un seul avis par couple `(réservation, auteur)` — contrainte d'unicité.
Autorisé uniquement si la réservation est confirmée **et** le trajet terminé.
Note de 1 à 5 et commentaire optionnel ; le profil affiche la moyenne et le nombre d'avis.

### D-28 — Annulation : deux politiques distinctes · 01/12/2026
Le passager et le conducteur n'annulent pas dans les mêmes conditions. Le remboursement est
calculé par **un seul service**, fondé sur l'heure d'embarquement (`scheduled_at` de l'arrêt
`from_position`).

**Passager** — remboursement dégressif :

| Délai avant l'embarquement (`t`) | Remboursement |
|---|---|
| `t > 24 h` | 100 % |
| `2 h < t ≤ 24 h` | 50 % |
| `t ≤ 2 h` | 0 % |

Bornes explicites : à exactement 24 h, le remboursement est de 50 % ; à exactement 2 h, il
est de 0 %.

L'annulation libère **exactement les tronçons de cette réservation** ; les autres
réservations du trajet ne bougent pas.

**Conducteur** — annulation du trajet : toutes les réservations sont annulées, remboursées à
**100 %**, places libérées (comportement de D-11).

**Admin** — passe par le même service, avec les règles du conducteur.

Schéma :
- `Booking.cancelled_by` : `passenger`, `driver` ou `admin` (nullable).
- `Payment.refund_amount` : DECIMAL(10,2) nullable ; le statut `refunded` couvre aussi les
  remboursements **partiels**. Un remboursement de 0 laisse le statut à `paid`.
- Un cas de test par borne (24 h, 2 h).

*Conséquence :* annuler à 3 h de l'embarquement rend 50 %, à 1 h rien. Le montant remboursé
est stocké, jamais recalculé après coup.

### D-30 — Règles de réservation · 01/12/2026
*Amende D-17.*

- **Statuts : uniquement `confirmed` et `cancelled`.** `pending` disparaît. Une réservation
  est créée `confirmed` avec un `Payment` `paid` **dans la même transaction** (paiement
  simulé).
  *Justification :* une réservation `pending` ne compterait pas dans la requête de
  disponibilité et permettrait la surréservation.
- **Un conducteur ne peut pas réserver son propre trajet.**
- **La réservation ferme à l'heure d'embarquement** (`scheduled_at` de l'arrêt
  `from_position`), pas à l'heure de départ du trajet : on peut monter à un arrêt
  intermédiaire après le départ.
- **Un passager ne peut pas détenir deux réservations actives qui se chevauchent** sur le
  même trajet (chevauchement = au moins un tronçon commun).
- **La recherche affiche les places disponibles pour la portion demandée** :
  `seats_available = seats_offered − max(occupation)` sur ses tronçons ; les trajets où ce
  nombre est inférieur à 1 sont masqués.
- **Places par réservation : 1 à 4**, tout ou rien.

*Conséquence :* le nombre affiché dans les résultats est ce que le passager peut réellement
réserver, pas la capacité du véhicule.

### D-31 — Concurrence : verrou en première instruction · 01/12/2026
*Amende D-16 et D-23.*

Le `SELECT … FOR UPDATE` sur la ligne `trip` doit être la **première instruction** de la
transaction de réservation :

```sql
BEGIN;
SELECT id FROM trip WHERE id = :trip FOR UPDATE;   -- première instruction
...
COMMIT;
```

*Justification :* en InnoDB / REPEATABLE READ, le snapshot de lecture est pris à la première
lecture cohérente. Toute lecture antérieure au verrou — y compris un chargement Doctrine
implicite — fige un état potentiellement périmé et fausse la vérification d'occupation.
**Rien ne doit être chargé via Doctrine avant le verrou** dans cette transaction.

Tests de concurrence, deux niveaux aux preuves différentes :
1. **Entrelacement simulé** (test unitaire, conservé de D-23) : prouve que l'algorithme
   refuse la seconde réservation quand les places manquent. Limite : ne prouve pas le
   comportement du moteur.
2. **Concurrence réelle** : deux connexions distinctes (A garde le verrou, B tente une
   réservation avec un `innodb_lock_wait_timeout` court et doit bloquer ou échouer), **ou**
   deux processus parallèles (`Symfony Process` lançant une commande console de réservation)
   sur un trajet avec **une seule place libre**, en vérifiant qu'exactement une réussit.
   Limite : dépend du moteur et de la machine, donc plus lent.

*Conséquence :* « verrou en premier » devient une contrainte de code vérifiée par un test,
pas une intention.

## 4. Comptes et back-office

### D-18 — Deux tables d'identité, un seul firewall · 01/12/2026
`Admin` n'est pas un client : entité et table séparées, cycle de vie séparé. Un
administrateur ne peut pas réserver de trajet.
- Deux entités implémentant `UserInterface` : `User` et `Admin`.
- **Un seul firewall** `main` avec un `chain_provider` (`users_provider`, `admins_provider`) :
  une page de connexion, une session.
- **Explicitement pas deux firewalls** : `/admin/login` + `/login` coûte des heures de
  configuration et provoque l'erreur classique « authentifié sur le mauvais firewall ».
- `ROLE_ADMIN` n'est accordé qu'à `Admin` ; `access_control` protège `^/admin`.
- **Règle :** aucune collision d'identifiant entre les deux tables (email unique sur les
  deux, ou identifiants admin distincts) — le `chain_provider` retient la première
  correspondance, silencieusement.

### D-20 — Back-office : EasyAdmin 4 · 01/12/2026
EasyAdmin pour le back-office.
`NEW` et `EDIT` sont **désactivés** sur `Trip` et `Booking` ; les actions « Annuler »
appellent les mêmes services de domaine que le parcours client.
*Justification :* une édition brute contournerait les invariants (places, prix figé,
immuabilité). Toute écriture admin passe par le même chemin que l'écriture client.
`City` conserve un CRUD complet ; `User`/`Admin` en édition restreinte ; `Review` en
suppression seule.

## 5. Intégrations externes

### D-22 — APIs externes et carte · 01/12/2026
- **Nominatim** : uniquement dans le formulaire de ville côté admin (nom → coordonnées).
  Résultats mis en cache, ≤ 1 requête/s, `User-Agent` réel, pas de géocodage en masse.
- **OSRM** : calcule l'itinéraire et la distance du trajet, **à la création uniquement**.
- **Affichage** : Leaflet + tuiles OpenStreetMap, avec l'attribution OSM obligatoire.

### D-26 — Géométrie calculée une fois, stockée, rendue depuis la base · 01/12/2026
- OSRM est appelé à la création, en même temps que le calcul de distance.
- La géométrie est stockée sur le trajet : `Trip.route_geometry` (JSON nullable),
  en **polyligne GeoJSON simplifiée** (`overview=simplified`, `geometries=geojson`).
- **La carte est rendue depuis la base.** Aucun appel OSRM au rendu : pas de risque de
  quota pendant la démonstration, et la page fonctionne si OSRM est indisponible.
- Géométrie nulle (échec à la création) → repli sur des segments droits entre les
  coordonnées des arrêts : dégradé, jamais cassé.
- Détails à retenir : OSRM attend l'ordre **`lon,lat`** ; `router.project-osrm.org` est un
  serveur de démonstration — mettre en cache et documenter la limite.

### D-29 — Prix suggéré et aperçu OSRM · 01/12/2026
*Amende D-09 et D-19.*

Le sujet demande de **proposer** au conducteur un prix fondé sur la distance routière réelle.

- Prix suggéré = `total_km` (distance OSRM) × `suggested_price_per_km`, arrondi au MAD.
- `suggested_price_per_km` est un nouveau champ de `PlatformSetting`, dont la valeur par
  défaut est le **milieu de la bande de prix** (D-12). Si la bande n'est pas construite, la
  valeur par défaut devient une constante.
- Le formulaire de trajet **pré-remplit** le prix suggéré ; le conducteur peut le modifier,
  et sa valeur reste contrôlée par la bande (D-12).
- La suggestion et l'aperçu de carte étant nécessaires **avant** la soumission, un
  **endpoint d'aperçu** appelle OSRM une fois pour la chaîne d'arrêts et renvoie distance,
  km par tronçon, géométrie et prix suggéré. Le résultat est **mis en cache** (clé = liste
  ordonnée des identifiants de villes).
- L'étape de création **réutilise** ce résultat : OSRM est appelé **au plus une fois par
  création de trajet**.

*Formulation amendée de D-19 :* « OSRM est appelé à l'aperçu ou à la création du trajet,
jamais à la réservation ni au rendu d'une page. »

Repli inchangé : haversine × 1,25 et `distance_estimated = 1`.

*Conséquence :* le conducteur voit une distance et un prix avant de publier, sans multiplier
les appels à l'API.

## 6. Tests, paramètres et priorisation

### D-23 — Tests de concurrence · 01/12/2026
Test par **entrelacement simulé** au niveau du service (deux réservations en course sur le
même tronçon), plus une note explicite dans ce journal : les processus PHP réellement
parallèles ne sont pas testés.
*Justification :* un test parallèle réel est lent et instable ; une limite énoncée vaut
mieux qu'un test vert trompeur.

*Amendé par D-31 (un test de concurrence réelle est ajouté en plus de l'entrelacement simulé).*

### D-25 — Stockage de `time_margin_minutes` · 01/12/2026
La marge d'affichage vit dans `PlatformSetting`, à côté de la bande de prix, éditable par
l'admin. Appliquée au rendu uniquement, jamais stockée sur les trajets.

### D-32 — Priorisation du travail · 01/12/2026
Le travail requis par le sujet passe avant tout le reste.

**Requis — construit en premier.**
Les décisions de revue (D-28 à D-31), les niveaux 1 à 5 du sujet, les tests, la
documentation et Docker.

**Souhaitable — nécessaire au produit, mais simple.**
Recherche, parcours de réservation, espace conducteur, profils, avis.

**Optionnel — construit seulement si le requis et le souhaitable sont terminés et testés.**

| Élément optionnel | Repli s'il est abandonné |
|---|---|
| Marge d'affichage ± minutes (D-13, D-25) | Horaires affichés sans `≈` ni ± ; le champ `time_margin_minutes` disparaît. |
| Bande de prix (D-12) | Plus de contrôle du tarif ; `min_price_per_km` et `max_price_per_km` disparaissent ; le prix suggéré garde une constante par défaut. |
| Clôture automatique hybride (D-27) | Clôture explicite par le conducteur uniquement ; `auto_complete_after_minutes` disparaît. |
| Table `Admin` séparée (D-18) | `ROLE_ADMIN` sur `User` ; la table `admin` disparaît ; un admin pourrait alors réserver, limite assumée. |
| Gardes et finitions d'UX au-delà du sujet | Comportement par défaut des formulaires. |

**Ordre d'abandon si le temps manque :**
1. la marge d'affichage,
2. la bande de prix,
3. la clôture automatique,
4. la table `Admin`.

*Conséquence :* chaque élément optionnel a un repli documenté, et son abandon ne casse aucun
élément requis.

### D-33 — Mapping des types MySQL avec Doctrine DBAL 4 · 01/12/2026
Doctrine DBAL 4 abandonne `UNSIGNED` et `TINYINT`. Mapping retenu pour le schéma physique :
- Les colonnes `TINYINT UNSIGNED` de l'ERD (positions, places, sièges, note) sont mappées en
  `SMALLINT` signé ; les `INT UNSIGNED` (PK/FK) en `INT` signé ; `platform_setting.id`
  (`TINYINT`) en `INT`.
- Les bornes métier (1–4 places, 2–9 sièges, 0–3 arrêts intermédiaires) restent validées
  applicativement, pas par le type de colonne.
- Les colonnes de statut sont en `VARCHAR(20)` via enums PHP (`enumType`) : `published`,
  `cancelled`, `confirmed`, `paid`, `pending`, `failed`, `refunded`, `passenger`, `driver`,
  `admin`.
- Pas de valeur `DEFAULT` en base : `is_active`, `distance_estimated`, `seats_offered` et les
  paramètres reçoivent leur valeur par défaut côté entité ; le chemin d'écriture est
  exclusivement Doctrine.
- Les index FK à colonne unique redondants avec les index composites (ex. `booking.trip_id`
  vs `idx_booking_trip_status`) sont conservés : ils sortent du mapping Doctrine et
  l'overhead d'écriture est accepté à ce niveau de concurrence.
- Les dates sont normalisées en UTC dans les setters des entités ; `Trip.updatedAt` est
  estampillé par un callback `PreUpdate`.
- `platform_setting` est une ligne unique : l'entité fixe `id = 1` dans un constructeur
  nommé, sans setter d'identifiant.

---

## 7. Hypothèses

- Devise unique : **MAD**.
- Paiement **simulé** : aucun prestataire réel, aucune commission prélevée.
- Les comptes administrateur sont créés par commande/fixture, pas par inscription publique.
- Les villes sont saisies par l'admin avant toute publication de trajet.
- Heures stockées en **UTC**, affichées en `Africa/Casablanca`.
- Un trajet compte au plus **3 arrêts intermédiaires**.
- Les serveurs de démonstration OSRM/Nominatim peuvent être indisponibles : le repli est
  documenté (D-09, D-26).

## 8. Hors périmètre

Trajets récurrents · places numérotées · **annulation partielle** d'une réservation (une
réservation s'annule en entier ; en revanche le **remboursement** peut être partiel, D-28) ·
paiement réel · notifications et emails · commissions plateforme · gestion multi-devises ·
réordonnancement des arrêts par glisser-déposer · clôture manuelle par le passager.

Ces absences sont des choix assumés, pas des oublis.

---

## 9. Réponses aux « Questions à trancher » du sujet

### 1. Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?
**Oui.** Chaque tronçon est compté indépendamment (D-03, D-15). Une réservation
Agadir → Ouarzazate occupe les tronçons 0 et 1 ; une réservation Ouarzazate → Marrakech
n'occupe que le tronçon 2 et ne dépend pas de la première.
*Conséquence :* l'occupation est toujours calculée par tronçon, jamais sur le trajet
entier. C'est ce qui maximise le remplissage : une même place vendue sur trois portions
rapporte la somme des trois portions.

### 2. Comment se calcule le prix d'une portion de trajet ?
Le conducteur saisit un **prix total par place** pour le trajet complet. Le serveur le
répartit sur les tronçons au prorata des distances
(`leg_price_i = total × leg_km_i / total_km`), le dernier tronçon absorbant l'arrondi
(D-14). Le prix d'une portion est la **somme des tronçons couverts** (D-19).
Le prix est ensuite **copié** sur la réservation : une modification ultérieure du tarif ne
change pas un billet vendu.
*Justification :* proportionnel à la distance réellement parcourue, prévisible pour le
passager, et la somme des portions égale toujours le prix total.

### 3. Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?
**Il ne peut pas.** Un trajet n'est modifiable que tant qu'il n'a aucune réservation
(D-10). Dès la première réservation il est immuable ; la seule action possible est
l'annulation du trajet, qui annule toutes les réservations, rembourse les paiements et
libère les places (D-11).
*Justification :* modifier un horaire ou une étape invaliderait des réservations déjà
payées. Annuler et republier est explicite, vérifiable, et ne laisse aucune place à une
modification silencieuse.
*Compromis assumé :* l'immuabilité est stricte — même un retard de 10 minutes impose
d'annuler et de republier — choix fait pour la testabilité dans le temps imparti ;
l'extension serait un seuil de « modification mineure » avec annulation gratuite pour les
passagers.

### 4. Un passager peut-il réserver plusieurs places en une fois ?
**Oui.** Une réservation porte **1 à 4 places** et couvre une plage contiguë de tronçons
(D-17, plafond fixé par D-30) : une famille de 4 remplit un véhicule de 4 places en une
seule réservation. Un groupe plus grand se répartit en plusieurs réservations.
La disponibilité est vérifiée sur **chaque** tronçon de la plage
(`seats ≤ min(places libres)`), pas seulement sur le premier.
Une réservation ne peut pas couvrir deux plages disjointes : ce serait deux réservations.

### 5. Qui note qui, et quand ?
Les **deux participants**, mutuellement : passager → conducteur et conducteur → passager.
Un seul avis par couple `(réservation, auteur)`, garanti par une contrainte d'unicité
(D-24). L'avis n'est possible que si la réservation est confirmée **et** le trajet terminé
(D-21, D-27).
« Terminé » signifie : le conducteur l'a confirmé, **ou** l'heure d'arrivée plus un délai
de grâce est passée.
*Justification :* on ne note pas un trajet qui n'a pas eu lieu, et l'avis ne peut pas
rester bloqué si le conducteur oublie de clôturer.

---

## 10. Journal des modifications

| Date | Entrée |
|---|---|
| 01/12/2026 | Création du journal. D-01 à D-27 arrêtées. |
| 01/12/2026 | D-28 ajoutée : annulation distincte passager / conducteur, remboursement dégressif. |
| 01/12/2026 | D-29 ajoutée : prix suggéré et aperçu OSRM mis en cache ; D-09 et D-19 amendées. |
| 01/12/2026 | D-30 ajoutée : règles de réservation (statuts, 4 places, chevauchement, disponibilité par portion) ; D-17 amendée. |
| 01/12/2026 | D-31 ajoutée : verrou en première instruction et test de concurrence réelle ; D-16 et D-23 amendées. |
| 01/12/2026 | D-32 ajoutée : priorisation du travail et ordre d'abandon des éléments optionnels. |
| 01/12/2026 | Réponse à la question 3 complétée (compromis d'immuabilité stricte). |
| 01/12/2026 | D-28 précisée : bornes de remboursement explicites (`t > 24 h` → 100 %, `2 h < t ≤ 24 h` → 50 %, `t ≤ 2 h` → 0 %). |
| 01/12/2026 | Corrections de cohérence : réponse 4 alignée sur le plafond de 4 places (D-30) ; alias de recherche unifié en `seats_available` (ERD, modèle, D-30). |
| 01/12/2026 | D-33 ajoutée : mapping DBAL 4 des types entiers, statuts en VARCHAR(20), défauts applicatifs, UTC dans les setters. |
