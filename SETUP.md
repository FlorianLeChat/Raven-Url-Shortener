# In French

## Installation

> [!WARNING]
> L'installation **sans** Docker nécessite d'avoir une base de données [compatible avec Doctrine](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/introduction.html#introduction) pour le fonctionnement de l'API. Vous devez également être en possession d'un serveur SMTP pour l'envoi des courriels relatifs aux signalements utilisateurs. Enfin, l'API traite un grand volume de données et utilise [Valkey](https://valkey.io/download/) comme solution de mise en cache pour enregistrer temporairement les données les plus fréquemment consultées.

### Développement local

#### Côté client (dossier `client/`)

- Installer [Node.js LTS](https://nodejs.org/) (24 ou plus) ;
- Installer les dépendances du projet avec la commande `npm install` ;
- Démarrer le serveur local Vite avec la commande `npm run dev`.

#### Côté serveur (dossier `server/`)

- Installer [PHP LTS](https://www.php.net/downloads.php) (>8.4 ou plus) ;
- Installer [Symfony CLI](https://symfony.com/download) ;
- Installer les extensions PHP additionnelles suivantes : `zip`, `pdo_pgsql`, `redis`, `opcache`, `intl`, `xdebug`, `bcmath`, `excimer` ;
- Installer les dépendances du projet avec la commande `composer install` ;
- Modifier le [fichier `.env`](server/.env) pour renseigner les valeurs obligatoires ;
- *(Facultatif)* Exécuter la commande `php bin/console doctrine:database:create --no-interaction --if-not-exists` pour créer la base de données ;
- Exécuter la commande `php doctrine:schema:update --force` pour créer les tables dans la base de données ;
- Démarrer le serveur local Symfony avec la commande `symfony server:start` ;
- *(Facultatif)* Exécuter les commandes :
  - `php bin/console messenger:consume scheduler_raven` pour la [suppression automatique des liens raccourcis expirés](server/src/Infrastructure/Console/Command/OutdatedShortcutCleanup.php), la [collecte périodique des signalements utilisateurs](server/src/Infrastructure/Console/Command/UserReportSummary.php), la [rotation des clés API expirées](server/src/Infrastructure/Console/Command/LinkApiKeysRotation.php), la [purge des signalements examinés](server/src/Infrastructure/Console/Command/ReportCleanup.php), la [suppression des messages en échec](server/src/Infrastructure/Console/Command/FailedMessageCleanup.php) et l'[envoi des événements d'expiration des liens](server/src/Infrastructure/Console/Command/LinkExpirationNotice.php), ainsi que la [vérification quotidienne des liens avec Google Safe Browsing](server/src/Infrastructure/Console/Command/LinkThreatScan.php) si elle est activée (ce processus doit rester actif en permanence) ;
  - `php bin/console messenger:consume async --sleep=0`, dans un ou plusieurs processus, pour la [livraison des événements des liens](server/src/Infrastructure/Messaging/LinkEventDeliveryHandler.php) (crochets Web, MQTT) et des [courriels d'examen des signalements](server/src/Infrastructure/Mailer/ReportReviewMailer.php) que l'API met en file d'attente.

> [!TIP]
> Pour tester le projet, vous pouvez utiliser [Docker](https://www.docker.com/). Une fois installé, il suffit de lancer l'image Docker de développement à l'aide de la commande `docker compose -f compose.development.yml up --detach --build`. L'API devrait être accessible à l'adresse suivante : http://localhost:8000/. 🐳

### Déploiement en production

#### Côté client (dossier `client/`)

- Installer [Node.js LTS](https://nodejs.org/) (24 ou plus) ;
- Installer les dépendances du projet avec la commande `npm install` ;
- Compiler les fichiers statiques du site Internet avec la commande `npm run build` ;
- Utiliser un serveur Web pour servir les fichiers statiques générés à l'étape précédente.

#### Côté serveur (dossier `server/`)

- Installer [PHP LTS](https://www.php.net/downloads.php) (>8.4 ou plus) ;
- Installer les extensions PHP additionnelles suivantes : `zip`, `pdo_pgsql`, `redis`, `opcache`, `intl`, `bcmath`, `excimer` ;
- Installer les dépendances du projet avec la commande `composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --no-scripts` ;
- Modifier le [fichier `.env`](server/.env) pour renseigner les valeurs obligatoires ;
- Exécuter la commande `composer dump-env` pour transformer les variables d'environnement en variables statiques utilisables par PHP ;
- *(Facultatif)* Exécuter la commande `php bin/console doctrine:database:create --no-interaction --if-not-exists` pour créer une base de données ;
- Exécuter la commande `php doctrine:schema:update --force` pour créer les tables dans la base de données ;
- Utiliser un serveur Web pour servir les scripts PHP ;
- *(Facultatif)* Exécuter les commandes :
  - `php bin/console messenger:consume scheduler_raven` pour la [suppression automatique des liens raccourcis expirés](server/src/Infrastructure/Console/Command/OutdatedShortcutCleanup.php), la [collecte périodique des signalements utilisateurs](server/src/Infrastructure/Console/Command/UserReportSummary.php), la [rotation des clés API expirées](server/src/Infrastructure/Console/Command/LinkApiKeysRotation.php), la [purge des signalements examinés](server/src/Infrastructure/Console/Command/ReportCleanup.php), la [suppression des messages en échec](server/src/Infrastructure/Console/Command/FailedMessageCleanup.php) et l'[envoi des événements d'expiration des liens](server/src/Infrastructure/Console/Command/LinkExpirationNotice.php), ainsi que la [vérification quotidienne des liens avec Google Safe Browsing](server/src/Infrastructure/Console/Command/LinkThreatScan.php) si elle est activée (ce processus doit rester actif en permanence) ;
  - `php bin/console messenger:consume async --sleep=0`, dans un ou plusieurs processus, pour la [livraison des événements des liens](server/src/Infrastructure/Messaging/LinkEventDeliveryHandler.php) (crochets Web, MQTT) et des [courriels d'examen des signalements](server/src/Infrastructure/Mailer/ReportReviewMailer.php) que l'API met en file d'attente.

#### Utiliser le site officiel avec votre API

Vous pouvez n'héberger que l'API et garder le site officiel comme interface :

- Servir l'API en `https://` avec un certificat valide ;
- Ouvrir la page `/server` du site, saisir l'adresse de l'API, puis installer l'instance si elle est neuve ;
- Dans les réglages de l'instance, garder l'adresse du site officiel comme site Internet, pour que les liens des courriels s'y ouvrent ;
- Si l'API est privée, ajouter l'origine du site officiel aux origines autorisées et ne définir aucune clé d'API privée : le site ne peut pas l'envoyer.

> [!CAUTION]
> Le déploiement en environnement de production (**avec ou sans Docker**) **nécessite des connaissances approfondies pour déployer, optimiser et sécuriser correctement votre installation** afin d'éviter toute conséquence indésirable. ⚠️

# In English

## Setup

> [!WARNING]
> Installation **without** Docker requires having a [Doctrine-compatible database](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/introduction.html#introduction) for API operations. You must also have access to an SMTP server for sending emails related to user reports. Finally, the API processes a large volume of data and uses [Valkey](https://valkey.io/download/) as a caching solution to temporarily store the most frequently accessed data.

### Local Development

#### Client side (`client/` folder)

- Install [Node.js LTS](https://nodejs.org/) (24 or higher) ;
- Install project dependencies using `npm install` ;
- Start Vite local server using `npm run dev`.

#### Server side (`server/` folder)

- Install [PHP LTS](https://www.php.net/downloads.php) (>8.4 or higher) ;
- Install [Symfony CLI](https://symfony.com/download) ;
- Install the following additional PHP extensions: `zip`, `pdo_pgsql`, `redis`, `opcache`, `intl`, `xdebug`, `bcmath`, `excimer` ;
- Install project dependencies using `composer install` ;
- Edit the [`.env` file](server/.env) to fill in the required values ;
- *(Optional)* Run `php bin/console doctrine:database:create --no-interaction --if-not-exists` to create a database ;
- Run `php doctrine:schema:update --force` to create tables in the database ;
- Start local Symfony server with `symfony server:start` ;
- Run the commands:
  - `php bin/console messenger:consume scheduler_raven` for [automatic deletion of expired shortcut links](server/src/Infrastructure/Console/Command/OutdatedShortcutCleanup.php), [periodic collection of user reports](server/src/Infrastructure/Console/Command/UserReportSummary.php), [rotation of expired API keys](server/src/Infrastructure/Console/Command/LinkApiKeysRotation.php), [purge of the reviewed reports](server/src/Infrastructure/Console/Command/ReportCleanup.php), [deletion of the failed messages](server/src/Infrastructure/Console/Command/FailedMessageCleanup.php) and [expiration events of the links](server/src/Infrastructure/Console/Command/LinkExpirationNotice.php), and for the [daily check of the links with Google Safe Browsing](server/src/Infrastructure/Console/Command/LinkThreatScan.php) when it is on (this process must keep running) ;
  - `php bin/console messenger:consume async --sleep=0`, in one or more processes, for the [delivery of the link events](server/src/Infrastructure/Messaging/LinkEventDeliveryHandler.php) (webhooks, MQTT) and of the [report review emails](server/src/Infrastructure/Mailer/ReportReviewMailer.php) the API queues.

> [!TIP]
> To test the project, you can use [Docker](https://www.docker.com/). Once installed, simply start the development Docker image using the command `docker compose -f compose.development.yml up --detach --build`. The API should be accessible at the following address: http://localhost:8000/. 🐳

### Production Deployment

#### Client side (`client/` folder)

- Install [Node.js LTS](https://nodejs.org/) (24 or higher) ;
- Install project dependencies using `npm install` ;
- Build static website files using `npm run build` ;
- Use a web server to serve the static files generated in the previous step.

#### Server side (`server/` folder)

- Install [PHP LTS](https://www.php.net/downloads.php) (>8.4 or higher) ;
- Install the following additional PHP extensions: `zip`, `pdo_pgsql`, `pdo_oci`, `redis`, `opcache`, `intl`, `bcmath`, `excimer` ;
- Install project dependencies with `composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --no-scripts` ;
- Edit the [`.env` file](server/.env) to fill in the required values ;
- Run `composer dump-env` to convert environment variables into static variables usable by PHP ;
- *(Optional)* Run `php bin/console doctrine:database:create --no-interaction --if-not-exists` to create a database ;
- Run `php doctrine:schema:update --force` to create tables in the database ;
- Use a web server to serve PHP scripts ;
- *(Optional)* Run the commands:
  - `php bin/console messenger:consume scheduler_raven` for [automatic deletion of expired shortcut links](server/src/Infrastructure/Console/Command/OutdatedShortcutCleanup.php), [periodic collection of user reports](server/src/Infrastructure/Console/Command/UserReportSummary.php), [rotation of expired API keys](server/src/Infrastructure/Console/Command/LinkApiKeysRotation.php), [purge of the reviewed reports](server/src/Infrastructure/Console/Command/ReportCleanup.php), [deletion of the failed messages](server/src/Infrastructure/Console/Command/FailedMessageCleanup.php) and [expiration events of the links](server/src/Infrastructure/Console/Command/LinkExpirationNotice.php), and for the [daily check of the links with Google Safe Browsing](server/src/Infrastructure/Console/Command/LinkThreatScan.php) when it is on (this process must keep running) ;
  - `php bin/console messenger:consume async --sleep=0`, in one or more processes, for the [delivery of the link events](server/src/Infrastructure/Messaging/LinkEventDeliveryHandler.php) (webhooks, MQTT) and of the [report review emails](server/src/Infrastructure/Mailer/ReportReviewMailer.php) the API queues.

#### Using the official website with your API

You can host the API alone and keep the official website as its interface:

- Serve the API over `https://` with a valid certificate ;
- Open the `/server` page of the website, type the address of the API, then set the instance up if it is new ;
- In the settings of the instance, keep the address of the official website as the website, so the links of the emails open there ;
- If the API is private, add the origin of the official website to the allowed origins and set no private API key: the website cannot send it.

> [!CAUTION]
> Deploying in a production environment (**with or without Docker**) **requires advanced knowledge to properly deploy, optimize, and secure your installation** in order to avoid any unwanted consequences. ⚠️
