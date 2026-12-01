# ERD — Schéma physique

> Schéma de référence pour Symfony 7.4 / Doctrine ORM / MySQL 8.
> La justification des choix est dans [`MODELE.md`](./MODELE.md), le journal des décisions
> dans [`DECISIONS.md`](./DECISIONS.md).

---

## 1. Diagramme entité-association

```mermaid
erDiagram
    USER {
        int id PK
        string email UK "unique"
        string password "hash"
        string first_name
        string last_name
        string phone "nullable"
        json roles
        bool is_active
        datetime created_at
    }
    ADMIN {
        int id PK
        string email UK "unique"
        string password "hash"
        string display_name
        json roles
        datetime created_at
    }
    CITY {
        int id PK
        string name UK "unique"
        string region "nullable"
        decimal latitude
        decimal longitude
        datetime created_at
    }
    VEHICLE {
        int id PK
        int owner_id FK
        string brand
        string model
        string plate UK "unique"
        int seats "places totales"
        datetime created_at
    }
    TRIP {
        int id PK
        int driver_id FK
        int vehicle_id FK
        int departure_city_id FK
        int arrival_city_id FK
        datetime departure_at
        datetime arrival_at
        decimal total_km
        decimal price_per_seat
        decimal price_per_km
        int seats_offered
        enum status "published, cancelled"
        datetime completed_at "nullable"
        json route_geometry "nullable"
        bool distance_estimated
        datetime created_at
        datetime updated_at
    }
    TRIP_STOP {
        int id PK
        int trip_id FK
        int position "0..n"
        int city_id FK
        datetime scheduled_at
        decimal leg_to_next_km "nullable"
        decimal leg_to_next_price "nullable"
    }
    BOOKING {
        int id PK
        int trip_id FK
        int passenger_id FK
        int from_position
        int to_position
        int seats "1..4"
        decimal price "snapshot"
        enum status "confirmed, cancelled"
        enum cancelled_by "nullable"
        datetime cancelled_at "nullable"
        datetime created_at
    }
    PAYMENT {
        int id PK
        int booking_id FK
        decimal amount
        decimal refund_amount "nullable"
        enum status "pending, paid, failed, refunded"
        string reference
        datetime paid_at "nullable"
        datetime refunded_at "nullable"
        datetime created_at
    }
    REVIEW {
        int id PK
        int booking_id FK
        int author_id FK
        int target_id FK
        int rating "1..5"
        text comment "nullable"
        datetime created_at
    }
    PLATFORM_SETTING {
        int id PK "toujours 1"
        decimal suggested_price_per_km
        decimal min_price_per_km
        decimal max_price_per_km
        int time_margin_minutes
        int auto_complete_after_minutes
        datetime updated_at
    }

    USER ||--o{ VEHICLE : possede
    USER ||--o{ TRIP : conduit
    USER ||--o{ BOOKING : reserve
    USER ||--o{ REVIEW : redige
    USER ||--o{ REVIEW : recoit
    VEHICLE ||--o{ TRIP : "utilise"
    CITY ||--o{ TRIP : "departs_from"
    CITY ||--o{ TRIP : "arrives_at"
    CITY ||--o{ TRIP_STOP : "situe"
    TRIP ||--|{ TRIP_STOP : "compose_de"
    TRIP ||--o{ BOOKING : "recoit"
    BOOKING ||--o| PAYMENT : "regle"
    BOOKING ||--o{ REVIEW : "permet"
```

## 2. Dictionnaire des données

### `user` — comptes clients

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `email` | VARCHAR(180) | non | UNIQUE | Identifiant de connexion |
| `password` | VARCHAR(255) | non | | Hash bcrypt/argon2 |
| `first_name` | VARCHAR(100) | non | | |
| `last_name` | VARCHAR(100) | non | | |
| `phone` | VARCHAR(30) | oui | | Optionnel |
| `roles` | JSON | non | | Format Symfony (`["ROLE_USER"]`) |
| `is_active` | TINYINT(1) | non | défaut 1 | Suspendu par l'admin |
| `created_at` | DATETIME | non | | UTC |

### `admin` — comptes du personnel

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `email` | VARCHAR(180) | non | UNIQUE | |
| `password` | VARCHAR(255) | non | | |
| `display_name` | VARCHAR(100) | non | | Nom affiché dans le back-office |
| `roles` | JSON | non | | Contient `ROLE_ADMIN` |
| `created_at` | DATETIME | non | | UTC |

> **Contrainte applicative :** aucune collision d'identifiant entre `user` et `admin`.
> Le `chain_provider` retient le premier fournisseur qui correspond ; une collision
> produirait une connexion silencieusement fausse.

### `city` — référentiel géographique

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `name` | VARCHAR(120) | non | UNIQUE | Normalisé (trim, casse) |
| `region` | VARCHAR(120) | oui | | Ex. `Souss-Massa` |
| `latitude` | DECIMAL(9,6) | non | | Renseigné via Nominatim |
| `longitude` | DECIMAL(9,6) | non | | Renseigné via Nominatim |
| `created_at` | DATETIME | non | | |

### `vehicle` — véhicules

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `owner_id` | INT UNSIGNED | non | FK → `user.id` | |
| `brand` | VARCHAR(60) | non | | |
| `model` | VARCHAR(60) | non | | |
| `plate` | VARCHAR(20) | non | UNIQUE | Immatriculation |
| `seats` | TINYINT UNSIGNED | non | 2 ≤ seats ≤ 9 | Places **totales**, conducteur inclus |
| `created_at` | DATETIME | non | | |

### `trip` — trajets publiés

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `driver_id` | INT UNSIGNED | non | FK → `user.id` | Propriétaire du trajet |
| `vehicle_id` | INT UNSIGNED | non | FK → `vehicle.id` | |
| `departure_city_id` | INT UNSIGNED | non | FK → `city.id` | = arrêt `position 0` |
| `arrival_city_id` | INT UNSIGNED | non | FK → `city.id` | = dernier arrêt |
| `departure_at` | DATETIME | non | | UTC, = 1er `scheduled_at` |
| `arrival_at` | DATETIME | non | | UTC, = dernier `scheduled_at` |
| `total_km` | DECIMAL(8,2) | non | > 0 | Distance routière OSRM |
| `price_per_seat` | DECIMAL(10,2) | non | > 0 | Prix **total** d'une place |
| `price_per_km` | DECIMAL(6,3) | non | | Dérivé, contrôlé par la bande |
| `seats_offered` | TINYINT UNSIGNED | non | 1 ≤ seats_offered ≤ vehicle.seats − 1 | Places passagers |
| `status` | VARCHAR(20) | non | `published`, `cancelled` | |
| `completed_at` | DATETIME | oui | | Confirmation explicite du conducteur |
| `route_geometry` | JSON | oui | | Polyligne GeoJSON simplifiée (OSRM) |
| `distance_estimated` | TINYINT(1) | non | défaut 0 | 1 = repli haversine |
| `created_at` | DATETIME | non | | |
| `updated_at` | DATETIME | non | | |

**« Terminé » est dérivé**, jamais stocké comme statut :
`completed_at IS NOT NULL OR now >= arrival_at + auto_complete_after_minutes`,
et `status = 'published'`.

### `trip_stop` — arrêts et tronçons

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `trip_id` | INT UNSIGNED | non | FK → `trip.id` ON DELETE CASCADE | |
| `position` | TINYINT UNSIGNED | non | 0…n | Ordre du trajet |
| `city_id` | INT UNSIGNED | non | FK → `city.id` | |
| `scheduled_at` | DATETIME | non | | UTC, heure d'embarquement à cet arrêt |
| `leg_to_next_km` | DECIMAL(8,2) | oui | | Distance vers l'arrêt suivant ; `NULL` au dernier |
| `leg_to_next_price` | DECIMAL(10,2) | oui | | Prix du tronçon suivant ; `NULL` au dernier |

**Contraintes :**
- `UNIQUE (trip_id, position)` — ordre unique par trajet.
- `INDEX (city_id, scheduled_at)` — sert la recherche par ville et par jour.
- Invariant applicatif : exactement un arrêt par trajet a `leg_to_next_*` à `NULL`,
  et c'est celui de `position` maximale.

### `booking` — réservations

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `trip_id` | INT UNSIGNED | non | FK → `trip.id` | Obligatoire : une position n'a de sens que dans un trajet |
| `passenger_id` | INT UNSIGNED | non | FK → `user.id` | Compte qui réserve |
| `from_position` | TINYINT UNSIGNED | non | | Arrêt d'embarquement |
| `to_position` | TINYINT UNSIGNED | non | > `from_position` | Arrêt de descente |
| `seats` | TINYINT UNSIGNED | non | 1 ≤ seats ≤ 4 | Places réservées, tout ou rien |
| `price` | DECIMAL(10,2) | non | | **Copie**, **par place** : somme des `leg_to_next_price` couverts. Total payé = `price × seats` |
| `status` | VARCHAR(20) | non | `confirmed`, `cancelled` | |
| `cancelled_by` | VARCHAR(20) | oui | `passenger`, `driver`, `admin` | Auteur de l'annulation |
| `cancelled_at` | DATETIME | oui | | |
| `created_at` | DATETIME | non | | |

**Contraintes :**
- `INDEX (trip_id, status)` — sert la vérification de disponibilité.
- `INDEX (passenger_id)` — sert l'espace passager.
- Invariant applicatif : `from_position` et `to_position` existent dans `trip_stop`
  **pour ce `trip_id`**.
- Une réservation est créée `confirmed` avec son `Payment` `paid` **dans la même
  transaction** ; il n'existe pas d'état `pending`.
- La réservation ferme à `scheduled_at` de l'arrêt `from_position`, pas à l'heure de
  départ du trajet.
- Un conducteur ne peut pas réserver son propre trajet.
- Un passager ne peut pas détenir deux réservations `confirmed` qui partagent un tronçon
  sur le même trajet.

### `payment` — paiement simulé

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `booking_id` | INT UNSIGNED | non | FK → `booking.id`, UNIQUE | Un paiement par réservation |
| `amount` | DECIMAL(10,2) | non | | = `booking.price × booking.seats` |
| `refund_amount` | DECIMAL(10,2) | oui | 0 ≤ refund_amount ≤ amount | Montant remboursé (total ou partiel) |
| `status` | VARCHAR(20) | non | `pending`, `paid`, `failed`, `refunded` | `refunded` couvre aussi les remboursements partiels |
| `reference` | VARCHAR(64) | non | | Référence du faux prestataire |
| `paid_at` | DATETIME | oui | | |
| `refunded_at` | DATETIME | oui | | |
| `created_at` | DATETIME | non | | |

**Contraintes :** le `Payment` est créé `paid` dans la même transaction que la réservation
(D-30). `pending` et `failed` restent dans l'énumération pour un futur prestataire réel,
mais ne sont pas produits par le flux actuel.

### `review` — avis

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | INT UNSIGNED AI | non | PK | |
| `booking_id` | INT UNSIGNED | non | FK → `booking.id` | |
| `author_id` | INT UNSIGNED | non | FK → `user.id` | Auteur de l'avis |
| `target_id` | INT UNSIGNED | non | FK → `user.id` | Destinataire |
| `rating` | TINYINT UNSIGNED | non | 1 ≤ rating ≤ 5 | |
| `comment` | TEXT | oui | | |
| `created_at` | DATETIME | non | | |

**Contraintes :**
- `UNIQUE (booking_id, author_id)` — un avis par réservation et par auteur.
- `INDEX (target_id)` — moyenne des notes sur un profil.
- Invariant applicatif : autorisé seulement si la réservation est `confirmed` **et** le
  trajet terminé ; `target_id` = l'autre participant de la réservation.

### `platform_setting` — paramètres (ligne unique)

| Colonne | Type | Null | Contrainte | Description |
|---|---|---|---|---|
| `id` | TINYINT | non | PK, toujours `1` | Ligne unique |
| `suggested_price_per_km` | DECIMAL(6,3) | non | > 0 | Tarif de référence du prix suggéré ; défaut = milieu de la bande |
| `min_price_per_km` | DECIMAL(6,3) | non | > 0 | Borne basse de la bande |
| `max_price_per_km` | DECIMAL(6,3) | non | > min | Borne haute de la bande |
| `time_margin_minutes` | SMALLINT UNSIGNED | non | défaut 15 | Marge d'**affichage** uniquement |
| `auto_complete_after_minutes` | SMALLINT UNSIGNED | non | défaut 120 | Délai de clôture automatique |
| `updated_at` | DATETIME | non | | |

## 3. Synthèse des index

| Table | Index | Rôle |
|---|---|---|
| `user` | `UNIQUE (email)` | Connexion |
| `admin` | `UNIQUE (email)` | Connexion back-office |
| `city` | `UNIQUE (name)` | Pas de doublon de ville |
| `vehicle` | `UNIQUE (plate)` | Pas de doublon de véhicule |
| `trip` | `INDEX (status, departure_at)` | Liste des trajets à venir |
| `trip` | `INDEX (driver_id)` | Espace conducteur |
| `trip_stop` | `UNIQUE (trip_id, position)` | Ordre unique + intégrité des positions |
| `trip_stop` | `INDEX (city_id, scheduled_at)` | Recherche par ville et par jour |
| `booking` | `INDEX (trip_id, status)` | Vérification de disponibilité |
| `booking` | `INDEX (passenger_id)` | Espace passager |
| `payment` | `UNIQUE (booking_id)` | Un paiement par réservation |
| `review` | `UNIQUE (booking_id, author_id)` | Un avis par auteur et par réservation |
| `review` | `INDEX (target_id)` | Moyenne des notes |

## 4. Où chaque invariant est appliqué

| Invariant | Base de données | Application |
|---|---|---|
| Unicité de l'ordre des arrêts | `UNIQUE (trip_id, position)` | — |
| Positions d'une réservation valides | — | Le service vérifie l'appartenance au trajet |
| Aucune surréservation | — | Transaction + verrou sur la ligne `trip` |
| Un seul arrêt terminal | — | Validation à la création |
| Somme des tronçons = prix total | — | Distribution + test unitaire |
| Un avis par auteur et par réservation | `UNIQUE (booking_id, author_id)` | — |
| Un paiement par réservation | `UNIQUE (booking_id)` | — |
| Trajet immuable dès la première réservation | — | Garde dans le service de mise à jour |
| Places par réservation entre 1 et 4 | `CHECK` (ou validation) | Formulaire + service |
| Un conducteur ne réserve pas son trajet | — | Garde dans le service de réservation |
| Pas deux réservations actives chevauchantes | — | Vérification dans la transaction |
| Réservation créée avec un paiement payé | — | Même transaction |
| Remboursement calculé par palier | — | Service unique + un test par borne |

## 5. Requêtes clés

### Recherche d'un trajet (sens garanti + places disponibles pour la portion)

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

`seats_available = seats_offered − max(occupation)` sur les tronçons de la portion : c'est
le nombre de places réellement réservables. Les trajets où ce nombre est inférieur à 1
sont masqués.

### Vérification de disponibilité (dans la transaction)

```sql
BEGIN;

-- 1. PREMIÈRE instruction de la transaction, aucune lecture Doctrine avant :
--    point de sérialisation ; deux réservations du même trajet s'exécutent l'une après l'autre
SELECT id FROM trip WHERE id = :trip FOR UPDATE;

-- 2. Réservations chevauchant la plage demandée
SELECT from_position, to_position, seats
FROM booking
WHERE trip_id = :trip
  AND status = 'confirmed'
  AND from_position < :to_position
  AND to_position   > :from_position;

-- 3. En PHP : pour chaque tronçon t de [from_position, to_position),
--    occupation(t) = somme des seats des lignes couvrant t
--    si occupation(t) + :seats > trip.seats_offered → ROLLBACK

INSERT INTO booking (...) VALUES (...);
-- 4. Payment créé « paid » dans la même transaction (D-30)
COMMIT;
```

**Règle (D-31) :** le verrou est la **première instruction** de la transaction. En InnoDB /
REPEATABLE READ, le snapshot de lecture est pris à la première lecture cohérente ; toute
lecture antérieure fige un état périmé et fausse la vérification. **Rien ne doit être chargé
via Doctrine avant le verrou** dans la transaction de réservation.

### Tronçons couverts par une réservation

```
positions couvertes = [from_position, to_position)
prix de la portion  = SUM(leg_to_next_price) sur ces positions
```

## 6. Notes Doctrine

- **Attributs PHP uniquement** (Doctrine ORM 3) — pas d'annotations.
- **Mapping des types avec DBAL 4** (décision migrée depuis le journal) : `TINYINT
  UNSIGNED` → `SMALLINT` signé, `INT UNSIGNED` → `INT` signé, `platform_setting.id`
  (`TINYINT`) → `INT`. Les bornes métier (1–4 places, 2–9 sièges, 0–3 arrêts) restent
  validées applicativement. Pas de `DEFAULT` en base : les entités fournissent les
  valeurs ; le chemin d'écriture est exclusivement Doctrine.
- **Statuts en `VARCHAR(20)` via enums PHP** (`enumType`) : `published`, `cancelled`,
  `confirmed`, `paid`, `pending`, `failed`, `refunded`, `passenger`, `driver`, `admin`.
- `platform_setting` est une ligne unique : `id = 1` fixé par un constructeur nommé de
  l'entité, sans setter d'identifiant.
- Les dates sont normalisées en **UTC dans les setters** des entités ;
  `Trip.updatedAt` est estampillé par un callback `PreUpdate`.
- Les index FK à colonne unique redondants avec les index composites (ex.
  `booking.trip_id` vs `idx_booking_trip_status`) sont conservés : overhead d'écriture
  accepté à ce niveau de concurrence.
- `enum` mappé en `string` + constante de classe (ou `BackedEnum` + `enumType`).
- `json` mappé en `Types::JSON` (`route_geometry`, `roles`).
- `UNIQUE (trip_id, position)` via `#[UniqueConstraint]` sur l'entité `TripStop`.
- Montants en `DECIMAL` (`Types::DECIMAL`, `precision`/`scale`) ; comparaisons de la bande
  de prix converties en **centimes entiers** dans le service pour éviter les flottants.
- `Booking.cancelled_by` et `Booking.status` : `BackedEnum` + `enumType`, ou constantes de
  classe mappées en `string`.
- `Payment.refund_amount` : `DECIMAL(10,2)` nullable ; `0.00` signifie « annulé sans
  remboursement » (le statut reste `paid`).
- Tous les `DATETIME` stockés en **UTC**, affichés en `Africa/Casablanca`.
