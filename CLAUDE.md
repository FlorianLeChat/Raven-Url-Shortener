# CLAUDE.md

> **Shared conventions:** before writing, editing or reviewing code, load the `coding-conventions` skill (cross-project rules for every language). This file only adds what is specific to this project and wins on any conflict.

Raven Url Shortener is a URL shortener split into two applications: a SvelteKit 3 front-end in `client/` (Svelte 5 runes, TypeScript, `adapter-static`, Tailwind CSS 4, `flowbite-svelte`, Paraglide) and a Symfony 7.4 REST API in `server/` (PHP 8.4+, Doctrine, PostgreSQL, Valkey). In production, GitLab CI builds the client and publishes it on GitLab Pages, the server runs in Docker, and its image ships the OpenAPI documentation as a static page built with Redocly CLI and served at `/docs`. The code is hosted on a private GitLab instance; GitHub is a mirror.

## Environment

- GitLab CI runs PHP 8.4 with Xdebug.
- `ENVIRONMENT` (`server/.env`) names the deployment: `production` and `test` run the Symfony `prod` environment, `development` the `dev` one. The tests use `phpunit`, the Symfony `test` environment: SQLite (`server/var/data.db`), loading `.env` and the values of `phpunit.xml` (the test `ENCRYPTION_KEY`), never `.env.local`.
- The client is prerendered by `adapter-static`: nothing in it may require a server at runtime, and there is no `+page.server.ts`. Its environment variables are `PUBLIC_` prefixed, imported from `$app/env/public` and inlined at build time, so changing one means rebuilding and redeploying the GitLab Pages site.

## Quality checks

Run these before committing and fix every error. The Husky hooks (`.husky/`) cover only part of them: `npm run check`, the full `npm run lint` and `npm run test` run in no hook.

```
# client/
npm run check
npm run lint
npm run check-spell -- --no-must-find-files
npm run build
npm run test

# server/
vendor/bin/php-cs-fixer check --diff
vendor/bin/phpstan analyse --memory-limit=-1
vendor/bin/phpmd analyze --format=ansi src
vendor/bin/phpunit
```

`npm run check` is the TypeScript and Svelte type check, `npm run build` proves the prerendering, and `npm run test` is the Playwright suite (see Client tests). The `pre-commit` hook runs `eslint --fix` on the staged `.js`, `.ts` and `.svelte` files, so expect them to come back reformatted.

Before `phpunit`, rebuild the test database from `server/`: delete `var/data.db`, recreate it empty, then run `php bin/console --env=phpunit doctrine:schema:create --no-interaction`; the tests load the fixtures themselves.

## Server layers

`server/src/` follows Action-Domain-Responder. The domain depends on no other layer: the actions and the responders use it, and the infrastructure implements its ports.

- `Action/<Resource>/`: one invokable `<Verb><Resource>Action` per endpoint, with its `#[Route]` on the class. It receives the request DTO (`Action/Request/`) and the `Caller`, calls one domain service and hands the result to a responder. It holds no business rule and builds no body.
- `Domain/<Module>/` (`Shared`, `Link`, `Report`, `AccessKey`): entities, factories, services, value objects and exceptions. The domain knows nothing of HTTP. It throws a subclass of `Domain/Shared/DomainException`, which carries a translation key and its parameters, and never translates the message itself. It reaches anything outside, such as storage, network, hashing, caches or mail, through an interface in its `Port/` folder. The only libraries it may use are the validator, the Doctrine mapping and Symfony Uid.
- `Responder/`: turns a domain result into a response (status, headers, body) and a domain exception into an error response. `DomainExceptionMapper` holds the table from exception to status, `ErrorResponder` builds the error body, `MessageTranslator` translates the messages of the domain (for the console too) and `LinkNormalizer` builds the shape of a link.
- `Infrastructure/<Use>/` (`Http`, `Security`, `Persistence`, `Messaging`, `Mailer`, `Console`, `Logging`, `Validator`, `Mcp`): the adapters of the ports and everything bound to a technology. Autowiring binds each port to its single adapter. The Doctrine adapters live in `Persistence/Repository/`. An `#[ORM\Entity]` attribute never names its repository.
- The MCP server (`POST /v1/mcp`, `Infrastructure/Mcp/`) runs each tool through the action of the API it names, in a
  sub-request. The listeners that check the credentials skip a sub-request, except `AdminRouteListener`, which reads the
  secret the tool declares (`AssistantTool::isAdministrator()`). An argument added to `POST` or `PUT /v1/link` is added to
  its tool in the same commit.
- A new tool of an administrator stays out of `McpSettings::DEFAULT_TOOLS`, and no tool changes the `mcp` settings, grants
  `admin` to an access key, or changes a setting that protects the instance or sends its data elsewhere (see
  `McpInstanceTools::SETTINGS`): a text written by a stranger may trick the assistant that reads it. The name of
  any new tool goes in `AssistantTool` (`isReadOnly()` included) and in `LINK_TOOLS` or `ADMIN_TOOLS` of the client
  (`src/lib/config/settings.ts`), and its body in `McpOutputSchema`, which also follows any change to the responders.
- Responders, value resolvers and adapters keep no per-request state, since FrankenPHP workers reuse them across requests.

## Migrations

- **One migration per branch**: a schema change goes into the migration the branch already added (its `up()`, its `down()`,
  its description and its doc block), never into a new file. Create one only when the branch has none yet, and never edit
  a migration that is already on `master`.

## Server tests

- Server tests live in `server/tests/` and mirror `src/` (`Action`, `Domain`, `Responder`, `Infrastructure`); a domain service is tested against doubles of its ports from `tests/Mock/`. Action tests reload the fixtures in `setUp()` with `loadFixtures()` from `tests/TestHelperTrait.php` and call the API through `KernelBrowser`.
- Tests never touch the network. In the `test` environment, `config/packages/framework.php` replaces the HTTP client with `tests/Mock/HttpClientResponseFactory`: the host of the checked URL picks the scenario (unreachable, 404, blocked by a firewall), any other host answers 200. Elsewhere, `config/services.php` wraps the HTTP client in `NoPrivateNetworkHttpClient`.
- **100% line coverage of `server/src/` is a requirement, for the existing code and every future development.** A change to `src/` ships with the tests that keep it at 100%, in the same commit or the tests commit of the same batch. `src/Infrastructure/Persistence/Fixture` is excluded in `phpunit.xml`: the fixtures run in a child process, out of reach of the coverage driver.
- `@codeCoverageIgnoreStart`/`End` is only for a block no request can reach, with a comment giving the reason.

## Performance tests

- The k6 scenarios live in `performance/` and run in the container of `compose.performance.yml`, never in the CI. No local check reads them: ESLint and the Husky hooks leave this folder out.
- A new scenario takes its options from `createOptions()` and its requests from `send()`, which name each request by its route: a slug in the `name` tag would create one Prometheus series per link.
- The links of a run carry `SLUG_PREFIX`, which the cleanup deletes by.

## Logging

- The server writes one daily file in `server/logs/` (31 days), on the `app` channel, at the level of `LOG_LEVEL`: `info` in production, `debug` to diagnose. `RequestLogSubscriber` writes one summary line per request (`info` below 400, `warning` for 4xx, `error` for 5xx; a call to an MCP tool adds the tool and the status of its action, which sets the level) and, at `debug`, the sanitized request and response bodies; `QueryLogMiddleware` writes the SQL log. Do not add per-method trace lines.
- Levels: `debug` for detail, `info` for a normal event, `warning` for a refused or failed input or an unreachable third party, `error` for a failure of the API, `critical` for what must wake the administrator (no email is sent: the operator sets the alert up in Grafana).
- `ContextSanitizerProcessor` passes every context value of every record through `LogSanitizer::value()`, so a value is handed to the logger as it is: no `LogSanitizer::value()` or `text()` call at the call site. It masks secrets by key, partially masks email addresses and reduces URLs to their host. A request or response body still goes through `LogSanitizer::body()`, and a log message built from a runtime value through `LogSanitizer::text()`.
- Every record of a request carries `extra.request_id`, the identifier returned in `X-RVN-Request-Id` and in the `requestId` of the error bodies; a console command carries `extra.run_id`. The credential of the request (`extra.credential`, `extra.credential_status`) comes from `Credential::record()`.
- The `alloy` service of both Compose files sends these files to the Loki server of `LOKI_URL`, and only runs with the `loki` Compose profile (`COMPOSE_PROFILES=loki`, `server/docker/configuration/config.alloy`), which `.gitlab/ansible/deploy.yml` always turns on. It parses the `raven_line` format: a change to that format, or to the keys of `extra`, updates the Alloy configuration in the same commit. Only `service`, `environment`, `channel` and `level` are labels; an identifier goes to structured metadata. The Loki and Grafana servers, dashboards and alerts are the operator's, outside this repository.
- The administrator may loosen this masking (`PrivacySettings`, `LogMasking`), unless the instance declares the GDPR.
  `RequestLogSubscriber` reads the settings once a request (`LogPrivacy`), never while a record is written; outside a
  request, the masking is full. Secrets and webhook URLs stay masked at every level.
- Never log a key, a password, a secret, a hash, a full email address, a full IP address (write it with `LogPrivacy::describeAddress()`) or the path and query of an outbound URL (log its host).

## Code style

- Server: PHP CS Fixer (`server/.php-cs-fixer.dist.php`), PSR-12 with strict types.
- Client: ESLint (`client/eslint.config.mjs`) and Prettier (`prettier-plugin-svelte`, `prettier-plugin-tailwindcss`).
- Translation keys follow the shared group rule in `server/locales/*.php` and `client/locales/*.json`; the
  existing files are still sorted alphabetically until they are regrouped.

## Comments

Technical trap reference: the `NoPrivateNetworkHttpClient` decoration in `config/services.php`.

## API documentation

- The OpenAPI 3.0 specification is `server/openapi.yaml`, written by hand. The Docker build turns it into the Redocly page served at `/docs`; the API itself does not serve it.
- Its `${VERSION}` placeholder is replaced from `server/.env` by `envsubst` in `server/docker/Dockerfile`. A new placeholder must be added to both lists of that step.
- **Every change to the API updates the specification in the same commit**: a new or changed endpoint, request body field, validation constraint, status code, error message, response header or response field. Keep its descriptions, examples (`examples`, taken from real responses) and `x-codeSamples` in line with the code.
- A nullable `$ref` is written `allOf` with a nullable schema, such as `NullableDateTime`: OpenAPI 3.0 ignores the siblings of a `$ref`.
- Check it from `server/` with `npx @redocly/cli@2.78.0 lint openapi.yaml`: no error allowed. The Docker build runs the same lint.

## Product and design records

- `docs/PRODUCT.md` holds the product truth (users, purpose, positioning, constraints, brand commitments) and `docs/DESIGN.md` the visual system (tokens, components, rules), with its sidecar `.impeccable/design.json`. Impeccable reads both before any design work.
- **Every business change updates `docs/PRODUCT.md`, and every design change updates `docs/DESIGN.md`, in the same commit**: a new audience or workflow, a feature, a product constraint, a token, a component or a visual rule. Create the file through Impeccable (`init` for PRODUCT.md, `document` for DESIGN.md) when it does not exist yet.
- Impeccable resolves these records from the repository root: a `--target` inside `server/` or `client/` makes that folder the project root, where it finds neither file.
- `README.md` carries a Mermaid `sequenceDiagram` of the user's journey, once in French and once in English, at the end of each introduction. It follows what a user does (shorten, open a short link, report), not the technical stack: one `actor`, features as participants, first person messages. **Every development that changes what a user does or receives updates both diagrams in the same commit**, kept identical in meaning and limited to the basic syntax that renders on GitLab and GitHub.

## Client

### Translations

- Catalogue in `client/locales/en.json` (base locale) and `client/locales/fr.json`.
- An error body of the API carries a message already translated by the server: show it rather than mapping it
  again.
- The locale strategy is set in `client/vite.config.ts`.
- New words that trip the spell checker go in `client/.cspell.json`.

### Svelte

Shared state lives in `src/lib/state/*.svelte.ts`.

### Components

Components live in `client/src/lib/components/<domain>/`. A presentation detail used by several components
belongs in `src/lib/config/`. The pages use relative paths, so the site works both at the root of its domain
and under the project path of GitLab Pages.

### Flowbite

- Every interface element that `flowbite-svelte` provides comes from it: buttons, fields, alerts, toasts, dialogs, badges, tooltips, cards, the footer, typography (headings, paragraphs, lists, links) and the other controls. This holds for new code and for every existing file a change touches: a hand-written equivalent met on the way is replaced in the same change. Write markup by hand only for layout, or for an element the library lacks, and say which one in the component's JSDoc. Import by subpath, `flowbite-svelte/Button.svelte`, never from the package root, which is a barrel over the whole library.
- Its built-in accessible names are in English ("Close", "Breadcrumb"...): pass a translated one explicitly, and where the component gives no way to, render your own control instead (a `Modal` with `dismissable={false}`).
- Tailwind does not scan `node_modules` on its own: `src/app.css` lists the `flowbite-svelte` folders to scan, so a new component means adding its folder or it renders unstyled.
- Anything heavy and optional (an editor, a chart, a QR code generator) is loaded with a dynamic `import()`, never on the path of a reader who only shortens a link.

### Client tests

- End-to-end tests live in `client/tests/e2e/` (config: `client/playwright.config.ts`).
- The config pins `locale: "en-GB"`.
- Specs import `test` and `expect` from `tests/e2e/fixtures.ts`, which fails a test when a request to another
  host gets no mock, along with the shared mocks (`api()`, `linkBody()`, `serveCaptcha()`...). The site is built
  with `BUILD_ENV` from `tests/e2e/environment.ts` (CAPTCHA on, analytics off, API on a `.test` host), never
  with the developer's `.env.local`.

## Working method

- The audit also covers changes to the Docker images, the CI or the proxy, and adds:
  - security: user-supplied URLs reaching a redirect; validation and size limits on API input; personal data
    in the logs;
  - performance: Doctrine queries run in loops or on every read, missing indexes, outbound I/O inside a
    request, missing cache on hot read paths;
  - technical quality: strict types, test coverage, consistency with `openapi.yaml`, `docs/PRODUCT.md` and
    `docs/DESIGN.md`.
- A full audit of a whole application is recorded in `docs/audits/<date>-<scope>.md`, with its follow-up in a
  worklog next to it.
- At the end of every development, run the `humanizer` skill over every text the change added or rewrote: the
  interface copy of both locales, the messages of the server, `docs/`, `SETUP.md`, the README, the descriptions
  of `openapi.yaml`, comments and doc blocks. Apply its edits, without changing what the text says, and commit
  them on their own.

## Commits

Batches for this project: CI, Docker, client, server, tests, dependencies.
