# Journal des décisions — Plateforme de covoiturage régional

> **Fonctionnel uniquement.** Ce fichier contient les décisions qui définissent comment
> la plateforme doit se comporter. Il ne se modifie qu'avec l'accord du responsable :
> toute nouvelle décision s'ajoute à la fin, sans renuméroter (les identifiants
> conservent leurs trous après nettoyage).
> Le modèle est décrit dans [`MODELE.md`](./MODELE.md), le schéma physique dans
> [`ERD.md`](./ERD.md).

---

## 1. Cœur produit

### D-03 — Un trajet est une suite ordonnée d'arrêts
Un trajet est une liste ordonnée de villes ; chaque paire consécutive forme un tronçon.
Une réservation n'occupe que les tronçons contigus de sa portion. Les places sont
comptées **par tronçon** : une même place peut être revendue sur des portions
successives — c'est la valeur du produit.

## 2. Trajets

### D-10 — Un trajet n'est modifiable que sans réservation
Tant qu'un trajet n'a **aucune** réservation, il est modifiable. Dès la première
réservation, il devient immuable : le formulaire disparaît, seule reste l'action
« Annuler le trajet ».

### D-11 — Aucune modification silencieuse
Un conducteur qui doit changer un trajet **annule** (toutes les réservations sont
annulées, les paiements remboursés à 100 %, les places libérées) puis **republie**.

### D-12 — Bande de prix définie par l'administrateur
L'administrateur fixe un couloir de prix au kilomètre (min/max, en MAD). Un trajet dont
le tarif dérivé sort de la bande est **refusé à la publication**. Bornes incluses,
comparaison en centimes entiers, aucune commission. Aucun effet rétroactif : changer la
bande ne modifie pas les trajets existants.

### D-13 — La marge horaire est purement visuelle
Les horaires des arrêts intermédiaires s'affichent `≈ 13:30 (±15 min)` ; départ et
arrivée s'affichent exactement. La marge n'influence **aucune logique** : ni la
recherche, ni la limite de réservation, ni la clôture, ni les annulations.

### D-29 — Prix suggéré et aperçu OSRM
Le serveur **propose** le prix : distance routière OSRM × tarif de référence, arrondi au
MAD. Le formulaire pré-remplit ce prix (contrôlé par la bande). Un endpoint d'aperçu
appelle OSRM une fois pour la chaîne d'arrêts (distance, km par tronçon, géométrie,
prix suggéré), résultat mis en cache ; la création le réutilise. OSRM est appelé à
l'aperçu ou à la création, **jamais** à la réservation ni au rendu d'une page. Si OSRM
échoue : repli haversine × 1,25, trajet marqué `distance_estimated`, publié quand même.

## 3. Réservation et concurrence

### D-15 — Granularité d'une réservation
Une réservation = un compte, **1 à 4 places**, **une plage contiguë** de tronçons.
`Booking` porte `trip_id`, `from_position`, `to_position`, `seats`, `price` (copie du
prix). Pas de table de tronçons matérialisée : l'occupation est calculée à partir des
réservations qui couvrent chaque tronçon.

### D-30 — Règles de réservation
- Statuts : uniquement `confirmed` et `cancelled`. Une réservation naît `confirmed` avec
  un `Payment` `paid` **dans la même transaction** (paiement simulé). Pas de `pending`.
- Un conducteur ne peut pas réserver son propre trajet.
- La réservation ferme à l'heure d'embarquement (`scheduled_at` de l'arrêt
  `from_position`), pas à l'heure de départ du trajet.
- Un passager ne peut pas détenir deux réservations actives qui se chevauchent sur le
  même trajet.
- La recherche affiche les places réellement disponibles pour la portion demandée
  (`seats_available = seats_offered − max(occupation)` sur ses tronçons) ; les trajets
  où ce nombre est inférieur à 1 sont masqués.

### D-31 — Concurrence : verrou en première instruction
Le `SELECT … FOR UPDATE` sur la ligne `trip` est la **première instruction** de la
transaction de réservation ; rien ne doit être chargé via Doctrine avant le verrou.
Le verrou porte sur la ligne du trajet (grossier, assumé). La disponibilité est
vérifiée **par tronçon** dans la transaction : si `occupation(tronçon) + demandées >
seats_offered` sur un seul tronçon → annulation (rollback).

### D-23 — Tests de concurrence
La suite de tests couvre deux niveaux : un **entrelacement simulé** (deux réservations
en course sur le même tronçon, côté service) et une **concurrence réelle** (deux
connexions ou deux processus sur un trajet à une seule place libre, exactement une
réussite). Les bornes de temps (24 h, 2 h) sont testées aux bornes exactes.

## 4. Annulation et remboursement

### D-28 — Deux politiques distinctes
Le remboursement est calculé par **un seul service**, à partir de l'heure
d'embarquement.

**Passager** — remboursement dégressif : `t > 24 h` → 100 % ; `2 h < t ≤ 24 h` → 50 % ;
`t ≤ 2 h` → 0 % (à exactement 24 h : 50 % ; à exactement 2 h : 0 %). L'annulation
libère exactement les tronçons de cette réservation.

**Conducteur** — annulation du trajet : toutes les réservations annulées et remboursées
à 100 %, places libérées. **Admin** : même service, mêmes règles que le conducteur.
`refund_amount` est stocké une fois, jamais recalculé ; un remboursement nul laisse le
statut `paid`.

## 5. Clôture et avis

### D-27 — Clôture hybride
Deux chemins vers « terminé », le premier qui survient : le **conducteur** clique
« Terminer » (propriétaire uniquement, après l'heure de départ) ; sinon le trajet est
automatiquement terminé dès que l'heure d'arrivée + délai de grâce
(`auto_complete_after_minutes`, éditable par l'admin) est passée. Évalué à la lecture,
**aucune tâche planifiée**. Ne s'applique qu'aux trajets non annulés.

### D-24 — Avis mutuels
Passager et conducteur se notent mutuellement (1 à 5, commentaire optionnel). Un seul
avis par couple `(réservation, auteur)` — contrainte d'unicité. Autorisé seulement si
la réservation est confirmée **et** le trajet terminé. Le profil affiche la moyenne et
le nombre d'avis.

## 6. Comptes et back-office

### D-05 — Les villes sont créées uniquement par l'administrateur
Les conducteurs ne peuvent pas créer de ville : des doublons casseraient
silencieusement la recherche.

### D-18 — Deux tables d'identité, un seul firewall
`Admin` n'est pas un client : entité et table séparées, un seul firewall avec un
chaînage des deux fournisseurs, une page de connexion unique. Un administrateur ne
peut pas réserver de trajet.

### D-20 — Back-office EasyAdmin
`NEW` et `EDIT` sont désactivés sur `Trip` et `Booking` ; les actions « Annuler »
appellent les mêmes services de domaine que le parcours client. `City` a un CRUD
complet ; `Review` en suppression seule.

## 7. Priorisation

### D-32 — Ordre d'abandon si le temps manque
Le travail requis (niveaux 1 à 5 du sujet, tests, docs, Docker) passe avant tout.
Ordre d'abandon des éléments optionnels : 1. la marge d'affichage, 2. la bande de
prix, 3. la clôture automatique, 4. la table `Admin` séparée. Chaque abandon a un
repli documenté et ne casse aucun élément requis.

---

## Hypothèses

- Devise unique : **MAD**. Paiement **simulé** : aucun prestataire réel.
- Les comptes administrateur sont créés par fixtures/commande, pas par inscription
  publique.
- Heures stockées en **UTC**, affichées en `Africa/Casablanca`.
- Un trajet compte au plus **3 arrêts intermédiaires**.
- Les serveurs de démonstration OSRM/Nominatim peuvent être indisponibles : le repli
  est documenté et la démonstration ne doit jamais être bloquée par une API gratuite.

## Hors périmètre

Trajets récurrents · places numériques · **annulation partielle** d'une réservation
(le remboursement peut être partiel, pas la réservation) · paiement réel ·
notifications et emails · commissions · multi-devises · réordonnancement des arrêts
par glisser-déposer · clôture manuelle par le passager.

---

## Journal

| Date | Entrée |
|---|---|
| 01/12/2026 | Nettoyage du journal avec accord : seules les décisions de comportement sont conservées ; les détails techniques (mapping des types DBAL 4) sont déplacés dans `ERD.md`. Les identifiants supprimés ne sont pas réattribués. |
