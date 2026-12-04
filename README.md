# Garage — application Nextcloud

Garage est une application personnelle de gestion de véhicules destinée à Nextcloud.

## Environnement cible initial

- Nextcloud Server 35.x (validation initiale visée : 35.0.2)
- PHP 8.3 ou supérieur, selon les versions prises en charge par Nextcloud
- MariaDB via l'abstraction DBAL de Nextcloud
- Backend : PHP / OCP AppFramework
- API : OCS v2
- Frontend : Vue 3 + Vite

Le conteneur Nextcloud n'a pas besoin de Node.js ni de npm : le frontend est compilé depuis un poste de développement.

## État

La version 0.11.1 corrige l'appel à l'API Budget en utilisant l'interface HTTP locale de Nextcloud, sans repasser par le nom de domaine public et le reverse proxy.

La version 0.11.0 affiche automatiquement sur le tableau de bord les prochaines échéances déduites des entretiens enregistrés (date et/ou kilométrage), avec signalement des échéances proches ou dépassées et accès direct à la modification de l'entretien source. Ces échéances sont calculées à l'affichage : aucun rappel n'est créé en doublon dans la base.


La version 0.10.3 indique désormais les références documentaires dont le fichier source n'existe plus dans Nextcloud Files.

La version 0.10.2 renforce les contrôles serveur : champs obligatoires à la création, dates calendaires valides et kilométrage de prochaine révision non négatif lors d'une modification.

La version 0.10.1 corrige le chargement du dossier documentaire et synchronise automatiquement le compteur du véhicule à la hausse lorsqu'un kilométrage plus récent est enregistré sur un plein ou un entretien.

La version 0.10.0 ajoute un dossier documentaire lié à Nextcloud Files (véhicule, entretien, dépense), des justificatifs téléversés dans l'espace personnel et des statistiques avancées (coût au km, distance suivie, évolution annuelle et urgence des échéances). Les fichiers originaux ne sont jamais supprimés lors du retrait d'une référence Garage.

La version 0.9.0 complète les outils métier avec l'édition des entretiens, pleins, dépenses et rappels, la clôture des échéances, la recherche dans les historiques et l'export CSV. La version 0.8.0 améliore l'ergonomie, la fiche véhicule, l'affichage des photos et la pertinence de la recherche Wikimedia Commons. Les images externes sont autorisées uniquement depuis le domaine officiel `upload.wikimedia.org` via la politique CSP de la page Garage.

La version 0.7.0 ajoute la recherche de photos de véhicules sur Wikimedia Commons, avec choix de l'image, conservation de l'auteur, de la licence et de la page source. La version 0.6.0 apporte un espace de gestion automobile pleine largeur : profils de véhicules, carnet d'entretien, carburant, dépenses, échéances et première intégration à l'API REST de Budget pour créer une dépense à partir d'un plein. Les données Garage restent isolées par UID Nextcloud. Budget conserve la synchronisation bancaire ; Garage ne se connecte jamais directement aux banques.

Cette version n'est pas encore certifiée pour la production. Les nouvelles migrations, les requêtes DBAL, l'API Budget et les échanges OCS doivent être testés sur une instance Nextcloud 35 de validation avec sauvegarde vérifiée avant toute installation sur une instance contenant des données importantes.

## Développement frontend

Depuis le dossier de l'application :

    npm install
    npm run build

Le build produit js/garage-main.js, fichier livré avec l'application. Les dépendances npm et les fichiers temporaires ne doivent pas être copiés dans custom_apps.

Pour le développement avec rechargement :

    npm run dev

Le serveur Vite est destiné au développement local uniquement ; la page Nextcloud utilise le bundle compilé.

## Installation sur une instance de test

1. Sauvegarder la base Nextcloud et les fichiers.
2. Copier le dossier de l'application dans custom_apps/garage.
3. Vérifier que le dossier appartient à www-data et que les permissions correspondent à celles des autres applications.
4. Depuis la racine Nextcloud, exécuter :

    sudo -u www-data php occ app:check-code garage
    sudo -u www-data php occ app:enable garage
    sudo -u www-data php occ migrations:status garage

5. Ouvrir la page Garage dans Nextcloud et tester la création, la lecture et l'archivage d'un véhicule avec un compte non administrateur.

Ne pas lancer ces commandes sur une instance de production avant validation sur une instance de test et sauvegarde vérifiée.

## Structure

- appinfo/ : métadonnées et routes
- img/ : icône de navigation Nextcloud
- lib/AppInfo/ : entrée de l'application
- lib/Controller/ : page et API OCS
- lib/Db/ : accès DBAL
- lib/Migration/ : schéma applicatif
- lib/Service/ : logique métier
- src/ : source Vue 3
- js/ : bundle JavaScript livré
- templates/ : template Nextcloud

## Principes de données

- Les données métier sont filtrées par UID Nextcloud.
- Les suppressions de véhicules sont logiques (deleted_at).
- Les montants seront stockés en centimes et les distances en kilomètres.
- Les documents seront conservés dans Nextcloud Files et référencés par file_id.

## Licence

AGPL-3.0-or-later.
