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

La version 0.13.1 enrichit l'import Budget : pagination des transactions par lots de 200, recherche étendue aux tags Budget, affichage de l'indicateur de justificatif (`has_receipt`) et des tags présents sur chaque transaction. Les justificatifs restent dans Budget à ce stade ; Garage indique leur présence sans les copier ni modifier les fichiers sources.


La version 0.13.0 ajoute un véritable panneau d'import manuel des dépenses Budget : sélection multi-comptes, filtres par période et recherche, exclusion des transactions déjà rapprochées, puis ouverture du formulaire de plein prérempli. Le rapprochement conserve l'identifiant Budget et ne crée pas de deuxième dépense bancaire. Les données manquantes (litres, prix au litre et kilométrage) restent à saisir ; aucune conversion automatique hasardeuse n'est faite. Les comptes proposés pour les opérations Garage sont limités aux comptes personnels EUR ouverts.


La version 0.12.0 améliore l'intégration Budget : l'identifiant de connexion utilisé lors de la création du mot de passe d'application est configurable et conservé avec le secret chiffré. Les échanges HTTP disposent d'un journal dédié `garage-budget.log`, avec identifiants de diagnostic, durées, statuts HTTP/OCS et exceptions, sans journaliser les mots de passe, les en-têtes d'authentification ni les données bancaires. Les erreurs affichées distinguent désormais les problèmes de transport, d'authentification, de redirection et de réponse OCS.

La version 0.11.2 corrige l'intégration Budget en autorisant explicitement l'adresse locale uniquement pour la requête HTTP vers l'API Budget. La protection SSRF globale de Nextcloud reste activée.

La version 0.11.1 corrige le routage de l'intégration Budget : les appels OCS sont envoyés à l'instance Nextcloud via `127.0.0.1`, plutôt que via l'URL publique.


La version 0.11.0 ajoute au tableau de bord une vue des prochaines échéances d'entretien calculées depuis les champs « prochaine date » et « prochain kilométrage » du carnet d'entretien. Les échéances proches et dépassées sont mises en évidence ; l'entretien source reste modifiable directement. Aucun rappel artificiel n'est créé.


La version 0.8.0 améliore l'ergonomie, la fiche véhicule, l'affichage des photos et la pertinence de la recherche Wikimedia Commons. Les images externes sont autorisées uniquement depuis le domaine officiel `upload.wikimedia.org` via la politique CSP de la page Garage.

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
