# schemas: personal-hub's schema registry, built with Turnout

See `README.md` for what it does, how it is laid out, run and checked. It is a **platform
service** that personal-hub runs. It meets personal-hub's service contract
(its `docs/architecture.md`, section 7, and `contract/`); `make contract-verify` in
personal-hub checks it. `make test` and `make lint` run in containers on their own (a PostgreSQL of
its own, ports 59400-59499).

**This repository builds a Docker image and knows nothing of where or how it runs.** What the image accepts is
in the README ("The image"): keep it in step with the code. Which version runs, with which settings,
containers, labels and volumes, is decided in personal-hub (`services/schemas.yaml`), and so is running this
checkout on the local hub (there: `make dev service=schemas`).

**A release** is a GitHub release `vX.Y.Z` on `main` (`gh release create v1.2.3 --generate-notes`): it runs the
checks and publishes `tkotosz/personal-hub-schemas:X.Y.Z`, once; the tag is the only version. Its notes say
when a release needs a new setting, container or event label, which then changes in personal-hub with the version.

- What it decides is the feature's (`features/check_a_candidate.feature`): a candidate with a
  breaking change, or one that breaks a known operation, is refused unless breaking changes are
  accepted; publishing makes a new version of each API that changed. The comparison itself is
  webonyx/graphql-php's (`src/Infrastructure/GraphQL/GraphQLComparison.php`: its
  `BreakingChangesFinder`, the safe additions found there, operations validated without the
  directive and unused-fragment rules); the application tests use it, not a stand-in.
- Two ways in over HTTP: the admin subgraph (`src/Presentation/Http/GraphQL/`, the history, read
  only) and the composition's HTTP API (`src/Presentation/Http/Checks/`, `Live/`: `POST /checks`,
  `GET /live`, the owner's token only, `Callers`). Nothing through the gateways can publish.
- The service publishes and consumes no events and has no tools for Claude: no worker, no
  outbox, no broker connection. A change that needs events takes them from the service template
  (`personal-hub-turnout-starter`) on purpose; tools come with the admin app's screens.
- Runs: the runs where a step threw are kept in `var/traces/` (`Traces`: no values, 200 a
  pipeline), a named volume in production (`schemas-traces`); every run and stage is a span
  (`Spans`, the container's `Observer`), nested in the request's span; the kernel's log line for a
  step that threw carries `runId` beside `traceId`. The tests keep no runs (`TestContainer`:
  `Traces => null`).
- The labels describe the service to the platform (personal-hub `contract/labels.md`); they are in
  personal-hub's `services/schemas.yaml`.

- Layers: `src/Domain/` (the model, the interfaces of what it needs), `src/Application/<UseCase>/`
  (a use case: a command in, a domain result or domain errors out; `Data/`, `Component/`,
  `Error/`, and `ReadModel/` for one that only reads), `src/Infrastructure/` (adapters of the
  domain's interfaces and of the read models, listed in the adapters' phpat rule), and the ways in,
  `src/Presentation/Http/` and `src/Presentation/Cli/`. Dependencies point inward, checked by
  PHPStan (`tests/Architecture/Layers.php`, phpat): what the inner layers may use is listed;
  a package or PHP class a layer needs is added there, on purpose.
- The application over HTTP is one pipeline (`src/Presentation/Http/Api.php`): endpoints named in
  `Pipeline::choose(...)` by class, listed by hand, then what is left answered. Nothing is found
  by scanning: an endpoint answers requests only once `Api` names it. Console commands are listed
  by hand in `src/Presentation/Cli/Cli.php`.
- An endpoint, a use case, a command, and a flow several share, is a class making its pipeline:
  the flow returned by `__invoke()`, its `@return` naming the errors it can give, its steps named
  by class (`->pipe(KeepCheck::class)`). The kernel has the container make every class named; a
  class's dependencies go in its own constructor, never passed along.
- A console command is marked `#[Command('group:name', …)]`: from its input class (constructor
  parameters marked `#[Argument]` / `#[Option]`) to an `Outcome`, every error answered
  (`SomethingBroke` last).
- Steps are small classes with typed `__invoke()`. A domain error is a value returned, never an
  exception thrown.
- A value with a rule is a value object (`Sdl`: a private constructor, `from()` giving the
  value or a domain error, `asString()`, `equals()`); what holds one holds a valid one. Every
  dependency is required: no optional constructor argument with a default object.
- PHP's functions that fail by returning `false` are called as their `Safe\` versions
  (`use function Safe\fopen;`); PHPStan reports one that isn't. An adapter catches Safe's
  exceptions and throws what its interface promises. Where `false` is an answer, PHP's own
  function stays, the rule silenced on that line with the reason.
- The container builds classes from their constructors. `config/services.php` defines only what
  it can't build: an interface's class, a class built from settings.
- Tests, five kinds, one example of each to copy (README "Testing"):
  - business rules only as scenarios in `features/` (Behat, the `application` suite: the use
    cases on the application's container with the in-memory adapters, `tests/TestContainer.php`),
    in the business's words; one feature and one context per use case (`tests/Application/`),
    shared contexts for steps more than one feature uses, the last use case's result in
    `LastResult`, every context listed in `behat.php`; no base contexts; contexts take services as
    typed step or constructor parameters (Behat autowires them; no container lookups in steps),
    check with `webmozart/assert`;
  - unit tests (`tests/Unit/`) for a component's edges;
  - a port test for each endpoint and command (`tests/Ports/`): the translation only, the use
    case replaced by a stand-in (`StandIn::giving(...)`, `Pipelines::with([UseCase::class => ...])`):
    the command it received, and each result and error answered;
  - a contract test for each interface the application tests fake (`tests/Contract/`): the same
    cases for the in-memory and the real adapter, through a data provider;
  - end to end (`tests/EndToEnd/`): a few, through the booted kernel.
  A behavior is tested at one level only. The conventions are tested too
  (`tests/Architecture/ConventionsTest.php`, PHPUnit): every context is listed in `behat.php`,
  every endpoint is named in `Api` and every command in `Cli`; a failure names the line to write.
  A service that drops a convention deletes its test.
- `composer.lock` is committed. CI (`.github/workflows/ci.yml`) installs from it and audits it
  (`composer audit --locked`), weekly too. Composer runs on the host (it needs git for the VCS
  repositories): `composer require …
  --ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-pdo_pgsql`.
- Check every change with `make test` (Behat, PHPUnit) and `make lint` (PHPStan level max,
  strict rules, the layers; PHPCS: PSR-12, and classes imported with `use`, root-namespace ones
  too: `use RuntimeException;`, never `\RuntimeException`; `vendor/bin/phpcbf` fixes what it
  reports, long lines are wrapped by hand).

## Finding your way

Read the service's shape and its runs as text before opening files (`vendor/bin/turnout`, on the
host after `composer install`, or in the dev container: `docker compose -f compose.dev.yaml run
--rm schemas-dev vendor/bin/turnout …`; on the host, PHP warns that the opentelemetry extension is
missing: harmless here):

- `vendor/bin/turnout map`: every route and console command, one block each: its stages with
  their file and line, the errors each stage gives, what answers them, and `⚡` on a stage that may
  throw. `turnout map <text>` shows only the routes and commands whose name, path or class holds
  the text; `--no-files` leaves the files out. The GraphQL endpoint is one route: the use cases its
  resolvers run are in `src/Presentation/Http/GraphQL/AdminSubgraph.php`.
- `vendor/bin/turnout runs`: the runs kept in `var/traces/`, newest first, one line each: when,
  the label, the outcome (a value, which error, or broken) and the stage that broke. `--failed`
  shows the failed runs only.
- `vendor/bin/turnout run <id>`: one run, stage by stage, nested stages indented, each with its
  rail and its time, and where a stage threw, the exception with its file and line. Production
  keeps no values.
- `runs` and `run` take `--traces <folder>` for runs copied from elsewhere: production's, copied
  by personal-hub's `bin/run-fetch schemas`. A log line's `runId` names the run.
- `vendor/bin/turnout view`: the same on boards, in the browser, for a person to look at.

## Pitfalls

Each with what to do instead. Add one when you find it; one fixed in Turnout or the SDK leaves the
list.

- List cursors: the SDK's `Connection::encodeCursor()` / `decodeCursor()` hold an id (a UUID),
  as the versions and checks page by id (the store orders by number, or by time then id). A list paged by offset writes and reads its own cursor (the
  offset, base64; bills' and matters' `Arguments::cursor()` / `paging()`): `decodeCursor()`
  refuses an offset, and every `after` would give the first page again.
- Behat: one step text has one definition, whatever its keyword. A method marked `#[Given]` and
  `#[When]` with the same text is defined twice and fails every scenario; give it one of them, or
  two different texts ("the owner corrected", "the owner corrects").
- PHPStan reads no `@param` PHPDoc on an arrow function, so a handler typed there loses what the
  PHPDoc said (`Invalid<InvalidName>` read as `Invalid`). A handler taking `Invalid<X>`, or
  anything only PHPDoc can say, is a class with a typed `__invoke()`, or a named function.
- `Pipeline::validateAll()` gives each part's value with its type widened: a part giving a
  `non-empty-string` arrives as `string`. The step after it takes the wider type, and checks the
  value again where the narrower one matters (a value object's `from()`).
- graphql-php lists a built-in scalar (`Int`, `Float`, …) in a schema only while a field uses
  it, so its finder calls one no longer used "removed". `GraphQLComparison` leaves those out (a
  client can't name a type no field has) and never lists one as added.
- The container builds a use case's steps when `Pipelines::run()` resolves it, before its run
  starts: a dependency that can't be built (the database not there when `PDO` is made) throws from
  `Pipelines::run()`, and no run of the use case is kept. Over HTTP the request's run is kept (the
  GraphQL stage broke).
