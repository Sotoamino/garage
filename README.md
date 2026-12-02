# Garage

Application personnelle de gestion automobile pour Nextcloud.

## Objectif

Garage centralise les informations des véhicules, leur entretien, les dépenses, les documents et les échéances, directement dans Nextcloud.

## Environnement cible

- Nextcloud 35.0.2
- PHP 8.5
- MariaDB 11.8
- Backend : PHP et API/DBAL Nextcloud
- Frontend : Vue 3 et Vite (build hors du conteneur Nextcloud)
- Documents : Nextcloud Files

## État du projet

Le dépôt démarre avec la phase de fiabilisation du socle technique. Aucune version n'est considérée comme prête pour une installation en production.

## Principes

- Données isolées par utilisateur Nextcloud.
- Montants stockés en centimes.
- Distances exprimées en kilomètres.
- Suppressions logiques pour les données métier.
- Documents conservés dans Nextcloud Files et référencés par leur file ID.
- Migrations explicites et réversibles lorsque cela est possible.
- Pas de modification manuelle des tables natives de Nextcloud.

## Développement

Le frontend sera compilé en dehors du conteneur Nextcloud. Node.js et npm ne sont donc pas requis dans le conteneur applicatif.

Avant toute installation sur une instance réelle, effectuer une sauvegarde de la base de données et des fichiers.

## Licence

À définir.
