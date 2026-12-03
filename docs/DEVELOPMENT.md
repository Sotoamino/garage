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

## Outils de productivité 0.9.0

- Les registres proposent une recherche textuelle côté interface.
- L'export CSV regroupe les entretiens, pleins, dépenses et rappels du parc ou du véhicule sélectionné. Le fichier est encodé en UTF-8 avec BOM et séparateur point-virgule pour une ouverture simple dans les tableurs français.
- Les mises à jour métier vérifient l'UID propriétaire et l'appartenance du véhicule avant toute écriture. Les champs texte sont limités côté serveur selon les tailles des colonnes DB.
