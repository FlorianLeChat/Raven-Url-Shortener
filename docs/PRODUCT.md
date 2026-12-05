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

A self-hosted shortener that puts security and privacy first: data hosted in Europe under the GDPR, no tracking, an API usable by other services, and a front-end that can change without touching the API.

## Operating Context

- The front-end (Next.js) and the API (Symfony) are separate applications; every feature lands in the API first.
- The API sends automated emails: the outcome of a report review to the reporter (English or French, from the language of the report request), the daily summary of pending reports to the administrator, and error alerts to the administrator in production. Outside production, an email names the deployment that sent it, in its subject and in a banner, so a test email is never taken for a real one; the error alerts name the deployment in their subject.
- The API sends the events of the links (visit, visit limit reached, update, deletion, upcoming and passed expiration, trust, report, review) to an operator webhook and an MQTT broker, such as a Node-RED flow, and to the webhook a link creator sets on their own link. The events are queued once the response is sent and delivered by a background worker, which tries a failed delivery again three times before a destination of a link counts one failure; a receiver may then get an event twice and drops the duplicate by its identifier. The emails of the report reviews go through the same worker. Each event names the deployment and the API version that sent it.

## Capabilities and Constraints

- Emails must not track their recipients: no remote images, no tracking pixels, no link redirection.
- The target URL of a reported link never becomes a clickable link in an email; the link is named by its slug only.
- A trusted link, whose domain is on the list of trusted domains, was made with an access key granting trust, or was cleared by a review, skips the warning page shown before the redirection. Visitors can still report it: a trusted domain can still host a harmful page.
- Every text shown to a user exists in English and French.
- A link creator groups the options of a link in one place: a password, an expiration date, a visit limit and an API key to manage the link later. Once the visit limit is reached, the link either expires (its owner can raise the limit to reopen it) or is deleted, as its creator chose. Only the visits passing the password check count, never those of the administrator. A password holds 8 to 72 bytes, and a link refuses any password from a client for 15 minutes after 10 wrong ones from that client, and from everyone after 100 wrong ones, so a visitor cannot guess it nor lock it for the others alone.
- A link creator who manages their link through the API can replace its slug with a random one, when the short URL leaked, and its API key with a new one shown once. The API key expires after three months: a creator who wants to keep managing the link rotates it before, since an expired key is replaced by one nobody is told. A rotation warns the creator through `link.updated`, in case someone else holds the key.
- A daily cleanup deletes a link a day after its expiration date, and a link no one visited for a year; a link never visited counts from its creation.
- A daily cleanup erases the email address of a reporter 30 days after the review of their report, and deletes a reviewed report a year after its review. A pending report is kept until it is reviewed.
- The administrator moderates from the server console without waiting for a report: they can disable, enable, trust or delete a link, find every link to a host and disable them at once, re-enable a destination of a link that stopped after repeated failures, and rotate or update an access key.
- A link creator who manages their link through the API can set a webhook and an MQTT broker on it, each with its own events. The broker uses TLS, must resolve to public addresses, and must accept a verification event before it is saved; its password is never shown again. The broker password and the webhook secret are stored encrypted, so a copy of the database alone discloses neither. The webhook uses HTTPS, never reaches the private network, must answer a verification request with its challenge before it is saved so no one can point it at someone else's address, is signed with a secret shown once, receives a limited number of requests and 10 seconds of delivery per minute, so a slow endpoint cannot hold up the events of the other links, and stops after repeated failures until its owner updates or tests it; the broker follows the same limits and failure rule. The creator never learns that their link was reported, only the outcome of the review, so the author of an abusive link cannot move it ahead of the review.
- An event describes the link and the moment, never the visitor: no IP address, no user agent. A creator subscribed to the visits learns when their link is visited, nothing about who visited it.
- The link creation and report forms can require a CAPTCHA, a proof of work solved by the browser without a third-party service. The operator enables it on its own, whether the API is private or public; scripts skip it with an access key.

## Brand Commitments

- Name: "Raven Url Shortener", written with that capitalization.
- Logo: the raven head with circuit lines over the wordmark (`.gitlab/images/logo.png`). In emails it is embedded in the message, never loaded from a server.
- Emails may link to the public website, whose address is configured on the server.

## Evidence on Hand

- Logo: `.gitlab/images/logo.png`; favicons in `client/public/assets/favicons/`.
- Screenshot of the home page: `.gitlab/images/raven-url-shortener.png`.
- No testimonials, user counts or benchmarks exist; none may be invented.

## Product Principles

1. Privacy is a feature: nothing the product sends reveals or collects more than the job needs.
2. Say what happened and what to do next, in as few words as possible.
3. The API is the source of truth; other clients build on it.
