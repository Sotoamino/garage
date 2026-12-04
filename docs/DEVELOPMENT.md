# Notes de développement

## Contrat API OCS

Base : /ocs/v2.php/apps/garage/api/v1

| Méthode | Route | Description |
|---|---|---|
| GET | /vehicles | Liste les véhicules actifs de l'utilisateur connecté |
| POST | /vehicles | Crée un véhicule (name, registration?, year?) |
| GET | /vehicles/{id} | Lit un véhicule appartenant à l'utilisateur |
| PUT | /vehicles/{id} | Met à jour les champs du véhicule |
| DELETE | /vehicles/{id} | Archive logiquement le véhicule |

Les appels navigateur doivent envoyer OCS-APIRequest: true et demander le format JSON (?format=json).

## Migration

La migration initiale crée uniquement garage_vehicles. Elle ne modifie aucune table native de Nextcloud. La migration doit être exécutée par Nextcloud ; ne pas créer la table manuellement.

## Limites connues de 0.3.0

- Pas encore de tests automatisés exécutés dans une instance Nextcloud.
- Pas de workflow CI.
- Pas de gestion des catégories, types ou photos de véhicules.
- Pas encore de pagination ni de recherche.
- L'interface est volontairement réduite au CRUD initial.

## Disponibilité des documents 0.10.3

- La liste des documents vérifie la présence du fichier par son identifiant dans l'espace Files de l'utilisateur.
- L'interface distingue un fichier disponible d'une référence dont le fichier a été supprimé ou déplacé hors de l'espace utilisateur.

## Validation métier 0.10.2

- Les champs obligatoires sont vérifiés côté serveur lors des créations comme des modifications.
- Les dates de plein, d'entretien, de dépense et d'échéance doivent être des dates calendaires valides au format `AAAA-MM-JJ`.
- Les montants et kilométrages ne peuvent pas être négatifs, y compris le kilométrage de prochaine révision lors d'une modification.

## Correctifs 0.10.1

- Le chargement principal récupère également les références documentaires avant de les affecter à l'interface.
- Lorsqu'un plein ou un entretien est créé ou modifié avec un kilométrage supérieur au compteur actuel, Garage met à jour le compteur du véhicule. L'enregistrement d'une opération historique ne peut jamais faire reculer le compteur.

## Documents et statistiques 0.10.0

- Les documents sont copiés dans le dossier personnel `Garage/vehicule-ID` de Nextcloud Files et indexés dans `garage_documents`.
- Formats acceptés : PDF, JPEG, PNG, WebP, HEIC, texte et formats bureautiques courants, limite de 15 Mo par fichier.
- Le rattachement peut viser le véhicule, un entretien ou une dépense. Supprimer une référence dans Garage ne supprime pas le fichier Nextcloud.
- Les statistiques calculent le coût d'exploitation au kilomètre sur la distance entre le premier kilométrage disponible et le compteur actuel saisi sur la fiche véhicule. Le prix d'achat n'est pas inclus.
- L'urgence des rappels est calculée à partir du compteur actuel (seuil proche : 1 000 km) et de la date (seuil proche : 30 jours). Le statut métier du rappel n'est pas modifié automatiquement.

## Outils de productivité 0.9.0

- Les registres proposent une recherche textuelle côté interface.
- L'export CSV regroupe les entretiens, pleins, dépenses et rappels du parc ou du véhicule sélectionné. Le fichier est encodé en UTF-8 avec BOM et séparateur point-virgule pour une ouverture simple dans les tableurs français.
- Les mises à jour métier vérifient l'UID propriétaire et l'appartenance du véhicule avant toute écriture. Les champs texte sont limités côté serveur selon les tailles des colonnes DB.
