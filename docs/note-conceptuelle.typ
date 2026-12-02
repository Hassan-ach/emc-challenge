#set document(
  title: "Note conceptuelle — Covoiturage régional",
  author: "Candidat PFE EMC",
)
#set page(paper: "a4", margin: (x: 1.7cm, y: 1.5cm))
#set text(size: 9.5pt, lang: "fr")
#set par(justify: true, leading: 0.55em)
#show heading: set text(size: 10.5pt)

#align(center)[*Note conceptuelle — Covoiturage régional*]
#align(center)[Challenge PFE EMC — Sujet 3]

= Pourquoi ce sujet

Le covoiturage interurbain se résume vite : une place peut être vendue plusieurs fois sur
des tronçons différents, mais jamais deux fois sur le même. C'est simple à dire et difficile
à garantir. J'ai choisi ce sujet parce qu'il montre, sur un domaine que tout le monde
comprend, l'écart entre une règle métier écrite et une règle réellement respectée quand
deux passagers réservent en même temps.

= Compréhension et découpage

J'ai réduit le besoin à deux phrases : un conducteur publie un trajet avec des étapes, un
passager réserve une portion entre deux d'entre elles. J'ai ensuite découpé le travail en
cinq niveaux cumulatifs (modèle, règles, produit, API externes, livraison), eux-mêmes
divisés en petites tâches. Chaque tâche commence par un test et se termine par un commit.
Chaque ambiguïté du sujet a été tranchée au moment où elle est apparue, puis consignée dans
le journal des décisions (`docs/DECISIONS.md`).

= Choix d'architecture

Le socle est Symfony 7.4, Doctrine ORM 3 et MySQL 8. Le modèle sépare le trajet, ses
étapes, la réservation, le paiement simulé et l'avis. Deux choix structurent le reste :

- *Une seule voie de réservation et une seule d'annulation.* Aucun contrôleur ni écran
  du back-office ne peut contourner les règles, car tous passent par ces deux services.
- *Un verrou `SELECT … FOR UPDATE` sur le trajet*, posé comme première instruction de la
  transaction, avant tout chargement Doctrine. Deux réservations simultanées sont ainsi
  sérialisées et les places restent justes.

L'argent est stocké en centimes entiers. Les dates sont en UTC et affichées à l'heure de
Casablanca. Les réponses d'OSRM et de Nominatim sont mises en cache, et la carte relit la
géométrie enregistrée avec le trajet au lieu de rappeler le service.

= Ordre d'avancement

J'ai commencé par les documents de conception, puis le squelette Docker, les entités et la
migration, les services métier avec leurs tests, l'interface, les intégrations
cartographiques et enfin l'installation. Le principe : poser le socle avant la surface.
Une fois les invariants écrits et testés, les écrans et le back-office se contentent de les
appeler. Chaque phase était validée avant de passer à la suivante.

= Place de l'IA

L'assistant m'a servi à explorer le code, rédiger des premières versions, tenir à jour les
trois traductions et rejouer les vérifications. Il n'a pas décidé des règles métier : elles
viennent du sujet et du journal de décisions. Des relectures indépendantes ont corrigé ses
erreurs de mise en page et son penchant pour le texte générique. L'historique Git et les
traces jointes montrent ce qui lui a été demandé, ce qui a été refusé et ce qui a été corrigé.

= Avec une semaine de plus

Par ordre de priorité :

+ Rendre le limiteur de géocodage valable entre plusieurs processus.
+ Ajouter la gestion des véhicules et des utilisateurs dans le back-office.
+ Séparer un test de chevauchement simulé de la course réelle.
+ Mesurer la couverture de tests et tester l'installation sur une machine vierge.
+ Terminer par un passage complet sur l'accessibilité.
