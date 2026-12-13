# 🔗 Raven Url Shortener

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
![Docker](.gitlab/badges/docker.svg)
![Redis](.gitlab/badges/redis.svg)
![i18n](.gitlab/badges/i18n.svg)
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

Le *back-end*, quant à lui, est construit sur le solide *framework* [Symfony](https://symfony.com/) 💪, et expose une API REST qui alimente le *front-end*, le rendant ainsi **totalement agnostique** vis-à-vis des évolutions futures. Ce *back-end* a également été pensé pour être utilisé par d'**autres services**, ce qui permet d'intégrer ce raccourcisseur à d'autres applications. Une documentation [OpenAPI](https://www.openapis.org/) générée avec [Redocly](https://redocly.com/) (**en anglais uniquement**) a bien sûr été mise en place pour faciliter l'utilisation de l'API et accessible [ici](https://api.url.florian-dev.fr/docs).

À terme, toutes les nouvelles fonctionnalités seront d'abord implémentées côté API avant d'être intégrées dans le front-end, **garantissant ainsi une cohérence et une évolutivité optimales du projet**.

```mermaid
sequenceDiagram
    actor Utilisateur
    participant Raccourcisseur
    participant Gestion as Gestion d'un lien
    participant Redirection as Page de redirection
    participant Outils as Outils du créateur
    participant Administrateur

    Utilisateur->>Raccourcisseur: Je colle jusqu'à dix adresses, avec un alias si je le souhaite
    Raccourcisseur-->>Utilisateur: Les adresses refusées, à corriger sur place
    Utilisateur->>Raccourcisseur: Je choisis les options (mot de passe, expiration, limite de visites...)
    Raccourcisseur-->>Utilisateur: Mes liens courts, leurs QR codes et leurs clés d'API à enregistrer
    Raccourcisseur-->>Utilisateur: Une dernière chance de télécharger mes clés si je pars sans les avoir enregistrées
    Utilisateur->>Raccourcisseur: Je partage un lien court sur un réseau social, par courriel ou par une autre application

    Utilisateur->>Gestion: J'ouvre mon lien depuis les résultats, par son nom ou parmi ceux mémorisés sur mon appareil, avec sa clé d'API
    Gestion-->>Utilisateur: Mon lien, ses réglages et ses actions
    Gestion-->>Utilisateur: Ses visites par jour, par navigateur, par appareil et par provenance, sans adresse IP
    Gestion-->>Utilisateur: L'expiration de sa clé d'API, et une alerte une semaine avant pour la remplacer à temps
    Utilisateur->>Gestion: Je laisse une adresse de rappel, que je confirme depuis le courriel reçu
    Gestion-->>Utilisateur: Un rappel par courriel une semaine et un jour avant l'expiration de la clé
    Utilisateur->>Gestion: Je le modifie, le désactive, remplace son alias, son UUID ou sa clé, ou le supprime
    Utilisateur->>Gestion: Je demande à l'administrateur de faire confiance à mon lien
    Gestion->>Administrateur: La demande de confiance attend sa revue

    Utilisateur->>Redirection: J'ouvre un lien court
    Redirection-->>Utilisateur: Le mot de passe si le lien en a un, puis un avertissement ou la destination
    Redirection-->>Outils: Un événement de visite, si le créateur s'y est abonné

    Utilisateur->>Redirection: Je signale un lien abusif
    Redirection->>Administrateur: Le signalement attend sa revue
    Administrateur-->>Utilisateur: Le résultat de la revue par courriel, si j'ai laissé mon adresse électronique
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
    participant Redirection as Redirection page
    participant Tools as Creator's tools
    participant Administrator

    User->>Shortener: I paste up to ten addresses, with a custom slug if I want one
    Shortener-->>User: The refused addresses, to fix in place
    User->>Shortener: I pick the options (password, expiration, visit limit...)
    Shortener-->>User: My short links, their QR codes and their API keys to save
    Shortener-->>User: One last chance to download my keys if I leave without saving them
    User->>Shortener: I share a short link on a social network, by email or through another app

    User->>Management: I open my link from the results, by its name or among those remembered on my device, with its API key
    Management-->>User: My link, its settings and its actions
    Management-->>User: Its visits by day, browser, device and origin, without any IP address
    Management-->>User: When its API key expires, and a warning a week before to replace it in time
    User->>Management: I leave a reminder email, which I confirm from the email I receive
    Management-->>User: A reminder by email a week and a day before the key expires
    User->>Management: I change it, disable it, replace its slug, its UUID or its key, or delete it
    User->>Management: I ask the administrator to trust my link
    Management->>Administrator: The trust request waits for its review

    User->>Redirection: I open a short link
    Redirection-->>User: The password if the link has one, then a warning or the destination
    Redirection-->>Tools: A visit event, if the creator subscribed to it

    User->>Redirection: I report an abusive link
    Redirection->>Administrator: The report waits for its review
    Administrator-->>User: The outcome of the review by email, if I left my email address
```

> [!TIP]
> See the [SETUP.md](SETUP.md) file for setup instructions.

![image](.gitlab/images/raven-url-shortener.png)
