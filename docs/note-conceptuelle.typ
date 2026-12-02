#set document(title: "Note conceptuelle — Covoiturage régional", author: "Candidat PFE EMC")
#set page(paper: "a4", margin: (x: 1.7cm, y: 1.5cm))
#set text(size: 9.5pt, lang: "fr")
#set par(justify: true, leading: 0.55em)
#show heading: set text(size: 10.5pt)

#align(center)[*Note conceptuelle — Covoiturage régional*]
#align(center)[Challenge PFE EMC — Sujet 3]

= Pourquoi ce sujet

Le covoiturage interurbain est un problème de placement simple à énoncer et difficile à
garantir : une même place peut être vendue plusieurs fois sur des tronçons différents, jamais
deux fois sur le même. J'ai choisi ce sujet parce qu'il permet de montrer, sur un domaine
compréhensible, la différence entre une règle métier écrite et une règle réellement respectée
sous concurrence.

= Compréhension et découpage

Le besoin a été lu en deux phrases : un conducteur publie un trajet avec des étapes, un
passager réserve une portion entre deux étapes. J'ai découpé le travail en cinq niveaux
cumulatifs — modèle, règles, produit, API externes, livraison — puis en petites tâches, chacune
avec un test qui la précède et un commit qui la livre. Les points ambigus ont été tranchés et
consignés au fur et à mesure dans le journal des décisions.

= Choix d'architecture

Symfony 7.4, Doctrine ORM 3 et MySQL 8 forment le socle. Le modèle sépare trajet, étapes,
réservation, paiement simulé et avis. Deux choix structurent le reste : une seule voie de
réservation et une seule voie d'annulation, pour qu'aucun contrôleur ni back-office ne puisse
contourner les règles ; un verrou `SELECT … FOR UPDATE` sur le trajet comme première
instruction de la transaction, avant tout chargement Doctrine. L'argent est stocké en
centiers entiers, les dates en UTC et affichées à l'heure de Casablanca. Les appels OSRM et
Nominatim sont mis en cache et la carte lit la géométrie enregistrée avec le trajet.

= Ordre d'avancement

J'ai commencé par les documents de conception, puis le squelette Docker, les entités et la
migration, les services métier et leurs tests, l'interface, les intégrations cartographiques
et enfin l'installation. Cet ordre met le socle avant la surface : une fois les invariants
écrits et testés, les écrans et le back-office peuvent les appeler sans les réimplémenter.
Chaque phase a été validée avant de passer à la suivante.

= Place de l'IA

L'assistant a servi à explorer le code, rédiger les premières versions, mettre à jour les
trois traductions et rejouer les vérifications. Il n'a pas décidé des règles métier : celles-ci
viennent du sujet et du journal de décisions. Des relectures indépendantes ont corrigé ses
erreurs de mise en page et sa tendance à générer du texte générique. L'historique Git conservé
et les traces jointes montrent ce qui a été demandé, refusé et corrigé.

= Avec une semaine de plus

Je renforcerais le limiteur de géocodage pour qu'il tienne entre plusieurs processus,
j'ajouterais la gestion des véhicules et des utilisateurs dans le back-office, un test de
chevauchement simulé distinct de la course réelle, la mesure de couverture et un test
d'installation sur machine vierge. Je terminerais par un passage accessibilité complet.
