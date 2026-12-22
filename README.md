# schemas

The schema registry of [personal-hub](https://github.com/tkotosz/personal-hub): every published
version of the platform's two APIs (admin and public), and the check that decides whether a new
one may go live. A platform service built with the [Turnout](https://turnout.readthedocs.io/)
framework.

personal-hub composes the gateways' supergraphs from the services that run (`bin/compose-schema`,
Federation composition). Before anything goes live it sends the result here as a **candidate**:

- the API schema of each variant, as clients see it, and every service's subgraph schema;
- the **known operations**: the services' MCP tool files and the registered public operations.

The check compares the candidate with the **live** version of each API:

- **changes**, each `breaking`, `dangerous` or `safe`: breaking and dangerous ones are
  webonyx/graphql-php's `BreakingChangesFinder` (a type, field, argument or enum value removed, a
  type changed, a required argument or input field added; an enum value or an optional argument
  added, …), safe ones are additions (types, fields) and new deprecations; an API that no service
  offers any more is breaking (`API_REMOVED`);
- **broken operations**: a known operation the live API answers and the candidate would not.

The **outcome** is `passed` without either; otherwise `refused`, or `accepted` when the caller
accepted breaking changes on purpose. When asked to publish and the outcome allows it, each API
that differs from its live version gets a new version (1, 2, …), naming the services whose
subgraph changed and listing its changes. Every check is kept, refused ones included. The rules,
in words: `features/check_a_candidate.feature`.

The gateways never ask the registry: personal-hub writes what passed to its `var/supergraph/`,
which the gateways read, so a registry that is down never takes the API down.

## The HTTP API

On the platform's network only, for the platform's composition. Every request carries the
owner's token (`Authorization: Bearer <OWNER_TOKEN>`, checked with `SERVICE_TOKEN_SECRET`, as
personal-hub's `contract/files.md` describes); anything else is `401`.

`POST /checks` checks a candidate:

```json
{
  "kind": "compose",
  "service": null,
  "publish": true,
  "acceptBreaking": false,
  "variants": {
    "admin": {
      "apiSchema": "type Query { … }",
      "subgraphs": [{ "service": "media", "sdl": "extend schema @link(…) …" }]
    },
    "public": null
  },
  "operations": [
    { "variant": "admin", "source": "mcp-tools/media.graphql", "document": "query MediaList @mcpTool(…) { … }" }
  ]
}
```

- `kind`: `compose` (the platform composing what runs) or `deploy` (a service about to be
  deployed: `service` names it; it never publishes).
- `variants.<variant>`: null when no service offers that API.

It answers `200` with the check, whatever its outcome:

```json
{
  "id": "01a2…",
  "kind": "compose",
  "service": null,
  "checkedAt": "2026-12-16T09:00:00.000Z",
  "outcome": "refused",
  "published": [],
  "changedServices": ["media"],
  "changes": [{ "variant": "admin", "level": "breaking", "kind": "FIELD_REMOVED", "message": "MediaEntry.rating was removed." }],
  "brokenOperations": [{ "variant": "admin", "source": "mcp-tools/media.graphql", "name": "MediaList", "message": "Cannot query field \"rating\" on type \"MediaEntry\"." }]
}
```

`published` lists the versions made (`variant`, `id`, `number`). A body that can't be read is
`400` (`{"error": "malformed", "message": …}`), an API schema that does not build `422`
(`invalid_schema`), a database that is down `503`.

`GET /live` answers the live version of each API with its subgraphs (`{"admin": {"id", "number",
"publishedAt", "subgraphs": [{"service", "sdl"}]}, "public": null}`): personal-hub's
`bin/schema-check` composes a service's new subgraph with them before a deploy.

## The admin API

`schemaVersions(variant, first, after)` and `schemaChecks(first, after)` on its admin subgraph,
newest first: the history, read only, through gateway-admin. Nothing there can check or publish.

## Checking it

```sh
make test       # Behat and PHPUnit, against a PostgreSQL of its own (no platform needed)
make lint       # PHPStan (level max, the layers) and PHPCS
make down       # stop the standalone PostgreSQL
```

## The image

`tkotosz/personal-hub-schemas:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/checks`, `/live`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `SERVICE_TOKEN_SECRET` | What the callers' identity tokens are checked with |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `schemas-traces` on the hub.

## Failed runs

A run where a step threw is kept as a file in `var/traces/`, on the volume `schemas-traces`
(personal-hub's `services/schemas.yaml`), without values. The log line of a step that threw names its run
(`runId`); personal-hub's `bin/run-fetch schemas <run id>` copies it from the server, and
`vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/schemas` shows it.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/` (candidates, checks, versions, the
outcome's rule), `src/Application/<UseCase>/` (`CheckCandidate`, `ReadLive`, `ListVersions`,
`ListChecks`), `src/Infrastructure/` (PostgreSQL, in memory, the graphql-php comparison), and the
ways in: `src/Presentation/Http/` (GraphQL, the HTTP API, health, metrics) and
`src/Presentation/Cli/` (`db:migrate`). The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`; the
layers and the conventions in `tests/Architecture/`.
