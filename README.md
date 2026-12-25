# 🐦‍⬛ Raven Url Shortener

![logo](.gitlab/images/logo.png)

![HTML](.gitlab/badges/html.svg)
![CSS](.gitlab/badges/css.svg)
![TypeScript](.gitlab/badges/typescript.svg)
![PHP](.gitlab/badges/php.svg)

![Svelte](.gitlab/badges/svelte.svg)
![SvelteKit](.gitlab/badges/sveltekit.svg)
![Vite](.gitlab/badges/vite.svg)
![Symfony](.gitlab/badges/symfony.svg)
![Doctrine](.gitlab/badges/doctrine.svg)
![TailwindCSS](.gitlab/badges/tailwindcss.svg)
![Flowbite](.gitlab/badges/flowbite.svg)
![Docker](.gitlab/badges/docker.svg)
![FrankenPHP](.gitlab/badges/frankenphp.svg)
![PostgreSQL](.gitlab/badges/postgresql.svg)
![Valkey](.gitlab/badges/valkey.svg)
![Grafana](.gitlab/badges/grafana.svg)
![Inlang](.gitlab/badges/inlang.svg)
![Prettier](.gitlab/badges/prettier.svg)
![ESLint](.gitlab/badges/eslint.svg)
![Playwright](.gitlab/badges/playwright.svg)
![OpenAPI](.gitlab/badges/openapi.svg)

## In French

> [!IMPORTANT]
> Depuis avril 2026, le code du projet est désormais hébergé sur mon instance GitLab personnalisée, accessible à [cette adresse](https://git.florian-dev.fr/floriantrayon/Raven-Url-Shortener). Le dépôt GitHub est un miroir du dépôt GitLab, **mis à jour automatiquement**.
>
> **Les contributions publiques restent sur GitHub et sont les bienvenues** ; les pull requests validées y seront ensuite transférées manuellement sur GitLab pour être intégrées. 🙂

Voici l'un de mes projets les plus aboutis à ce jour : **un service de raccourcissement de liens Internet (URL)**, inspiré du célèbre [Cparlà](https://cpar.la/) réalisé par... [mon entreprise](https://ciblemut.net/) !, mais avec une approche personnelle plus **moderne**, **personnalisable**, centrée sur la **sécurité** et la **confidentialité**.

Le projet a été conçu avec une séparation **claire** entre le *front-end* et le *back-end*, permettant à chaque partie d'évoluer indépendamment. Le *front-end*, d'abord construit avec [Next.js](https://nextjs.org/) 🤕, a été entièrement réécrit avec [SvelteKit](https://svelte.dev/docs/kit/introduction) 💘 afin de se débarrasser de ce qu'est devenu l'écosystème React, que je considère aujourd'hui comme une **horreur**. Désormais entièrement statique, il est hébergé sur [GitLab Pages](https://docs.gitlab.com/user/project/pages/) et communique avec l'API directement depuis le navigateur.

Le *back-end*, quant à lui, est construit sur le solide *framework* [Symfony](https://symfony.com/) 💪 et expose une API REST qui alimente le *front-end*, le rendant ainsi **totalement agnostique** vis-à-vis des évolutions futures. Ce *back-end* a également été pensé pour être utilisé par d'**autres services**, ce qui permet d'intégrer ce raccourcisseur à d'autres applications. Une documentation [OpenAPI](https://www.openapis.org/) générée avec [Redocly](https://redocly.com/) (**en anglais uniquement**) a bien sûr été mise en place pour faciliter l'utilisation de l'API et accessible [ici](https://api.url.florian-dev.fr/docs).

À terme, toutes les nouvelles fonctionnalités seront d'abord implémentées côté API avant d'être intégrées dans le front-end, **garantissant ainsi une cohérence et une évolutivité optimales du projet**.

```mermaid
sequenceDiagram
    actor Utilisateur
    participant Raccourcisseur
    participant Gestion as Gestion d'un lien
    participant Serveur as Choix du serveur
    participant Redirection as Page de redirection
    participant Administrateur

    Utilisateur->>Raccourcisseur: Je colle une ou plusieurs adresses et je choisis les options (mot de passe, expiration, limite de visites...)
    Utilisateur->>Raccourcisseur: Je prends une nouvelle clé de gestion pour tous mes liens, ou celle que j'ai déjà
    Raccourcisseur-->>Utilisateur: Mes liens courts, leurs QR codes et, si elle est nouvelle, la clé de gestion à enregistrer

    Utilisateur->>Gestion: J'ouvre mon lien avec sa clé de gestion
    Gestion-->>Utilisateur: Ses réglages, ses actions et ses statistiques de visite
    Utilisateur->>Gestion: Je le modifie, le désactive ou le supprime
    Utilisateur->>Gestion: Je rattache un autre lien à la même clé, ou je l'en détache
    Gestion-->>Utilisateur: Tous mes liens gérés avec une seule clé, ou une nouvelle clé pour le lien détaché

    Utilisateur->>Serveur: Je connecte le site à l'API que j'héberge, si j'en ai une
    Serveur-->>Utilisateur: Mes prochains liens et leurs clés restent sur mon serveur

    Utilisateur->>Redirection: J'ouvre un lien court
    Redirection-->>Utilisateur: Le mot de passe si le lien en a un, puis la destination

    Utilisateur->>Redirection: Je signale un lien abusif, sans même avoir à l'ouvrir
    Redirection->>Administrateur: Le signalement attend ma revue
    Administrateur->>Gestion: Je garde le lien ou je le désactive
    Gestion-->>Utilisateur: L'issue de mon signalement, si j'ai laissé mon adresse
```

> [!TIP]
> Voir le fichier [SETUP.md](SETUP.md) pour consulter les instructions d'installation.

## In English

> [!IMPORTANT]
> Since April 2026, the project's code has been hosted on my custom GitLab instance, accessible at [this address](https://git.florian-dev.fr/floriantrayon/Raven-Url-Shortener). The GitHub repository is a mirror of the GitLab repository, **automatically kept up to date**.
>
> **Public contributions remain on GitHub and are welcome**; validated pull requests will then be manually transferred to GitLab to be integrated. 🙂

Here's one of my most successful projects to date: **an URL Shortener service**, inspired by the famous [Cparlà](https://cpar.la/) created by... [my company](https://ciblemut.net/)!, but with a more **modern**, **personalizable**, **security** and **confidentiality** approach of my own.

The project was designed with a **clear** separation between the front-end and the back-end, allowing each part to evolve independently. The front-end, first built with [Next.js](https://nextjs.org/) 🤕, has been entirely rewritten with [SvelteKit](https://svelte.dev/docs/kit/introduction) 💘 to get rid of what React's ecosystem has become, which I now consider a **nightmare**. Now fully static, it is hosted on [GitLab Pages](https://docs.gitlab.com/user/project/pages/) and talks to the API straight from the browser.

The back-end, on the other hand, is built on the solid [Symfony](https://symfony.com/) 💪 framework and exposes a REST API that powers the front-end, making it **totally agnostic** to future evolutions. This back-end was also designed to be used by **other services**, allowing this URL Shortener to be integrated into other applications. An [OpenAPI](https://www.openapis.org/) documentation generated with [Redocly](https://redocly.com/) has of course been set up to make the API easier to use and is accessible [here](https://api.url.florian-dev.fr/docs).

Ultimately, all new functionalities will first be implemented on API before being integrated into the front-end, **ensuring optimal project consistency and scalability**.

```mermaid
sequenceDiagram
    actor User
    participant Shortener
    participant Management as Link management
    participant Server as Server choice
    participant Redirection as Redirection page
    participant Administrator

    User->>Shortener: I paste one or more addresses and pick the options (password, expiration, visit limit...)
    User->>Shortener: I take one new management key for all my links, or the one I already have
    Shortener-->>User: My short links, their QR codes and, if it is new, the management key to save

    User->>Management: I open my link with its management key
    Management-->>User: Its settings, its actions and its visit statistics
    User->>Management: I change it, disable it or delete it
    User->>Management: I attach another link to the same key, or I detach it
    Management-->>User: All my links managed with a single key, or a new key for the detached link

    User->>Server: I connect the site to the API I host, if I have one
    Server-->>User: My next links and their keys stay on my server

    User->>Redirection: I open a short link
    Redirection-->>User: The password if the link has one, then the destination

    User->>Redirection: I report an abusive link, without even having to open it
    Redirection->>Administrator: The report waits for my review
    Administrator->>Management: I keep the link or I disable it
    Management-->>User: The outcome of my report, if I left my address
```

> [!TIP]
> See the [SETUP.md](SETUP.md) file for setup instructions.

![image](.gitlab/images/raven-url-shortener.png)
