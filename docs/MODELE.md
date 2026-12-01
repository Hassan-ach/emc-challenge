# Modèle de données — Plateforme de covoiturage régional

> Document de conception. Le schéma physique complet (colonnes, types, index) est dans
> [`ERD.md`](./ERD.md) ; le journal des décisions est dans [`DECISIONS.md`](./DECISIONS.md).

---

## 1. Le besoin, en une phrase

Une plateforme où un conducteur publie un trajet interurbain avec des étapes, et où un
passager réserve **une portion** de ce trajet — sans jamais de surréservation, même quand
plusieurs personnes réservent en même temps.

## 2. Le principe central : un trajet est une suite ordonnée d'arrêts

C'est le point qui structure tout le modèle. Un trajet n'est pas un simple couple
« départ → arrivée » : c'est une **liste ordonnée de villes**, et chaque paire d'arrêts
consécutifs forme un **tronçon** (leg).

```
Agadir ──(80 km)── Taroudant ──(120 km)── Ouarzazate ──(200 km)── Marrakech
   pos 0              pos 1                   pos 2                  pos 3
```

- `TripStop.position` porte l'ordre (0…n).
- Chaque arrêt porte les données du tronçon **vers le suivant** :
  `leg_to_next_km`, `leg_to_next_price`. Le dernier arrêt a ces deux champs à `NULL`.
- Une réservation couvre **une plage contiguë** de tronçons :
  de `from_position` à `to_position` exclu.

### Pourquoi c'est nécessaire

Une même place physique peut être vendue plusieurs fois sur des portions différentes.
C'est la valeur du produit :

| Réservation | Portion | Tronçons | Places | Prix / place |
|---|---|---|---|---|
| A | Agadir → Marrakech | 0, 1, 2 | 2 | 200 MAD |
| B | Taroudant → Ouarzazate | 1 | 2 | 60 MAD |
| C | Ouarzazate → Marrakech | 2 | 2 | 100 MAD |

Occupation par tronçon : **T0 = 2**, **T1 = 4**, **T2 = 4** — le véhicule est plein sur
T1 et T2. Mais la même place physique a été vendue trois fois : elle rapporte
200 + 60 + 100 = **360 MAD** au lieu de 200 si elle n'était vendue qu'une fois.

Une réservation D de 3 places sur T1 serait refusée (2 + 2 + 3 = 7 > 4).
C'est exactement la règle du niveau 2, et elle découle du modèle, pas d'un cas particulier.

## 3. Diagramme

```mermaid
erDiagram
    USER ||--o{ VEHICLE : possede
    USER ||--o{ TRIP : conduit
    USER ||--o{ BOOKING : reserve
    USER ||--o{ REVIEW : redige
    VEHICLE ||--o{ TRIP : utilise
    CITY ||--o{ TRIP : "depart / arrivee"
    CITY ||--o{ TRIP_STOP : situe
    TRIP ||--|{ TRIP_STOP : "compose de"
    TRIP ||--o{ BOOKING : recoit
    BOOKING ||--o| PAYMENT : regle
    BOOKING ||--o{ REVIEW : permet

    USER {
        int id PK
        string email UK
        bool is_active
    }
    ADMIN {
        int id PK
        string email UK
    }
    CITY {
        int id PK
        string name UK
        decimal latitude
        decimal longitude
    }
    VEHICLE {
        int id PK
        int owner_id FK
        string plate UK
        int seats
    }
    TRIP {
        int id PK
        int driver_id FK
        int vehicle_id FK
        datetime departure_at
        datetime arrival_at
        decimal total_km
        decimal price_per_seat
        int seats_offered
        enum status "published, cancelled"
        datetime completed_at
    }
    TRIP_STOP {
        int id PK
        int trip_id FK
        int position
        int city_id FK
        datetime scheduled_at
        decimal leg_to_next_km
        decimal leg_to_next_price
    }
    BOOKING {
        int id PK
        int trip_id FK
        int passenger_id FK
        int from_position
        int to_position
        int seats "1..4"
        decimal price
        enum status "confirmed, cancelled"
        enum cancelled_by "nullable"
    }
    PAYMENT {
        int id PK
        int booking_id FK
        decimal amount
        decimal refund_amount "nullable"
        enum status "pending, paid, failed, refunded"
    }
    REVIEW {
        int id PK
        int booking_id FK
        int author_id FK
        int target_id FK
        int rating
    }
    PLATFORM_SETTING {
        int id PK
        decimal suggested_price_per_km
        decimal min_price_per_km
        decimal max_price_per_km
        int time_margin_minutes
        int auto_complete_after_minutes
    }
```

## 4. Les entités et leur responsabilité

| Entité | Responsabilité | Points notables |
|---|---|---|
| `User` | Compte client. Un même compte peut conduire et réserver. | « Conducteur » n'est pas un type de compte : c'est le fait de posséder un `Trip`. |
| `Admin` | Compte du personnel (back-office). | Table séparée : le staff n'a pas le cycle de vie d'un client et ne peut pas réserver. |
| `City` | Référentiel des villes, avec coordonnées. | Créé **uniquement par l'admin** : sinon les doublons (« Marrakech » / « marrakech ») cassent la recherche. |
| `Vehicle` | Véhicule d'un conducteur. | `seats` = places **totales** du véhicule ; le conducteur n'est pas un passager. |
| `Trip` | Un trajet publié. | Porte le prix, la capacité, l'état, et la géométrie de l'itinéraire. |
| `TripStop` | Un arrêt du trajet. | Porte l'ordre **et** les données du tronçon vers l'arrêt suivant. |
| `Booking` | Une réservation de 1 à 4 places sur une plage de tronçons. | `trip_id` obligatoire ; naît `confirmed` et payée dans la même transaction (D-30). |
| `Payment` | Paiement simulé d'une réservation. | Sépare le cycle de paiement du cycle de réservation ; `refund_amount` porte les remboursements partiels (D-28). |
| `Review` | Avis d'un participant sur l'autre. | Une seule par réservation et par auteur. |
| `PlatformSetting` | Paramètres plateforme (ligne unique). | Prix suggéré, bande de prix, marge d'affichage, délai de clôture automatique. |

## 5. Les invariants du modèle

Ce sont les propriétés que le modèle doit garantir. Elles sont testées (voir `DECISIONS.md`, D-23 et D-31).

1. **Aucune surréservation.** Sur tout tronçon `t`, la somme des places des réservations
   confirmées couvrant `t` est inférieure ou égale à `Trip.seats_offered`.
2. **Une réservation couvre une plage contiguë.** `from_position < to_position`, et les
   deux positions appartiennent au trajet.
3. **Un seul arrêt terminal.** Exactement un `TripStop` par trajet a
   `leg_to_next_km` et `leg_to_next_price` à `NULL` : celui de `position` maximale.
4. **Les prix des tronçons somment au prix total.** La somme des `leg_to_next_price` égale
   `Trip.price_per_seat` ; le dernier tronçon absorbe l'arrondi.
5. **Les horaires sont cohérents.** `TripStop.scheduled_at` est croissant avec `position` ;
   le premier égale le départ déclaré, le dernier l'arrivée déclarée.
6. **Le prix d'une réservation est figé.** `Booking.price` est une copie, jamais un calcul
   à la lecture.
7. **Un trajet avec réservation est immuable.** Aucune modification d'arrêt, d'horaire ou
   de prix à partir de la première réservation.
8. **L'annulation libère exactement les tronçons de la réservation.** Les autres
   réservations du trajet ne bougent pas (D-28).
9. **Une seule réservation active par portion et par passager.** Deux réservations
   actives d'un même passager ne peuvent pas partager un tronçon (D-30).
10. **Une réservation naît confirmée et payée.** Statut `confirmed` et `Payment` `paid`
    créés dans la même transaction (D-30).

## 6. Choix structurants et justifications

### 6.1 Ensemble ordonné, pas liste chaînée

L'ordre est porté par une colonne `position`, pas par un pointeur `next_stop_id`.

- La recherche « un trajet qui passe par A avant B » devient `from.position < to.position` ;
  avec un pointeur il faudrait un CTE récursif ou une traversée en PHP.
- Doctrine peut trier sur `position` ; une liste chaînée ne s'ordonne pas en SQL.
- Un pointeur autorise les cycles (arrêt 3 → arrêt 1) et fait boucler l'application.

L'intention d'origine — « chaque arrêt connaît le coût du tronçon suivant » — est conservée
via les colonnes `leg_to_next_*`. On garde la sémantique, on supprime le pointeur.

### 6.2 Occupation dérivée, pas table de tronçons matérialisée

`Booking` stocke `from_position`, `to_position` et `seats`. L'occupation d'un tronçon est
**calculée** : somme des places des réservations dont la plage couvre ce tronçon.

- Une seule source de vérité : pas de compteur à maintenir, donc pas de dérive.
- La vérification de disponibilité tient en une requête (réservations chevauchantes) puis
  une somme par tronçon en PHP — volume négligeable.

### 6.3 Horodatage absolu par arrêt

Chaque `TripStop` porte un `DATETIME` absolu, pas une durée relative au départ.

- La recherche « embarque à B le 5 décembre » reste un intervalle indexé.
- Un trajet de nuit (départ 22 h, arrivée 2 h) traverse minuit sans ambiguïté : chaque
  arrêt porte sa propre date.

Le conducteur ne saisit que le départ et l'arrivée ; le serveur interpole les arrêts
intermédiaires par la distance, et **force le dernier arrêt sur l'arrivée déclarée**.

### 6.4 Principe de copie figée (snapshot)

Trois valeurs sont copiées au moment de la création et ne suivent plus les référentiels :

| Valeur copiée | Copiée depuis | Pourquoi |
|---|---|---|
| `Booking.price` | `Trip.price_per_seat` | Le prix payé ne change pas si le conducteur modifie le tarif |
| `Trip.seats_offered` | `Vehicle.seats` | Modifier le véhicule ne réécrit pas les trajets passés |
| `TripStop.leg_to_next_price` | Prix total / distances | Le découpage par tronçon est stable et testable |

C'est ce qui rend l'historique et les remboursements prévisibles.

### 6.5 Deux identités, une seule authentification

`User` et `Admin` sont deux tables, mais **un seul firewall** avec un `chain_provider`.
Le personnel a un cycle de vie distinct (pas de réservation possible), sans payer le coût
de deux firewalls et de leurs sessions séparées.

### 6.6 État « terminé » dérivé

Un trajet est terminé si le conducteur l'a confirmé (`completed_at`), **ou** si l'heure
d'arrivée plus un délai de grâce est passée. C'est une propriété calculée à la lecture :
pas de tâche planifiée, et les avis ne restent jamais bloqués si le conducteur oublie.

### 6.7 Annulation et remboursement

Deux politiques distinctes (D-28), calculées à partir de l'heure d'embarquement
(`scheduled_at` de l'arrêt `from_position`) :

| Annulation | Remboursement |
|---|---|
| Passager, plus de 24 h avant | 100 % |
| Passager, entre 24 h et 2 h avant | 50 % |
| Passager, moins de 2 h avant | 0 % |
| Conducteur annulant son trajet | 100 % (D-11) |
| Admin | même service, mêmes règles que le conducteur |

Le calcul vit dans **un seul service**. Le montant est stocké (`Payment.refund_amount`),
jamais recalculé après coup. Annuler libère **exactement** les tronçons de la
réservation : les autres réservations du trajet restent intactes.

### 6.8 Prix suggéré et aperçu avant publication

Le sujet demande de proposer au conducteur un prix fondé sur la distance routière réelle
(D-29). Comme ce prix et l'aperçu de carte sont nécessaires **avant** la soumission, un
endpoint d'aperçu appelle OSRM une fois pour la chaîne d'arrêts et renvoie distance, km
par tronçon, géométrie et prix suggéré. Le résultat est mis en cache (clé = liste ordonnée
des villes) et la création le réutilise.

OSRM reste donc appelé **au plus une fois par création de trajet**, jamais à la réservation
ni au rendu d'une page.

## 7. Dénormalisations assumées

| Champ | Source de vérité | Raison |
|---|---|---|
| `Trip.departure_city_id` / `arrival_city_id` | premier / dernier `TripStop` | Affichage et validation du formulaire sans jointure |
| `Trip.departure_at` / `arrival_at` | `TripStop.scheduled_at` extrêmes | Tri et filtre « trajets à venir » sur un index |
| `Trip.price_per_km` | `price_per_seat / total_km` | Affichage et contrôle de la bande de prix |

Ces champs sont écrits une fois à la création et **jamais recalculés après** : la
dénormalisation ne peut donc pas dériver.

## 8. Recherche d'un trajet

Le passager fournit une ville de départ, une ville d'arrivée et une date. Le trajet
correspond si les deux villes sont des arrêts **du même trajet**, dans le bon ordre, si le
départ est dans la journée demandée, et s'il reste **au moins une place sur la portion
demandée**.

Les places disponibles pour la portion valent
`seats_available = seats_offered − max(occupation)` sur ses tronçons : c'est ce que le
passager peut réellement réserver, pas la capacité du véhicule. Les trajets dont ce nombre
est inférieur à 1 sont masqués.

```sql
WITH portions AS (
  SELECT s_from.trip_id, s_from.position AS from_pos, s_to.position AS to_pos
  FROM trip_stop s_from
  JOIN trip_stop s_to ON s_to.trip_id = s_from.trip_id
  WHERE s_from.city_id = :from
    AND s_to.city_id   = :to
    AND s_from.position < s_to.position
    AND s_from.scheduled_at >= :day_start
    AND s_from.scheduled_at <  :day_end
    AND s_from.scheduled_at >  NOW()
),
occupation AS (
  SELECT p.trip_id, p.from_pos, p.to_pos,
         COALESCE(SUM(b.seats), 0) AS used
  FROM portions p
  JOIN trip_stop leg ON leg.trip_id = p.trip_id
                    AND leg.position >= p.from_pos
                    AND leg.position <  p.to_pos
  LEFT JOIN booking b
         ON b.trip_id = p.trip_id
        AND b.status = 'confirmed'
        AND b.from_position <= leg.position
        AND b.to_position   >  leg.position
  GROUP BY p.trip_id, p.from_pos, p.to_pos, leg.position
)
SELECT t.*, o.from_pos, o.to_pos,
       t.seats_offered - MAX(o.used) AS seats_available
FROM occupation o
JOIN trip t ON t.id = o.trip_id
WHERE t.status = 'published'
GROUP BY t.id, o.from_pos, o.to_pos
HAVING seats_available >= 1
ORDER BY t.departure_at;
```

Le sens est garanti par `s_from.position < s_to.position` : une recherche
Marrakech → Agadir ne peut pas remonter le trajet inverse.

## 9. Hors périmètre du modèle

Trajets récurrents · places numérotées · annulation partielle d'une réservation (une
réservation s'annule **en entier** ; en revanche le **remboursement** peut être partiel,
D-28) · paiement réel · notifications · commissions plateforme · gestion de plusieurs
devises.

Ces absences sont des choix documentés, pas des oublis : voir `DECISIONS.md`.
Les éléments facultatifs et leur ordre d'abandon sont listés dans `DECISIONS.md` (D-32).
