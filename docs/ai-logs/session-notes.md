# Notes de séance

## Mise en place du thème

Une branche dédiée a été créée, puis le thème Vantage a été appliqué à toute l'application
en conservant les classes existantes : couleurs et polices en tokens, surfaces sombres, un
seul signal vert lime, nuage de points animé du corridor Agadir → Ouarzazate → Marrakech dans
le hero, pause sur demande et image fixe si l'utilisateur préfère moins de mouvement.

Le premier rendu présentait plusieurs défauts : bouton illisible, visuel trop petit,
débordement sur téléphone, texte recouvert par le canvas et copie trop dense. Ils ont été
corrigés, puis deux relectures indépendantes ont demandé des ajustements de composition et
de formulation. Les mots de passe de démonstration visibles ont été conservés sur instruction
explicite du propriétaire.

Résultat : contrôles visuels et statiques sans erreur, suite de tests verte.

## Validation du projet

La branche a été fusionnée dans `main` sans écraser l'historique, puis les exigences des
cinq niveaux ont été relues dans le dossier du sujet. Trois vérifications indépendantes ont
couvert le modèle et les règles, le produit et les API externes, puis la documentation et la
méthode.

Points forts : occupation par segment, verrou sur le trajet avant toute lecture, course réelle
entre deux processus pour une seule place, annulation passager/conducteur, avis après trajet,
recherche et réservation, Nominatim et OSRM, carte lue depuis la géométrie stockée, cinq
questions de conception tranchées, historique Git complet et aucun secret.

Points restants : limiteur global pour Nominatim, CRUD partiel du back-office, test de
chevauchement simulé distinct, mesure de couverture.

La livraison a été corrigée : script de démarrage en une commande, guide d'installation
complet, README réécrit autour du besoin, captures ajoutées. Les vérifications ont été
rejouées (tests, analyse statique, syntaxe des templates, démarrage de l'application) puis
les commits ont été poussés sur le dépôt public.
