# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.5.0] - 2026-12-13

- SQLite is the default for new database configurations and supports migrations, transactions,
  and limited writes using a verified row identity, including composite primary keys.
- **Upgrading from 0.4:** set the driver explicitly for existing connections. Omnitrix does
  not convert existing data or silently interpret a server database name as a SQLite file.
- Failed PDO statements are evicted from the connection's cache so the same SQL can run
  successfully after a constraint error. No runtime changes since `0.5.0-beta.2`.

## [0.5.0-beta.2] - 2026-12-13

- Discard a cached PDO statement when it fails. On SQLite, a valid insert after a foreign-key
  violation can now reuse the same SQL on the same connection and in the same transaction,
  without failing with `SQLITE_MISUSE` (21). The original constraint error is still reported.

## [0.5.0-beta] - 2026-12-13

- SQLite driver, query/schema support and transactional migrations. SQLite is now the default for an empty database configuration. Existing driverless database names or server settings require an explicit driver.
- Bounded SQLite updates and deletes select a verified row identity. This includes composite primary keys; if rows cannot be distinguished safely the write is rejected.

## [0.4.0] - 2026-11-23

Upgrade notes from 0.3: see Reference → Versioning and upgrades in the documentation.

### Added

- **File uploads**: `$request->file()`, `allFiles()`, `hasFile()` with `UploadedFile` (type and
  extension detected from the contents, `store()` / `storeAs()` with random names); validation
  rules `file`, `image` (no SVG), `mimes`, `mimetypes`, sizes in kilobytes.
- **File storage**: `Storage` facade and `Contracts\Filesystem` over named disks: `local`,
  `s3` (SigV4, S3-compatible services, multipart uploads, presigned URLs) and `memory`
  (`Storage::fake()` with assertions); `StorageRoutes` serves the public disk and signed temporary
  links with sandboxing headers.
- **Maintenance mode**: `php omnitrix down` (message, `Retry-After`, bypass secret, allowed IPs)
  and `up`; 503 for every path before routing, health checks and metrics exempt; file or Redis
  state (all servers at once); `queue:work` pauses while down unless `--force`.
- `HttpKernel::beforeRouting()` for checks that answer before a route is matched.

### Changed

- Signed and named route URLs keep `/` in parameters whose pattern accepts it (`{path:.+}`)
  instead of encoding it as `%2F`, which many proxies reject.
- Presence channels never send a member their own `presence.joined` (it depended on timing).
- PHPUnit 13 is used where available (PHP 8.4+); `x.0-dev` is aliased `0.4.x-dev`.

## [0.3.0] - 2026-11-21

First stable release of 0.3 (0.3.0-beta.1 had the same changes). Upgrade notes from 0.2: see
Reference → Versioning and upgrades in the documentation.

### Added

- Row and query cache follow **triggers**: writes to a table whose triggers write to cached tables
  (directly, through nested triggers or foreign-key cascades) mark those tables for the write and
  retire all their entries on commit. Triggers calling procedures retire every cached table.
- `/metrics` reports the pool and cache statistics of every worker, not only the worker that
  served the scrape.
- **Redis Cluster** (`redis.cluster` seed nodes): client, cache, queue (per-queue hash tag), rate
  limiter and the database row/query cache (per-table hash tag, restart check per node).
- MySQL 8.4 LTS in CI next to 8.0.
- **PostgreSQL** driver (`driver => 'pgsql'`) on OpenSwoole's coroutine PostgreSQL client (OpenSwoole
  built `--with-postgres`; pdo_pgsql would block the worker): query builder (identity keys through `RETURNING`,
  `UPDATE`/`DELETE` with `ORDER BY`/`LIMIT` through `ctid`), schema builder and migrations (each
  migration runs in a transaction), `migrate` creating a missing database, error classification by
  SQLSTATE, `statement_timeout`, and the row/query cache (foreign keys, PL/pgSQL triggers, text
  tags for deterministic collations). `insertGetId()` takes the key column (default `id`).

- **Events**: `Event` facade and `$app->listen()` / `events.listen`; listeners by class, parent class,
  interface or name with wildcards; priorities; queued listeners (`ShouldQueue`, run by
  `queue:work`); `ShouldDispatchAfterCommit`; model events (`creating` … `deleted`, observers,
  cancelling); `Event::fake()`; `make:event`, `make:listener`.
- **Task scheduling**: `$app->schedule()` with callbacks, queued jobs and console commands; cron
  expressions and frequency helpers, time zones, `when`/`skip`, `withoutOverlapping()` and
  `onOneServer()` (Redis locks); `schedule:run`, `schedule:work`, `schedule:list`.
- **Contracts** (`Omnitrix\Contracts`): `Hasher`, `Encrypter`, `EventDispatcher`, `UrlGenerator`,
  `Gate`, `Mailer`, `Broadcaster`, `Guard`, `SessionHandler`, `Authenticatable`, `MustVerifyEmail`;
  services are registered under their contracts.
- **Broadcasting**: `ShouldBroadcast` events, `Broadcast` facade, `redis`/`log`/`null` broadcasters,
  public, private and presence channels authorized with `$app->broadcastChannel()`, and a
  Server-Sent Events endpoint (`BroadcastRoutes::register()`) delivering across workers and servers.
- **Factories**: `Factory` (definition, `count`, `state`, `sequence`, `for`, `has`, `afterMaking`,
  `afterCreating`, `make`, `create`, `raw`), `HasFactory`, a built-in fake-data generator
  (`unique()`, seeding); `make:factory`.
- **E-mail verification** (`MustVerifyEmail`, signed expiring links, `EnsureEmailIsVerified`,
  `Verified` event) and **password reset** (`Password` broker with hashed single-use tokens,
  throttling, configurable link URL, `PasswordReset` event); `AuthRoutes::verification()` and
  `AuthRoutes::passwordReset()` JSON endpoints.
- **Notifications**: `Notification` classes with `mail` and `database` channels, `Notifiable` trait
  (`notify()`, `notifications()`, `unreadNotifications()`, `markAsRead()`), anonymous recipients,
  queued notifications (recipients reloaded by key in the worker), `Notification::fake()`.
- **Authorization**: `Gate` facade with abilities and model policies (`before`/`after` hooks, guests
  through nullable parameters, `AuthorizationResponse` with messages and `denyAsNotFound()`),
  `$app->define()` / `$app->policy()` / `auth.policies`, `Can` middleware, `Authorizable` trait.
- **Authentication**: `Auth` facade and `Authenticate` middleware; token guard with personal access
  tokens (`HasApiTokens::createToken()`, hashed, abilities, expiry, `last_used_at`) and session guard
  (`attempt`, `login`, `logout`, remember-me, session regeneration); `Authenticatable` contract and
  trait; `hashed` model cast; outdated hashes upgraded at login. `Request::current()` and
  `CookieJar` (cookies queued for the current response).
- **Mail**: `Mail` facade, mailables (`send`, `queue` through `queue:work`), messages with text,
  HTML, attachments, cc/bcc; SMTP on coroutine sockets (STARTTLS/TLS, AUTH PLAIN/LOGIN), `log` and
  `array` transports; `Mail::fake()`.
- **Sessions**: `StartSession` middleware, `Session` facade (attributes, flash data, regenerate,
  invalidate), drivers `redis`, `cookie` (encrypted) and `array`; **CSRF** protection
  (`VerifyCsrfToken`, `XSRF-TOKEN` cookie, bearer requests exempt); **encrypted cookies**
  (`EncryptCookies`).
- **URLs**: `URL::to()`, `URL::route()` (named routes, pattern-checked parameters) and signed URLs
  (`signedRoute`, `temporarySignedRoute`, `ValidateSignature` middleware); `app.url`.
- **Named rate limiters**: `$app->rateLimiter('api', fn (Request $r) => Limit::perMinute(60)->by(…))`,
  `Throttle::using('api')`, several limits per limiter, custom responses; `RateLimiter` facade
  (`attempt`, `tooManyAttempts`, `hit`, `remaining`, `availableIn`, `clear`); `rate_limit` config.
  `RateLimiterInterface` gains `attempts()`, `availableIn()` and `reset()`.
- **Context** facade: request-scoped values added to every log line (visible) and carried with
  queued jobs (visible and hidden) into the worker.
- `Omnitrix\Support\Collection` (fluent, immutable) and `collect()` on model collections.
- `Hash` (bcrypt, argon2id) and `Crypt` (AES-256-GCM with `app.key`, key rotation) facades;
  `php omnitrix key:generate`.

### Changed

- Per-worker metrics (`omnitrix_worker_coroutines`, `omnitrix_event_loop_lag_*`,
  `omnitrix_worker_memory_bytes`) carry a `worker` label.
- Requests failing because a database, Redis or connection pool is unavailable answer `503` with
  `Retry-After: 1` instead of `500`.
- Row cache keys carry the table's hash tag (`{conn:table}:pk:v`); the cache starts empty after the
  upgrade. Redis connection callbacks are typed `Redis|RedisCluster`.

### Fixed

- `->cache()` on a non-key condition without `orderBy()` was ignored for tables that also have a
  row cache.
- Two `Database` instances with the same connection name in one coroutine shared transaction
  state and the pinned connection.

## [0.2.0] - 2026-11-21

Tried as 0.2.0-beta.1 (2026-11-21) in an application from the template before this release.

0.x releases may change behaviour between minor versions: applications pinned to `^0.1` stay on
0.1.x; the application template moves to `^0.2` with this release.

### Added

- Primary-key row cache for MySQL/MariaDB (`cache` option of a database connection, stored in
  Redis). Lookups by key — `find()`, `findMany()`, `where('id', …)->first()`, `whereIn('id', …)` and
  `belongsTo` relations — are served from it; every insert, update and delete invalidates exactly
  the affected primary keys, including rows changed by `ON DELETE/UPDATE CASCADE | SET NULL`
  foreign keys, with no application code. Rows are marked before a write and refreshed after the
  outermost transaction ends, so no reader is served a value older than a committed write.
  Absent rows are cached until an insert into the table; schema changes retire a table's
  entries.
- Query result cache: `->cache($seconds)` on queries that filter with `=`/`IN` on a column listed
  in `cache.queries`; invalidated by writes to rows holding a filtered value (before or after the
  write), compared by the column collation, not by writes to the rest of the table.
- Cascades through composite foreign keys, cache metrics in `/metrics`, and the cache
  configuration is validated when the application is created.
- `afterCommit()` on connections and the `DB` facade, with nested-transaction semantics.
- Reliability: writes are refused when the cache cannot be marked (`strict`, on by default); a
  Redis restart or failover (new `run_id`) retires every cached table before use; marks of long
  transactions are renewed; rollbacks (including deadlock retries) release their marks without
  invalidating; commits with an unknown outcome invalidate.
- MySQL 8 support in `bin/services` (`OMNITRIX_TEST_DB_ENGINE=mysql`) and a MySQL job in CI.
- `tools/bench/db_cache_bench.php` to measure the caches on representative hardware.
- `DB::writing()` for raw SQL writes to cached tables, `DB::invalidate()` for rows changed
  outside the application and `Database::flushCache()` for table-level changes.
- Cache statistics per connection (`Database::cacheStats()`): hits, misses, bypassed reads, errors.

### Changed

- A write refused by the row cache in strict mode (`CacheUnavailableException`) answers
  `503 Service Unavailable` with `Retry-After: 1` instead of 500: it did not run and can be retried.

### Fixed

- `/metrics` output is valid Prometheus text: one `# TYPE` line per metric family (it named every
  labelled series before), all series of a family on adjacent lines, and `*_total` families typed
  as counters.

## [0.1.1] - 2026-11-14

### Added

- `php omnitrix migrate` and `migrate:fresh` offer to create the configured database when it
  does not exist (MySQL error 1049) and continue with the migrations; declining exits without
  changes. With `--no-interaction` the database is created.

## [0.1.0] - 2026-11-14

First public release. The package contains the framework (`Omnitrix\`) and its runtime engine
(`Omnitrix\Core\`); applications are created from the `omnitrix/omnitrix` template.

### Framework

- `Application` with routing (FastRoute), route groups, named routes, middleware, configuration
  validation and `withServices()` for using the services outside the HTTP server.
- Configuration from a directory of files (`Config::load()`), environment variables (`Env`) and
  the `app` section (`env`, `debug`, `log_level`).
- Requests and responses: JSON, text, HTML, redirects, files, streaming (`Stream`,
  `Response::chunks()`), cookies, typed HTTP exceptions with safe JSON error bodies.
- Validation, bearer-token authentication, authorization, rate limiting (shared memory and
  Redis), security headers, access logs, Prometheus metrics, health and readiness endpoints.
- Facades for the database, Redis, cache, HTTP client, queue, CPU pool and structured
  concurrency (`Async`).
- Database: schema builder and migrations with batch tracking, models with casts,
  mass-assignment protection, timestamps, pagination and `hasOne`, `hasMany`, `belongsTo` and
  `belongsToMany` relationships with nested and constrained eager loading, and seeders.
- Command line (`php omnitrix`): `serve`, `routes`, `about`, `migrate`, `migrate:status`,
  `migrate:rollback`, `migrate:reset`, `migrate:fresh`, `db:seed`, `queue:work` and the
  `make:controller`, `make:model`, `make:migration`, `make:middleware`, `make:job` and
  `make:seeder` generators.
- Queue workers (`Omnitrix\Queue\Worker`) and CPU-bound jobs in a supervised process pool
  (`Application::cpu()`).
- `bin/omnitrix-phpunit` for running PHPUnit inside a coroutine container.

### Engine

- Server runtime on OpenSwoole: validated configuration, process and simple modes, worker
  lifecycle hooks, ordered resource release, graceful shutdown and reload.
- Request context with deadlines, attributes and deferred callbacks; failure containment.
- HTTP transport with body limits, request timeouts, request ids, streaming responses and
  `HttpErrorInterface`-based error rendering.
- Structured concurrency: `Async`, `TaskScope`, cancellation tokens, semaphores, bounded
  scheduler.
- MySQL/MariaDB support: PDO/mysqlnd driver, connection pool, query builder, transactions with
  savepoints and deadlock retries, typed errors.
- HTTP client over OpenSwoole coroutine clients with pooling, TLS verification, redirects,
  retries and typed errors.
- Pooled Redis client (empty credentials mean no `AUTH`), JSON cache, reliable Redis queue with
  retries and dead letters.
- Supervised CPU worker pool, coroutine socket/DNS/filesystem helpers, shared-memory metrics,
  JSON PSR-3 logger with a minimum level, PSR-11 container.
