# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- Members of the public who shorten links on the website or through the API, and who report shortened links they find abusive (phishing, malware...). A reporter may leave an email address to be told the outcome of the review.
- A single administrator who hosts the instance, reviews the reports from the console or the administrator API, and receives the daily summary of pending reports and the error alerts by email.
- Developers of other services that integrate the shortener through the public REST API.

## Product Purpose

Raven Url Shortener turns long URLs into short links, with options to customize them, and keeps the service clean by letting anyone report an abusive link for an administrator to review.

## Positioning

A self-hosted shortener that puts security and privacy first: data hosted in Europe under the GDPR, no cookie and no advertising, an API usable by other services, and a front-end that can change without touching the API.

## Operating Context

- The front-end and the API (Symfony) are separate applications; every feature lands in the API first. The front-end is a prerendered SvelteKit site (`client/`), published on GitLab Pages, that calls the API from the browser; the API runs in Docker on the author's server.
- The API sends automated emails: the outcome of a report review to the reporter (English or French, from the language of the report request; an accepted report thanks the reporter warmly for keeping the links clean), the daily summary of pending reports to the administrator, and error alerts to the administrator in production. Outside production, an email names the deployment that sent it, in its subject and in a banner, so a test email is never taken for a real one; the error alerts name the deployment in their subject.
- The API sends the events of the links (visit, visit limit reached, update, deletion, upcoming and passed expiration, trust, report, review) to an operator webhook and an MQTT broker, such as a Node-RED flow, and to the webhook a link creator sets on their own link. The events are queued once the response is sent and delivered by a background worker, which tries a failed delivery again three times before a destination of a link counts one failure; a receiver may then get an event twice and drops the duplicate by its identifier. The emails of the report reviews go through the same worker. Each event names the deployment and the API version that sent it.

## Capabilities and Constraints

- Emails must not track their recipients: no remote images, no tracking pixels, no link redirection.
- The target URL of a reported link never becomes a clickable link in an email; the link is named by its slug only.
- A link never leads back to the shortener: a target address on the website (`FRONTEND_URL`, under its path) or on the API, any short link included, is refused with the status 418 (I'm a teapot) before the API requests it, at creation and when the address of a link changes. The shortener page shows that refusal apart from the others, with the raven's line and a badge naming the teapot.
- A trusted link, whose domain is on the list of trusted domains, was made with an access key granting trust, or was cleared by a review, skips the warning page shown before the redirection. Visitors can still report it: a trusted domain can still host a harmful page.
- Every text shown to a user exists in English and French.
- A link creator groups the options of a link in one place: a password, an expiration date, a visit limit and an API key to manage the link later. Once the visit limit is reached, the link either expires (its owner can raise the limit to reopen it) or is deleted, as its creator chose. Only the visits passing the password check count, never those of the administrator. A password holds 8 to 72 bytes, and a link refuses any password from a client for 15 minutes after 10 wrong ones from that client, and from everyone after 100 wrong ones, so a visitor cannot guess it nor lock it for the others alone.
- The home page presents the service in a few verifiable facts (batches of ten, link options, no cookie, no account, the API and its events, abuse reports) and leads to the shortener on `/shorten`. It makes no claim the product cannot prove.
- The shortener page shortens up to ten addresses at once, in three steps: the addresses (pasted one per line, each with an optional custom slug, checked before moving on; a custom slug is also checked against the links that exist half a second after the reader stops typing, once per slug, so a taken one shows on its row before the options), the options shared by every link, all turned off until the reader chooses them, then the results. Above the options, the raven's advice lists three good practices (a password, an expiry date or a visit limit, API management) and ticks each one the chosen options follow; the password option is marked recommended, the webhook and the MQTT broker advanced. A refused address does not cancel the others: the reader fixes it in place and sends it again. The API keys and webhook secrets appear only on that results page, so it offers to save them in a text file before the reader leaves. QR codes are drawn in the browser. Each created link can be shared on X, Facebook, LinkedIn, Bluesky, Mastodon, WhatsApp, Telegram or by email, through plain links to their own share pages that carry the short link alone, never its target, and load nothing from these networks before the reader picks one; where the browser offers it, the share sheet of the operating system is one more choice. There is no account: a link is managed only with its API key.
- The site publishes a legal notice, terms of use and a privacy policy, linked from the footer of every page with the version of the application. The publisher, contact address, host and the city whose courts have jurisdiction are written in the code of the website (`client/src/lib/config/legal.ts`), the same for every deployment. The privacy policy states what the API stores, who receives it and how long it is kept: it changes whenever the API changes one of these.
- Link management (changing or deleting a link with its API key) has no page yet: the header shows its entry disabled and marked "soon" until it exists.
- The website hides a game for curious readers: typing "hyperloop" outside a field opens a terminal that plays a short interactive story, a sequel to "L'héritage", an ending of "Le dernier espoir" from the author's Terminal Stories, in which a raven carries the Founder's warning across a century as a single word, the shortest link that ever lasted. Every ending invites the reader to Terminal Stories for more stories. It collects nothing and is never linked from the interface. Creating links ends with a burst of confetti, as on the Next.js site.
- The site remembers the reader's theme, language and trust choices in the browser, with no cookie.
- A deployment may turn on Umami, a self-hosted, open-source audience measurement without cookies, for anonymous visit statistics, without its session recorder, which would follow the reader onto the pages that hold passwords and API keys, and the statistics name a redirection page by its route, never by the slug or UUID of the link; it is never loaded in the prerendered page, and never for a visitor whose browser sends Do Not Track or Global Privacy Control unless the deployment chooses otherwise. The privacy policy says so, and the home page never claims the site measures nothing.
- A short link is `<site>/redirect/<slug>`, and the redirection page also answers to the UUID of the link; the bare `<site>/<slug>` and `<site>/<uuid>` links of the Next.js site lead there, so the links shared before keep working. The page asks the API for the link from the browser, which counts a visit even when the visitor goes no further. A trusted link, or one the visitor chose to trust, opens at once; any other shows its destination host, its full address and its dates first. Before continuing, the visitor may choose to skip this page next time for this link or for every link, a choice kept in the local storage of the browser. A password protected link asks for its password first, and shows the refusal of the API under the field. A link that is missing, disabled, under review after a report, expired or out of visits says so on the page itself, with the ways out, never in a notification on another page; a destination that is not an `http:` or `https:` address is never followed. The redirection page is not prerendered: the static host serves it through the fallback `404.html`, so a deployment answers `/redirect/<identifier>` and the bare `/<identifier>` with that file and the status 200, and keeps the 404 for the other unknown paths.
- A visitor reports a link from its warning, in a panel opened under it: a reason of 10 to 500 characters and, if they want the outcome of the review, an email address they agree to have kept until 30 days after it. The anti-robot check runs when the report is sent, and a refusal of the API (such as a domain that cannot receive mail) shows beside the field it names.
- Creating links requires accepting the legal notice, the terms of use and the privacy policy, with a checkbox beside the create button. The browser keeps only the version (date) of the documents accepted, never sent to the API: changing a document moves that date in `client/src/lib/config/legal.ts`, and every reader accepts the new text before creating links again. Unchecking the box withdraws the consent.
- Every page of the website carries its own title and description, repeated in Open Graph and Twitter tags, with the icons and the web app manifest of the Next.js site, so a shared link shows a preview. As on the author's other sites, the preview points to the GitHub repository (`og:url`) rather than to a deployment, so no build variable holds the address of the site.
- A link creator who manages their link through the API can replace its slug with a random one, when the short URL leaked, and its API key with a new one shown once. The API key expires after three months: a creator who wants to keep managing the link rotates it before, since an expired key is replaced by one nobody is told. A rotation warns the creator through `link.updated`, in case someone else holds the key.
- A daily cleanup deletes a link a day after its expiration date, and a link no one visited for a year; a link never visited counts from its creation.
- A daily cleanup erases the email address of a reporter 30 days after the review of their report, and deletes a reviewed report a year after its review. A pending report is kept until it is reviewed.
- The administrator moderates from the server console without waiting for a report: they can disable, enable, trust or delete a link, find every link to a host and disable them at once, re-enable a destination of a link that stopped after repeated failures, and rotate or update an access key.
- A link creator who manages their link through the API can set a webhook and an MQTT broker on it, each with its own events. The broker uses TLS, must resolve to public addresses, and must accept a verification event before it is saved; its password is never shown again. The broker password and the webhook secret are stored encrypted, so a copy of the database alone discloses neither. The webhook uses HTTPS, never reaches the private network, must answer a verification request with its challenge before it is saved so no one can point it at someone else's address, is signed with a secret shown once, receives a limited number of requests and 10 seconds of delivery per minute, so a slow endpoint cannot hold up the events of the other links, and stops after repeated failures until its owner updates or tests it; the broker follows the same limits and failure rule. The creator never learns that their link was reported, only the outcome of the review, so the author of an abusive link cannot move it ahead of the review.
- An event describes the link and the moment, never the visitor: no IP address, no user agent. A creator subscribed to the visits learns when their link is visited, nothing about who visited it.
- The link creation and report forms can require a CAPTCHA, a proof of work solved by the browser without a third-party service. The operator enables it on its own, whether the API is private or public; scripts skip it with an access key. When it is enabled, the footer of the website names ALTCHA, as the Next.js site did.

## Brand Commitments

- Name: "Raven Url Shortener", written with that capitalization.
- Logo: the raven head with circuit lines over the wordmark (`.gitlab/images/logo.png`). In emails it is embedded in the message, never loaded from a server.
- Emails may link to the public website, whose address is configured on the server.
- Voice: the website speaks with a light raven humour (the raven watches the links, picks random slugs, tidies the nest, guards the results) in its titles, leads and empty states. The joke never replaces a fact: legal pages, validation errors, secrets warnings and accessible names stay plain.

## Evidence on Hand

- Logo: `.gitlab/images/logo.png`; favicons in `client/static/assets/favicons/`.
- Screenshot of the home page: `.gitlab/images/raven-url-shortener.png`.
- No testimonials, user counts or benchmarks exist; none may be invented.

## Product Principles

1. Privacy is a feature: nothing the product sends reveals or collects more than the job needs.
2. Say what happened and what to do next, in as few words as possible.
3. The API is the source of truth; other clients build on it.
