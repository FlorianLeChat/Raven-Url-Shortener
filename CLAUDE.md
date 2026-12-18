# CLAUDE.md

Raven Url Shortener is a URL shortener split into two applications: a SvelteKit 3 front-end in `client/` (Svelte 5 runes, TypeScript, `adapter-static`, Tailwind CSS 4, `flowbite-svelte`, Paraglide) and a Symfony 7.4 REST API in `server/` (PHP 8.4+, Doctrine, PostgreSQL, Valkey). In production, GitLab CI builds the client and publishes it on GitLab Pages, the server runs in Docker, and its image ships the OpenAPI documentation as a static page built with Redocly CLI and served at `/docs`. The code is hosted on a private GitLab instance; GitHub is a mirror.

## Environment

- Local PHP is Windows PHP 8.5 with no coverage driver (no Xdebug, no PCOV). Docker is not installed. GitLab CI (`.gitlab/.gitlab-ci.yml`) runs PHP 8.4 with Xdebug and is the reference for coverage.
- `ENVIRONMENT` (`server/.env`) names the deployment: `production` and `test` run the Symfony `prod` environment, `development` the `dev` one. The tests use `phpunit`, the Symfony `test` environment: SQLite (`server/var/data.db`), loading `.env` and the values of `phpunit.xml` (the test `ENCRYPTION_KEY`), never `.env.local`.
- The client is prerendered by `adapter-static`: nothing in it may require a server at runtime, and there is no `+page.server.ts`. Its environment variables are `PUBLIC_` prefixed, imported from `$app/env/public` and inlined at build time, so changing one means rebuilding and redeploying the GitLab Pages site.
- Never run `composer update` or `composer require` without `--no-plugins`: Symfony Flex then applies recipes and creates or rewrites files (`compose.yaml`, `.env.*`, `config/bundles.php`, `<env>` variables in `phpunit.xml`, auto-scripts in `composer.json`...). To refresh only the lock hash, run `composer update --lock --no-plugins`.

## Quality checks

The Husky hooks (`.husky/`) run these; run them before committing and fix every error:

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

PhpStorm also runs EA Extended and SonarLint inspections. Code must be free of their warnings: unused imports, redundant `static` in a `final` class, polymorphic calls on an interface, non-complementary `??` operands.

## Server layers

`server/src/` follows Action-Domain-Responder. The domain depends on no other layer: the actions and the responders use it, and the infrastructure implements its ports.

- `Action/<Resource>/`: one invokable `<Verb><Resource>Action` per endpoint, with its `#[Route]` on the class. It receives the request DTO (`Action/Request/`) and the `Caller`, calls one domain service and hands the result to a responder. It holds no business rule and builds no body.
- `Domain/<Module>/` (`Shared`, `Link`, `Report`, `AccessKey`): entities, factories, services, value objects and exceptions. The domain knows nothing of HTTP. It throws a subclass of `Domain/Shared/DomainException`, which carries a translation key and its parameters, and never translates the message itself. It reaches anything outside, such as storage, network, hashing, caches or mail, through an interface in its `Port/` folder. The only libraries it may use are the validator, the Doctrine mapping and Symfony Uid.
- `Responder/`: turns a domain result into a response (status, headers, body) and a domain exception into an error response. `DomainExceptionMapper` holds the table from exception to status, `ErrorResponder` builds the error body, `MessageTranslator` translates the messages of the domain (for the console too) and `LinkNormalizer` builds the shape of a link.
- `Infrastructure/<Use>/` (`Http`, `Security`, `Persistence`, `Messaging`, `Mailer`, `Console`, `Logging`, `Validator`): the adapters of the ports and everything bound to a technology. Autowiring binds each port to its single adapter. The Doctrine adapters live in `Persistence/Repository/`. An `#[ORM\Entity]` attribute never names its repository.
- Responders, value resolvers and adapters keep no per-request state, since FrankenPHP workers reuse them across requests.

## Server tests

- Server tests live in `server/tests/` and mirror `src/` (`Action`, `Domain`, `Responder`, `Infrastructure`); a domain service is tested against doubles of its ports from `tests/Mock/`. Action tests reload the fixtures in `setUp()` with `loadFixtures()` from `tests/TestHelperTrait.php` and call the API through `KernelBrowser`.
- Tests never touch the network. In the `test` environment, `config/packages/framework.php` replaces the HTTP client with `tests/Mock/HttpClientResponseFactory`: the host of the checked URL picks the scenario (unreachable, 404, blocked by a firewall), any other host answers 200. Elsewhere, `config/services.php` wraps the HTTP client in `NoPrivateNetworkHttpClient`.
- **100% line coverage of `server/src/` is a requirement, for the existing code and every future development.** A change to `src/` ships with the tests that keep it at 100%, in the same commit or the tests commit of the same batch. `src/Infrastructure/Persistence/Fixture` is excluded in `phpunit.xml`: the fixtures run in a child process, out of reach of the coverage driver.
- `@codeCoverageIgnoreStart`/`End` is only for a block no request can reach, with a comment giving the reason.
- Nothing in `src/` knows the suite exists: no test mode, no branch taken only under test. Test doubles live in `tests/Mock/` and are wired from `config/` for the `test` environment.
- Add tests sparingly: before writing a new test method, extend the one that already reaches the same state. A test that only proves the framework works, or repeats the case above it, is deleted rather than kept for the count.
- Assertions are called as `self::assertX()`. Mock builders stay on `$this` (`$this->once()`, `$this->exactly()`, `$this->createMock()`). In a `final` class, use `self::` instead of `static::`.

## Logging

- The server writes one daily file in `server/logs/` (31 days), on the `app` channel, at the level of `LOG_LEVEL`: `info` in production, `debug` to diagnose. `RequestLogSubscriber` writes one summary line per request (`info` below 400, `warning` for 4xx, `error` for 5xx) and, at `debug`, the sanitized request and response bodies; `QueryLogMiddleware` writes the SQL log. Do not add per-method trace lines.
- Levels: `debug` for detail, `info` for a normal event, `warning` for a refused or failed input or an unreachable third party, `error` for a failure of the API, `critical` for what must wake the administrator (it sends an email in production).
- `ContextSanitizerProcessor` passes every context value of every record through `LogSanitizer::value()`, so a value is handed to the logger as it is: no `LogSanitizer::value()` or `text()` call at the call site. It masks secrets by key, partially masks email addresses and reduces URLs to their host. A request or response body still goes through `LogSanitizer::body()`, and a log message built from a runtime value through `LogSanitizer::text()`.
- Every record of a request carries `extra.request_id`, the identifier returned in `X-RVN-Request-Id` and in the `requestId` of the error bodies; a console command carries `extra.run_id`. The credential of the request (`extra.credential`, `extra.credential_status`) comes from `Credential::record()`.
- Never log a key, a password, a secret, a hash, a full email address, a full IP address (anonymize it with `IpUtils::anonymize()`) or the path and query of an outbound URL (log its host).

## Code style

- Follow `.editorconfig`: LF line endings, 4 spaces, a final newline and lines of 120 characters at most.
- Server: PSR-12, checked by PHP CS Fixer (`server/.php-cs-fixer.dist.php`). Use type casts (`(int)`) rather than `intval()`.
- Client, checked by ESLint (`client/eslint.config.mjs`: `typescript-eslint` strict and stylistic, `@stylistic`, `eslint-plugin-svelte`) and Prettier (`prettier-plugin-svelte`, `prettier-plugin-tailwindcss`), so write it by hand rather than discover it through a failed commit:
  - 4 space indentation, **double quotes everywhere** (TypeScript and markup attributes), semicolons always, no trailing comma, ever;
  - Allman braces (opening brace on its own line);
  - spaces inside parentheses, brackets, computed properties and template placeholders: `foo( bar )`, `[ "a", "b" ]`, `record[ key ]`, `` `${ value }` ``;
  - arrow function parameters always in parentheses: `( value ) => ...`;
  - `type` rather than `interface`.
- Client functions: every standalone function is an arrow function, `const name = ( args ): Return => ...`, exported or not. Class methods keep the regular method syntax. No `function` declaration.
- Client modules import from `src/lib/` through the `#lib` subpath import, always with the extension (`#lib/components/link/LinkForm.svelte`, `#lib/locales/messages.js`), and a neighbour relatively (`./LinkCard.svelte`).
- Clarity over shortcuts: extract a long expression or a complex condition into a named constant, a named boolean beats a clever condition. A regular expression lives in a named constant, never inline inside a call.
- `use` and `import` statements are ordered as a staircase by line length, shortest first, type imports included and whatever the module they come from. A statement spanning several lines counts as a whole and sinks to the bottom. Equal lengths keep their order. A blank line starts a new staircase. A side effect import (`import "../app.css";`) stays at the top of its block, since its position decides when it runs. The same rule applies to dependency lists in `composer.json` and `package.json`.
- Write the straight apostrophe `'` and three dots `...`, never `’` or `…`.
- Translation keys are sorted alphabetically (plain byte order, as `strcmp`), at every nesting level and in every locale: `server/locales/*.php` and `client/locales/*.json`. A new key goes to its sorted place, never at the end.
- Code identifiers are in English.
- A suppression comment (`@SuppressWarnings`, `svelte-ignore`, `eslint-disable`, `@ts-ignore`, `@ts-expect-error`), or a rule switched off in a config to the same end, is only allowed when a third-party API imposes the name. Otherwise, change the code the warning describes: an accessibility warning is a description of the markup, so the markup changes.
- `npm run format` (Prettier) rewrites every file it disagrees with: use it only on a file you rewrote, not on a small edit.

## Comments and doc blocks

- Comments, PHPDoc and JSDoc are written in **English**.
- Every class, interface, trait, enum, exported function, class member and Svelte component gets a doc block saying what it is for (a component's JSDoc sits at the top of its `<script>`). Every method gets one too, with `@param`, `@return`/`@returns` and `@throws` where they add something the signature does not say, except the plain getters and setters of an entity, the constructors that only receive injected services, and the test methods and PHPUnit hooks (`setUp()`), whose name already says what they do. A non-exported helper gets one when its intent is not obvious from its name. A comment describes what the code is for and why, not how each line does it.
- Every PHPDoc or JSDoc block Claude writes ends with `@author Claude`.
- Documentation lives in the doc block of the class, function or method. **No inline comment** (`//`, `/* */` inside a body or a style block) is written beside the lines of a change or a fix to explain it: when a decision needs recording, it goes in the doc block of the enclosing declaration. The one exception is a technical trap, a line that looks wrong or useless and would be "fixed" into a bug without its comment (the `NoPrivateNetworkHttpClient` decoration in `config/services.php`).
- **No HTML comment** (`<!-- -->`) exists anywhere in the Svelte markup, technical traps included: a reason that matters goes in the JSDoc of the script behind it.
- A change that alters what a doc block or an existing comment describes updates it in the same commit. A non-obvious method that gains a responsibility gets a doc block. A comment that would stay true whatever the code becomes, or that drifted from it, is worse than none.
- Do not add comments that repeat the code or narrate a change ("now", "used to", "fixed"): the git history owns that. Commented out code goes.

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

- Every text shown to the user goes through Paraglide, page copy, labels, button text, error messages, `aria-label` and `alt` text included: add the message to `client/locales/en.json` (the base locale) **and** `client/locales/fr.json`, at its alphabetical place in both files, and call it through `import * as m from "#lib/locales/messages.js"` (`m.my_key()`). Never hardcode a sentence in a component, a state class or a utility.
- `src/lib/locales/` is generated by the Paraglide Vite plugin, gitignored and never edited by hand.
- Message ids are `snake_case`, prefixed by the area that owns them (`link_form_submit`, `common_cancel` for a text repeated verbatim in several places).
- Two states of one control are two messages, chosen by a ternary in the component, not one message with a boolean parameter. Counted nouns do not use ICU plural syntax, which the message-format plugin does not parse: write a `..._one` and `..._other` pair and pick one with `Intl.PluralRules`.
- A layer below the interface (a utility, an API call) returns or throws a machine-readable code, never a sentence; the component maps the code to a message. An error body of the API carries a message already translated by the server: show it rather than mapping it again.
- The locale strategy is set in `client/vite.config.ts`. The prerendered page carries the base locale, and the client switches to the reader's locale on hydration; date and number formatting read the locale through `getLocale()` from `#lib/locales/runtime.js`, never a fixed tag.
- New words that trip the spell checker go in `client/.cspell.json`.

### Svelte 5

- Runes only: `$state`, `$derived`, `$derived.by`, `$effect`, `$props`, `$bindable`. No `export let`, no `$:`, no `writable` store, no `$store` autosubscription.
- Read the page with `page` from `$app/state`, not `$app/stores`.
- Shared state lives in `src/lib/state/*.svelte.ts` as a class holding `$state` fields, exported as a singleton.
- An effect that only writes values derived from others is a smell: reach for `$derived` first.
- Never touch `localStorage`, `document` or `window` while rendering: only from `$effect` or `onMount`, or behind `browser` from `$app/env`. Prerendered output never contains data read from the browser.

### Components and markup

- Components live in `client/src/lib/components/<domain>/`, one responsibility each, with a PascalCase filename (`LinkForm.svelte`). Split a file when a section gains its own logic or it grows past roughly two hundred lines. A presentation detail used by several components (an icon, a colour, a list of options) belongs in `src/lib/config/`, not repeated in markup.
- Route files (`+page.svelte`, `+layout.svelte`, `+page.ts`...) stay thin: they load data and compose components, and any logic of their own moves into a component or `src/lib/`.
- Use the element that carries the meaning (`<main>`, `<nav>` with an `aria-label`, `<header>`, `<section>`, `<article>`, `<footer>`, `<time>`, `<output>`, `<ul>`, `<dl>`...), `<button>` for actions and `<a>` for navigation. A `<div>` is for layout only. Every interactive control without visible text needs an `aria-label`, an icon beside a visible label is `aria-hidden`, and the keyboard reaches everything the pointer does. Keep contrast at WCAG AA.
- Internal navigation goes through `resolve()` from `$app/paths` and static files through `asset()`, never a literal absolute path: the pages use relative paths, so the site works both at the root of its domain and under the project path of GitLab Pages.
- A URL that comes from the API or the reader (the target of a short link above all) is validated as `http:` or `https:` before it reaches an `href` or a `src`. No `{@html}`, `innerHTML` or `eval` on such data.

### Flowbite

- Every interface element that `flowbite-svelte` provides comes from it: buttons, fields, alerts, toasts, dialogs, badges, tooltips, cards, the footer, typography (headings, paragraphs, lists, links) and the other controls. This holds for new code and for every existing file a change touches: a hand-written equivalent met on the way is replaced in the same change. Write markup by hand only for layout, or for an element the library lacks, and say which one in the component's JSDoc. Import by subpath, `flowbite-svelte/Button.svelte`, never from the package root, which is a barrel over the whole library.
- Its built-in accessible names are in English ("Close", "Breadcrumb"...): pass a translated one explicitly, and where the component gives no way to, render your own control instead (a `Modal` with `dismissable={false}`).
- Tailwind does not scan `node_modules` on its own: `src/app.css` lists the `flowbite-svelte` folders to scan, so a new component means adding its folder or it renders unstyled.
- Anything heavy and optional (an editor, a chart, a QR code generator) is loaded with a dynamic `import()`, never on the path of a reader who only shortens a link.

### Client tests

- End-to-end tests live in `client/tests/e2e/` (config: `client/playwright.config.ts`). Playwright's own `webServer` builds and serves the site: never start a server for them by hand.
- `npm run test` needs no permission and runs **headless only**: never pass `--headed`, `--ui` or `--debug`, which would open a browser in front of the user. The report lands in `playwright-report/`, traces and screenshots in `test-results/`.
- **The end-to-end suite runs once, at the very end of a development**, after every batch is written (and committed, when commits were asked for), never between the steps: the other checks cover the steps. A failure it finds is fixed, then the suite runs again.
- **Every change to what a reader sees or does updates the matching spec in the same commit**; a new page, form or shortcut without a spec is unfinished.
- Add tests sparingly: every test runs on every project of the config. Before writing a new `test(...)`, extend the one that already reaches the same page in the same state. A spec that asserts nothing a component could break, repeats the case above it or only proves the framework works is deleted rather than kept for the count. Never force a viewport with `setViewportSize`: branch on `isMobile` when a behaviour really differs.
- Assert on the English strings (the config pins `locale: "en-GB"`), through accessible queries (`getByRole`, `getByLabel`, `getByText`) rather than CSS selectors.
- Mock every call to the API or a third party with `page.route()`. No spec ever reaches a real host, and nothing in `client/src/` knows the suite exists.
- Specs import `test` and `expect` from `tests/e2e/fixtures.ts`, which fails a test when a request to another host gets no mock, along with the shared mocks (`api()`, `linkBody()`, `serveCaptcha()`...). The site is built with `BUILD_ENV` from `tests/e2e/environment.ts` (CAPTCHA on, analytics off, API on a `.test` host), never with the developer's `.env.local`.

### Dev server

**Never start a dev or preview server**, through `npm run dev`, `npm run preview` or `preview_start`: the user runs it. A client change is verified with `npm run check`, `npm run lint`, `npm run build` and the headless `npm run test`; ask first if a running preview is genuinely needed.

## Working method

- For a change spanning several files, agree on a plan with the user before writing code. A typo, a one-line fix or a copy change goes straight to the edit.
- Before calling a change finished, reread the diff and remove what it leaves behind:
  - dead code: a helper nothing calls, an export used only inside its module (drop the `export` keyword), a store member no component reads, a CSS class no markup carries, a branch that can no longer be reached, a translation key no component reads (delete it from both locales). Unfinished features kept on purpose are the exception: ask before deleting code that looks dead but may be one, and name it under Tests once confirmed;
  - duplication: a literal repeated beside the config or constant that already holds it;
  - comments that fail the rules above;
  - accessibility regressions on anything touched;
  - tests the change made redundant.
- Every new development (feature, endpoint, route, dependency, change to the Docker images, the CI or the proxy) ends with a read-only audit on three axes, reported in the reply with `file:line`, severity and whether each finding is proven or suspected, even when nothing is wrong:
  - security: user-supplied URLs reaching a redirect, an `href` or a `src`; `{@html}` and other HTML sinks; validation and size limits on API input; secrets and who can read them; personal data in the logs; new third-party scripts or origins; `composer audit` and `npm audit --omit=dev`;
  - performance: Doctrine queries run in loops or on every read, missing indexes, outbound I/O inside a request, missing cache on hot read paths, chunk sizes from `npm run build` compared with the previous build (anything lazy that became eager), effects re-running on every keystroke;
  - technical quality: dead code, duplication, strict types, test coverage, consistency with `openapi.yaml`, `docs/PRODUCT.md` and `docs/DESIGN.md`;
  - method: prove a finding through the real code path (a PHPUnit test, a Playwright spec, the build, a request, a measurement), not on a copy of the logic.
- A full audit of a whole application is recorded in `docs/audits/<date>-<scope>.md`, with its follow-up in a worklog next to it.
- Fix what the change introduced. Report the rest instead of widening the change; a fix found by the audit is a commit of its own.
- At the end of every development, run the `humanizer` skill over every text the change added or rewrote: the interface copy of both locales, the messages of the server, `docs/`, `SETUP.md`, the README, the descriptions of `openapi.yaml`, comments and doc blocks. Apply its edits, without changing what the text says, and commit them on their own.

## Commits

- Conventional Commits, checked by commitlint: `type(scope): description`, in English and lowercase, with no trailing period.
- Commit only when asked, and never push without an explicit request.
- Split large work into separate commits by batch (for example CI, Docker, client, server, tests, dependencies), each one coherent and passing the quality checks on its own.
- End the message with the `Co-Authored-By` line of the model in use.
