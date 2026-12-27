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
- Ouvrir le site Internet, qui mène à la page d'installation, puis saisir le jeton que crée la commande `php bin/console app:setup-token` (avec Docker : `docker compose -f compose.development.yml exec server php bin/console app:setup-token`), valable 60 minutes ;
- *(Facultatif, Docker uniquement)* Pour consulter les journaux de l'API dans Grafana, renseigner `COMPOSE_PROFILES=loki`, `LOKI_URL`, `LOKI_USERNAME` et `LOKI_PASSWORD` : [Grafana Alloy](https://grafana.com/docs/alloy/latest/) envoie ces journaux à votre serveur [Loki](https://grafana.com/docs/loki/latest/) (Loki et Grafana ne sont pas fournis) ;
- *(Facultatif, Docker uniquement)* Dans les réglages de l'instance, activer le serveur de courriel avec l'hôte `mailer`, le port `1025` et n'importe quelle adresse comme identifiant, avec un TLS facultatif et sans mot de passe, pour que [Mailpit](https://mailpit.axllent.org/) intercepte les courriels de l'API, à lire sur http://localhost:8025/ ;
- *(Facultatif)* Exécuter les commandes :
  - `php bin/console messenger:consume scheduler_raven` pour les tâches planifiées (ce processus doit rester actif en permanence) ;
  - `php bin/console messenger:consume emails async --sleep=0` pour les tâches mises en file d'attente par l'API (un ou plusieurs processus).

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
- Ouvrir le site Internet, qui mène à la page d'installation, puis saisir le jeton que crée la commande `php bin/console app:setup-token` (avec Docker : `docker compose -f compose.production.yml exec server php bin/console app:setup-token`), valable 60 minutes ;
- *(Facultatif)* Pour consulter les journaux de l'API dans Grafana, renseigner `COMPOSE_PROFILES=loki`, `LOKI_URL`, `LOKI_USERNAME` et `LOKI_PASSWORD` : [Grafana Alloy](https://grafana.com/docs/alloy/latest/) envoie ces journaux à votre serveur [Loki](https://grafana.com/docs/loki/latest/) (Loki et Grafana ne sont pas fournis) ;
- *(Facultatif)* Exécuter les commandes :
  - `php bin/console messenger:consume scheduler_raven` pour les tâches planifiées (ce processus doit rester actif en permanence) ;
  - `php bin/console messenger:consume emails async --sleep=0` pour les tâches mises en file d'attente par l'API (un ou plusieurs processus).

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
- Open the website, which leads to the setup page, then enter the token printed by `php bin/console app:setup-token` (with Docker: `docker compose -f compose.development.yml exec server php bin/console app:setup-token`), valid for 60 minutes ;
- *(Optional, Docker only)* To read the API logs in Grafana, set `COMPOSE_PROFILES=loki`, `LOKI_URL`, `LOKI_USERNAME` and `LOKI_PASSWORD`: [Grafana Alloy](https://grafana.com/docs/alloy/latest/) sends these logs to your [Loki](https://grafana.com/docs/loki/latest/) server (Loki and Grafana are not provided) ;
- *(Optional, Docker only)* In the instance settings, enable the mail server with the host `mailer`, the port `1025` and any email address as the username, with optional TLS and no password, to have [Mailpit](https://mailpit.axllent.org/) catch the API emails, which you can read at http://localhost:8025/ ;
- *(Optional)* Run the commands:
  - `php bin/console messenger:consume scheduler_raven` for the scheduled tasks (this process must keep running) ;
  - `php bin/console messenger:consume emails async --sleep=0` for the tasks queued by the API (one or more processes).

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
- Install the following additional PHP extensions: `zip`, `pdo_pgsql`, `redis`, `opcache`, `intl`, `bcmath`, `excimer` ;
- Install project dependencies with `composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --no-scripts` ;
- Edit the [`.env` file](server/.env) to fill in the required values ;
- Run `composer dump-env` to convert environment variables into static variables usable by PHP ;
- *(Optional)* Run `php bin/console doctrine:database:create --no-interaction --if-not-exists` to create a database ;
- Run `php doctrine:schema:update --force` to create tables in the database ;
- Use a web server to serve PHP scripts ;
- Open the website, which leads to the setup page, then enter the token printed by `php bin/console app:setup-token` (with Docker: `docker compose -f compose.production.yml exec server php bin/console app:setup-token`), valid for 60 minutes ;
- *(Optional)* To read the API logs in Grafana, set `COMPOSE_PROFILES=loki`, `LOKI_URL`, `LOKI_USERNAME` and `LOKI_PASSWORD`: [Grafana Alloy](https://grafana.com/docs/alloy/latest/) sends these logs to your [Loki](https://grafana.com/docs/loki/latest/) server (Loki and Grafana are not provided) ;
- *(Optional)* Run the commands:
  - `php bin/console messenger:consume scheduler_raven` for the scheduled tasks (this process must keep running) ;
  - `php bin/console messenger:consume emails async --sleep=0` for the tasks queued by the API (one or more processes).

> [!CAUTION]
> Deploying in a production environment (**with or without Docker**) **requires advanced knowledge to properly deploy, optimize, and secure your installation** in order to avoid any unwanted consequences. ⚠️
