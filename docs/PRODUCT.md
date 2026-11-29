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
- The API sends automated emails: the outcome of a report review to the reporter (English or French, from the language of the report request), the daily summary of pending reports to the administrator, and error alerts to the administrator in production.

## Capabilities and Constraints

- Emails must not track their recipients: no remote images, no tracking pixels, no link redirection.
- The target URL of a reported link never becomes a clickable link in an email; the link is named by its slug only.
- Every text shown to a user exists in English and French.
- A link creator groups the options of a link in one place: a password, an expiration date, a visit limit and an API key to manage the link later. Once the visit limit is reached, the link either expires (its owner can raise the limit to reopen it) or is deleted, as its creator chose. Only the visits passing the password check count, never those of the administrator.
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
