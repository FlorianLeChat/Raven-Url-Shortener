# In French

Les scénarios [k6](https://grafana.com/docs/k6/latest/) de ce dossier mesurent la tenue en charge de l'API, avec Docker uniquement.

> [!WARNING]
> Ne lancez pas ces tests sur une instance de production : ils peuvent la rendre indisponible. Évitez aussi le serveur de développement, ralenti par Xdebug : mesurez une instance déployée avec l'environnement `test`.

## Lancer un test

Créer le fichier `performance/.env.local` avec l'adresse de l'API et les clés décrites dans le [fichier `.env`](.env), puis lancer un scénario depuis la racine du dépôt :

```
docker compose -f compose.performance.yml run --rm -e RAVEN_PROFILE=load k6 run visits.js
```

| Scénario | Ce qu'il mesure | Charge normale | p95 maximal |
| --- | --- | --- | --- |
| `visits.js` | Les visites, dont la moitié sur un même lien | 50 par seconde | 300 ms |
| `passwords.js` | Les visites de liens protégés par un mot de passe | 2 par seconde | 1 000 ms |
| `creation.js` | La vérification d'un slug puis la création d'un lien | 5 par seconde | 500 ms |
| `management.js` | Les statistiques et la recherche de liens | 5 par seconde | 800 ms |

| `RAVEN_PROFILE` | Charge | Durée |
| --- | --- | --- |
| `smoke` (par défaut) | Un dixième de la charge normale | 30 s |
| `load` | La charge normale | 6 min 30 s |
| `stress` | Jusqu'à 8 fois la charge normale, par paliers | 9 min |
| `spike` | Un pic soudain à 10 fois la charge normale | 4 min 20 s |
| `soak` | La charge normale pendant une heure | 1 h 3 min |

`-e RAVEN_RATE=100` change la charge normale. Avec `-e RAVEN_TARGET_URL=<adresse>`, `creation.js` fait aussi contacter cette adresse par l'API : utilisez un site qui vous appartient.

## Fonctionnement

- Le débit est fixe : si l'API ralentit, les requêtes s'accumulent comme avec de vrais visiteurs.
- Un test échoue si 1 % des requêtes ou plus échouent, si le p95 (le temps de réponse que 95 % des requêtes ne dépassent pas) atteint son maximum ou si k6 abandonne des itérations (`dropped_iterations`), souvent parce que l'API est trop lente.
- Les échecs affichés donnent l'identifiant de la requête, à rechercher dans les journaux de l'API (`request_id`).
- À la fin, tous les liens dont le slug commence par `k6-raven-` sont supprimés : ne lancez pas deux tests en même temps sur la même instance.

## Suivre un test dans Grafana

Renseigner `K6_OTEL_HTTP_EXPORTER_ENDPOINT` dans `performance/.env.local`, puis ajouter `-o opentelemetry` après `k6 run`. k6 envoie ses mesures à un serveur [Prometheus](https://prometheus.io/docs/guides/opentelemetry/) (non fourni) démarré avec `--web.enable-otlp-receiver`. Elles commencent par `k6_` et portent l'étiquette `testid`, par exemple `visits-stress`.

# In English

The [k6](https://grafana.com/docs/k6/latest/) scenarios in this folder measure how the API holds under load, with Docker only.

> [!WARNING]
> Do not run these tests against a production instance: they can take it down. Avoid the development server too, which Xdebug slows down: measure an instance deployed with the `test` environment.

## Running a test

Create the `performance/.env.local` file with the API address and the keys described in the [`.env` file](.env), then run a scenario from the root of the repository:

```
docker compose -f compose.performance.yml run --rm -e RAVEN_PROFILE=load k6 run visits.js
```

| Scenario | What it measures | Normal load | Highest p95 |
| --- | --- | --- | --- |
| `visits.js` | Visits, half of them to the same link | 50 per second | 300 ms |
| `passwords.js` | Visits to password-protected links | 2 per second | 1,000 ms |
| `creation.js` | The check of a slug, then the creation of a link | 5 per second | 500 ms |
| `management.js` | Statistics and link search | 5 per second | 800 ms |

| `RAVEN_PROFILE` | Load | Duration |
| --- | --- | --- |
| `smoke` (default) | A tenth of the normal load | 30 s |
| `load` | The normal load | 6 min 30 s |
| `stress` | Up to 8 times the normal load, in steps | 9 min |
| `spike` | A sudden peak at 10 times the normal load | 4 min 20 s |
| `soak` | The normal load for an hour | 1 h 3 min |

`-e RAVEN_RATE=100` changes the normal load. With `-e RAVEN_TARGET_URL=<address>`, `creation.js` also makes the API request that address: use a site of your own.

## How it works

- The rate is fixed: if the API slows down, requests pile up as they would with real visitors.
- A test fails when 1% of the requests or more fail, when the p95 (the response time that 95% of the requests do not exceed) reaches its maximum, or when k6 drops iterations (`dropped_iterations`), often because the API is too slow.
- The failures printed give the request identifier, to look up in the API logs (`request_id`).
- At the end, every link whose slug starts with `k6-raven-` is deleted: do not run two tests at once against the same instance.

## Following a test in Grafana

Set `K6_OTEL_HTTP_EXPORTER_ENDPOINT` in `performance/.env.local`, then add `-o opentelemetry` after `k6 run`. k6 sends its metrics to a [Prometheus](https://prometheus.io/docs/guides/opentelemetry/) server (not provided) started with `--web.enable-otlp-receiver`. Their names start with `k6_` and they carry the `testid` label, such as `visits-stress`.
