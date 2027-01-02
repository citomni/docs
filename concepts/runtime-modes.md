# Runtime Modes - CitOmni Application Kernel

*How one CitOmni application boots, configures, and dispatches in HTTP and in CLI.*

---

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/kernel`: `src/Mode.php`, `src/App.php`, `src/Arr.php`, `src/Runtime.php`, `src/Command/BaseCommand.php`, `src/Support/AppInfo.php`, `install/scaffold/config/`; `citomni/http`: `src/Kernel.php`, `src/Boot/Registry.php`, `src/Service/Request.php`, `src/Service/Router.php`, `src/Service/ErrorHandler.php`, `src/Controller/SystemController.php`, `install/scaffold/public/`, `install/scaffold/config/`; `citomni/cli`: `src/Kernel.php`, `src/Boot/Registry.php`, `src/Service/Runner.php`, `src/Service/ErrorHandler.php`, `src/Command/CacheWarmCommand.php`, `src/Command/CacheClearCommand.php`, `src/Command/AppInfoCommand.php`, `tests/cache-commands/`, `install/scaffold/bin/`, `install/scaffold/config/`; `citomni/installer`: `README.md`, `src/Cli/Command/EnvironmentCommand.php`; `citomni/jobrunner`: `src/Boot/Registry.php`, `src/Service/JobLauncher.php`; `citomni/upload`: `src/Boot/Registry.php`; `citomni/demo-provider`: `src/Boot/Registry.php`, `src/Boot/README.md`; `citomni/docs`: `reference/cfg-access.md`
* **Verified:** `citomni/kernel@a5d209e` (2027-01-02); `citomni/http@76c1e11` (2026-12-03); `citomni/cli@a297f44` (2027-01-02); `citomni/installer@bb875d9` (2026-12-03); `citomni/jobrunner@e90cc50` (2026-12-03); `citomni/upload@e0ace5b` (2026-12-03); `citomni/demo-provider@427e961` (2026-12-03); `citomni/docs@d83e426` (2026-12-03)
* **PHP version:** >= 8.5
* **Audience:** Framework developers, provider authors, and integrators

---

## 1. Introduction

A **runtime mode** is the execution context an `App` instance is built for. CitOmni has two:

* **HTTP mode:** A web request, handled by the front controller `public/index.php`.
* **CLI mode:** A command, run as a PHP process through `bin/citomni`.

The mode decides which mode package supplies the baseline, which application files take part in the merge, which dispatch map is built (routes or commands), which services exist, which error handler is installed, and which cache files are read and written.

An application is not bound to one mode. One app root with one `/config` directory normally runs in both modes, through its two entry points, and an app may also install only one mode package. Each `App` instance has exactly one mode, fixed at construction. One process may hold `App` instances of both modes; `cache:warm` builds the HTTP caches from the CLI that way.

Mode and environment are independent. The mode belongs to an `App` instance and selects its execution shape. The environment, `CITOMNI_ENVIRONMENT`, is a constant of the running script and selects the config and dispatch overlays (Section 5). Four kinds of state are easy to mix up in deployments, workers, and cache warming:

| State | Belongs to | Lifetime |
| --- | --- | --- |
| Mode | An `App` instance | The instance |
| Environment and the other entry-point constants | The running script | The script execution |
| Loaded cfg, dispatch map, and services | An `App` instance | The instance |
| Compiled cache files | `var/cache/` | Until they are warmed again or cleared |

This document describes the mode layer as implemented in `citomni/kernel` and the two mode packages, `citomni/http` and `citomni/cli`.

---

## 2. The `Mode` enum

`CitOmni\Kernel\Mode` is a string-backed enum with two cases, `HTTP` (`'http'`) and `CLI` (`'cli'`). The mode is the second argument of the `App` constructor, after the config directory, and cannot change afterwards.

* **The entry point chooses the mode.** `\CitOmni\Http\Kernel` constructs its `App` with `Mode::HTTP`, and `\CitOmni\Cli\Kernel` with `Mode::CLI`. Neither `App` nor the two kernels derive the mode from `PHP_SAPI`, so a CLI process can construct an `App` in `Mode::HTTP`.
* **`App` does not expose its mode.** The mode is a private property without an accessor. Code that must behave differently per mode is registered per mode (`MAP_HTTP`, `MAP_CLI`, `ROUTES_HTTP`, `COMMANDS_CLI`) or checks a capability such as `$app->hasService('request')` (Section 7).
* **Each mode needs its own mode package.** `Mode::HTTP` reads `\CitOmni\Http\Boot\Registry`, and `Mode::CLI` reads `\CitOmni\Cli\Boot\Registry`. Neither mode references the other package, so an application may install only `citomni/http` or only `citomni/cli`.

---

## 3. What a mode determines

| Aspect | HTTP mode | CLI mode |
| --- | --- | --- |
| Entry point | `public/index.php` | `bin/citomni` |
| Kernel call | `\CitOmni\Http\Kernel::run(__DIR__)` | `\CitOmni\Cli\Kernel::run(CITOMNI_APP_PATH . '/config', $_SERVER['argv'] ?? [])` |
| Mode package | `citomni/http` | `citomni/cli` |
| Baseline class | `\CitOmni\Http\Boot\Registry` | `\CitOmni\Cli\Boot\Registry` |
| Baseline constants | `CFG_HTTP`, `MAP_HTTP`, `ROUTES_HTTP` | `CFG_CLI`, `MAP_CLI`, `COMMANDS_CLI` |
| App config files of the mode | `citomni_http_cfg.php`, `citomni_http_cfg.{ENV}.php` | `citomni_cli_cfg.php`, `citomni_cli_cfg.{ENV}.php` |
| App service file of the mode | `services_http.php` | `services_cli.php` |
| Dispatch map | `$app->routes`, keyed by path, with regex routes under `regex` | `$app->commands`, keyed by command name |
| App dispatch files | `citomni_http_routes.php`, `citomni_http_routes.{ENV}.php` | `citomni_cli_commands.php`, `citomni_cli_commands.{ENV}.php` |
| Map of the other mode | `$app->commands` is `[]` | `$app->routes` is `[]` |
| Dispatcher service | `router` (`CitOmni\Http\Service\Router`) | `runner` (`CitOmni\Cli\Service\Runner`) |
| Adapter base class | `CitOmni\Kernel\Controller\BaseController` | `CitOmni\Kernel\Command\BaseCommand` |
| Error handler (`errorHandler`) | `CitOmni\Http\Service\ErrorHandler` | `CitOmni\Cli\Service\ErrorHandler` |
| Failure output | Error page or JSON response while headers are unsent; the request ends | Plain text on STDERR; exit code 1, or PHP's status 255 after a fatal error |
| Error logs | `http_err_*.jsonl`, `http_router_*.jsonl`, `http_request.jsonl` | `cli_err_*.jsonl` |
| PHP intl extension | Required; boot throws without it | Optional; the ICU locale is set when intl is loaded |
| Cache files | `var/cache/cfg.http.php`, `var/cache/routes.http.php`, `var/cache/services.http.php` | `var/cache/cfg.cli.php`, `var/cache/commands.cli.php`, `var/cache/services.cli.php` |

The log directory is `error_handler.log.path`. The HTTP baseline sets it to `var/logs`; the CLI baseline leaves it empty, which the CLI handler reads as `var/logs`. Exceptions, PHP errors, and shutdown fatals go to the `*_err_*.jsonl` files of each mode. In HTTP, errors raised through `httpError()` go to `http_router_404.jsonl`, `http_router_405.jsonl`, `http_router_5xx.jsonl`, or `http_router_other.jsonl`, and request rejections such as the 413 of Section 4.2 go to `http_request.jsonl`.

Shared by both modes:

* `App`, `Cfg`, `Arr`, `Runtime`, and the base classes of `citomni/kernel`.
* The common app files `providers.php`, `citomni_cfg.php`, `citomni_cfg.{ENV}.php`, and `services.php`.
* The provider constants `CFG_COMMON` and `MAP_COMMON`.
* Operations, repositories, services, and support classes that do not depend on the services of one mode (Section 7).

---

## 4. Entry points and boot sequences

### 4.1 Entry-point constants

The entry point defines a few constants before it hands over to a kernel. `App` and the mode packages read them; only `CITOMNI_PUBLIC_ROOT_URL` can also be defined by a kernel.

| Constant | Defined by | Purpose |
| --- | --- | --- |
| `CITOMNI_APP_PATH` | Both entry points; required | App root. `App` derives its cache paths and `getAppRoot()` from it. |
| `CITOMNI_ENVIRONMENT` | Both entry points | Selects the `{ENV}` overlays (Section 5). When it is not defined, `App` uses `prod`. |
| `CITOMNI_PUBLIC_PATH` | `public/index.php`; the scaffolded `bin/citomni` as well | Absolute path to `/public`. `citomni/kernel`, `citomni/http` and `citomni/cli` do not read it. |
| `CITOMNI_PUBLIC_ROOT_URL` | The entry point, or the HTTP kernel | Absolute public base URL without a trailing slash. In HTTP mode the kernel defines it when the entry point did not (Section 4.2, step 2.6). In CLI mode only the entry point defines it. The scaffolded `bin/citomni` defines it in `stage` and `prod` from the installer placeholders `STAGE_ROOT_URL` and `PROD_ROOT_URL`, and leaves it undefined in `dev`. |
| `CITOMNI_START_NS` | Both entry points; optional | `hrtime(true)` at entry. The HTTP `?_perf` footer measures from it. |

Each entry point defines its own `CITOMNI_ENVIRONMENT`. `citomni/installer` materializes `public/index.php` and `bin/citomni` for the same recorded environment, and `citomni-installer environment <env>` switches both. A hand-edited entry point can still disagree with the other one; Section 6.4 shows where a mismatch hurts.

### 4.2 HTTP boot

From [`install/scaffold/public/index.php.prod.stub`](https://github.com/citomni/http/blob/76c1e11b4bbefc414820602444d1364fd9475def/install/scaffold/public/index.php.prod.stub) in `citomni/http@76c1e11`, without its comments. `citomni/installer` replaces `{{PROD_ROOT_URL}}` with the app's URL when it materializes `public/index.php`:

```php
<?php
declare(strict_types=1);

define('CITOMNI_START_NS', hrtime(true));
define('CITOMNI_ENVIRONMENT', 'prod');
define('CITOMNI_PUBLIC_PATH', __DIR__);
define('CITOMNI_APP_PATH', \dirname(__DIR__));
define('CITOMNI_PUBLIC_ROOT_URL', '{{PROD_ROOT_URL}}');

require __DIR__ . '/../vendor/autoload.php';

\CitOmni\Http\Kernel::run(__DIR__);
```

`\CitOmni\Http\Kernel::run(string $entryPath, array $opts = []): void` accepts the `public/` directory, the `config/` directory, or the app root. `$opts` is reserved and unused.

1. Start one top-level output buffer with implicit flush off, so the error handler can replace a partial response.
2. `Kernel::boot()`:
   1. Resolve the app root, the config directory, and the public path from the entry path.
   2. `new App($configDir, Mode::HTTP)`: Load cfg, routes, and services from the caches, or build them (Sections 5 and 6).
   3. `$app->errorHandler->install()`.
   4. `Runtime::configure($app->cfg)`: PHP's timezone, which is UTC in every app ([ADR 0007](../decisions/0007-moments-in-utc.md)), default charset (`locale.charset`, default `UTF-8`), and ICU locale (`locale.icu_locale`, default `en_US`, only when intl is loaded). `locale.timezone` (default `UTC`) is the zone in which people read and type times. It is only checked here, and a value that names no timezone throws `\RuntimeException`.
   5. Throw `\RuntimeException` when the intl extension is missing.
   6. Define `CITOMNI_PUBLIC_ROOT_URL` when the entry point did not. In `dev` it is an absolute `http.base_url` or detected from the request. In every other environment an absolute `http.base_url` is required, and boot throws without one.
   7. Pass `http.trusted_proxies` to the `request` service when it is an array.
3. Reject a POST whose declared `Content-Length` exceeds `post_max_size` with status 413, through `errorHandler->httpError()`.
4. Reject a request whose browser context the Fetch Metadata policy does not allow with status 403, through `errorHandler->httpError()`. The check runs only when `security.fetch_metadata.enabled` is true; see [Global Fetch Metadata policy](https://github.com/citomni/http#global-fetch-metadata-policy) in the `citomni/http` README.
5. `$app->maintenance->guard()`.
6. `$app->router->run()`. Status 404 and 405 go through the error handler.
7. When the router returns and the query string has `_perf`, append an HTML comment with elapsed time, memory, and included-file count. Outside `prod` it also lists the included files. An action that ends the request itself, for example with a redirect or a JSON response, never reaches this step.

### 4.3 CLI boot

From [`install/scaffold/bin/citomni.prod.stub`](https://github.com/citomni/cli/blob/704fde762fd9bd9632530076ea2712cc4801bb9c/install/scaffold/bin/citomni.prod.stub) in `citomni/cli@704fde7`, without its comments:

```php
<?php
declare(strict_types=1);

define('CITOMNI_START_NS', hrtime(true));
define('CITOMNI_ENVIRONMENT', 'prod');
define('CITOMNI_PUBLIC_PATH', \dirname(__DIR__) . '/public');
define('CITOMNI_APP_PATH', \dirname(__DIR__));
define('CITOMNI_PUBLIC_ROOT_URL', '{{PROD_ROOT_URL}}');

require CITOMNI_APP_PATH . '/vendor/autoload.php';

\CitOmni\Cli\Kernel::run(CITOMNI_APP_PATH . '/config', $_SERVER['argv'] ?? []);
```

`citomni/installer` materializes `bin/citomni` per environment, like `public/index.php`. The `stage` variant takes `CITOMNI_PUBLIC_ROOT_URL` from `STAGE_ROOT_URL` instead of `PROD_ROOT_URL`, and the `dev` variant does not define it.

Run it as `php bin/citomni <command>`. `\CitOmni\Cli\Kernel::run(string $configDir, array $argv): never` takes the config directory explicitly; there is no path resolution as in HTTP.

1. `Kernel::boot()`:
   1. `new App($configDir, Mode::CLI)`: Load cfg, commands, and services from the caches, or build them.
   2. `$app->errorHandler->install()`, when an `errorHandler` service is registered.
   3. `Runtime::configure($app->cfg)`, as in HTTP.
2. `$app->runner->run($argv)`. `$argv[1]` names the command. Without a command, or with `list`, the runner prints the command list and returns 0. An unknown command writes to STDERR and returns 2.
3. `exit()` with the returned code: `0` for success, `1` for failure, `2` for a usage error (`BaseCommand::SUCCESS`, `FAILURE`, and `USAGE`). An uncaught exception ends the process with `1` through the CLI error handler, and a fatal error with PHP's status `255`; see [Failures](./failures.md#what-the-error-handler-does).

The CLI boot has no output buffering, no maintenance guard, no public URL resolution, no trusted proxies, and no intl requirement.

The order matters when boot fails. In both modes, the error handler is a service of the `App`, so a failure while the `App` is constructed (for example a malformed `providers.php`) happens before the kernel installs its error handler. Both kernels install their error handler before they call `Runtime::configure()`, the CLI kernel only when an `errorHandler` service is registered, so an exception from `Runtime::configure()`, such as an invalid `locale.timezone`, goes through the error handler.

### 4.4 Booting without dispatch

Both kernels expose the boot step on its own:

* `\CitOmni\Http\Kernel::boot(string $entryPath, array $opts = []): App` runs step 2 of Section 4.2.
* `\CitOmni\Cli\Kernel::boot(string $configDir): App` runs step 1 of Section 4.3.

Both change process-wide state: They apply `Runtime::configure()` and install the error handler, in CLI when one is registered, and the HTTP boot defines `CITOMNI_PUBLIC_ROOT_URL`. `new App($configDir, $mode)` does none of this. It only loads or builds cfg, the dispatch map, and the services, which is what tests, scripts, and cache tooling usually need.

---

## 5. How `App` assembles a mode

`App` holds three artifacts. Each one is loaded from its cache file when present (Section 6) and otherwise built from the sources below.

| Artifact | Exposed as | Merge rule | Environment overlay |
| --- | --- | --- | --- |
| Configuration | `$app->cfg`, a read-only `Cfg` | Deep associative merge, last wins | Yes |
| Dispatch map | `$app->routes` (HTTP) or `$app->commands` (CLI) | Deep associative merge, last wins | Yes |
| Service map | `$app->{id}`, lazy singletons | PHP array union per service id, later source wins | No |

### 5.1 Application files

| File in `/config` | Read in | Scaffold source |
| --- | --- | --- |
| `providers.php` | Both modes | `citomni/kernel` |
| `citomni_cfg.php`, `citomni_cfg.{ENV}.php` | Both modes | `citomni/kernel` |
| `services.php` | Both modes | `citomni/kernel` |
| `citomni_http_cfg.php`, `citomni_http_cfg.{ENV}.php` | HTTP | `citomni/http` |
| `citomni_http_routes.php`, `citomni_http_routes.{ENV}.php` | HTTP | `citomni/http` |
| `services_http.php` | HTTP | `citomni/http` |
| `citomni_cli_cfg.php`, `citomni_cli_cfg.{ENV}.php` | CLI | `citomni/cli` |
| `citomni_cli_commands.php`, `citomni_cli_commands.{ENV}.php` | CLI | `citomni/cli` |
| `services_cli.php` | CLI | `citomni/cli` |

`{ENV}` is the value of `CITOMNI_ENVIRONMENT`, or `prod` when it is not defined. The kernel does not validate the value. The scaffolds, installed by `citomni/installer`, create `dev`, `stage`, and `prod` variants.

Every file is optional at runtime, and a missing file is skipped. A file that exists must return the expected type. Configuration files return an array, an object other than an enum case, or a `Traversable`; `providers.php`, dispatch files, and service files return an array. Anything else throws `\RuntimeException`.

### 5.2 Configuration

Sources in merge order. Later sources win.

| Step | Source | HTTP | CLI |
| --- | --- | --- | --- |
| 1 | Mode baseline | `\CitOmni\Http\Boot\Registry::CFG_HTTP` | `\CitOmni\Cli\Boot\Registry::CFG_CLI` |
| 2 | Each provider, in `providers.php` order | `CFG_COMMON`, then `CFG_HTTP` | `CFG_COMMON`, then `CFG_CLI` |
| 3 | App common base | `citomni_cfg.php` | `citomni_cfg.php` |
| 4 | App mode base | `citomni_http_cfg.php` | `citomni_cli_cfg.php` |
| 5 | App common environment overlay | `citomni_cfg.{ENV}.php` | `citomni_cfg.{ENV}.php` |
| 6 | App mode environment overlay | `citomni_http_cfg.{ENV}.php` | `citomni_cli_cfg.{ENV}.php` |

Merge rules of `Arr::mergeAssocLastWins()`:

* Associative arrays merge recursively, key by key.
* Lists are replaced as a whole and never concatenated.
* Empty values (`''`, `0`, `false`, `null`) are valid overrides and win. So is `[]`, except over a non-empty associative array: there it changes nothing, because an empty array is both an empty list and an empty map, and the value it meets decides which. A package that ships a map as `[]` for other packages to fill, such as `upload.profiles` in `citomni/upload` or `jobrunner.handlers` in `citomni/jobrunner`, can therefore come before or after them in `providers.php`.
* Every source passes through `Arr::normalizeConfig()` first. Objects and `Traversable`s become arrays; enum cases stay enum cases.

`$app->cfg` is read-only. A direct read of a missing key throws `\OutOfBoundsException` at the first missing key on the path (cfg-access B8), while `??` and `isset()` never throw on a missing key (B10, B11). Who owns a path decides how it is read: An own path is read directly (R1), and a foreign path with `?? <default>` (R3). See [Cfg access](../reference/cfg-access.md) for the full behavior and rules.

### 5.3 Dispatch maps

HTTP dispatches routes; CLI dispatches commands. There is no shared dispatch constant: No `ROUTES_COMMON`, no `COMMANDS_COMMON`, and no `ROUTES_CLI`.

| Step | Source | HTTP routes | CLI commands |
| --- | --- | --- | --- |
| 1 | Mode baseline | `\CitOmni\Http\Boot\Registry::ROUTES_HTTP` | `\CitOmni\Cli\Boot\Registry::COMMANDS_CLI` |
| 2 | Each provider, in `providers.php` order | `ROUTES_HTTP` | `COMMANDS_CLI` |
| 3 | App base | `citomni_http_routes.php` | `citomni_cli_commands.php` |
| 4 | App environment overlay | `citomni_http_routes.{ENV}.php` | `citomni_cli_commands.{ENV}.php` |

Dispatch maps use the merge of Section 5.2, so an override merges into the entry it overrides:

* A later entry with the same path or command name merges into the earlier entry, and keys it omits survive. A provider that sets only `controller` and `action` for `/` keeps the `methods`, `template_file`, and `template_layer` of the `citomni/http` route; an app that sets only `command` for `cache:warm` keeps the `description` of the `citomni/cli` command.
* Lists such as `methods` are replaced.
* A whole source that returns `[]` is skipped and never wipes earlier entries. Inside a source, `[]` follows the rules of Section 5.2, so `'regex' => []` in an app routes file keeps every regex route merged before it.
* `null` removes an entry of an earlier source: `'/path' => null` a route, `'name' => null` a command, an entry under `'regex'` one placeholder route, and `'regex' => null` every placeholder route. The kernel drops these entries after the last merge, so they are missing from `$app->routes`, `$app->commands` and the cache. A `null` field inside an entry stays as merged.
* A provider constant or app file that is not an array throws `\RuntimeException`.

The map of the other mode is always empty: `$app->commands` is `[]` in HTTP mode, and `$app->routes` is `[]` in CLI mode.

The shape of an entry belongs to its dispatcher. See [Routing](https://github.com/citomni/http#routing) in the `citomni/http` README for routes and the [`citomni/cli` README](https://github.com/citomni/cli#readme) for commands.

### 5.4 Service maps

Precedence, highest first:

| Precedence | HTTP | CLI |
| --- | --- | --- |
| 1 | `services_http.php` | `services_cli.php` |
| 2 | `services.php` | `services.php` |
| 3 | `MAP_HTTP` of the last provider | `MAP_CLI` of the last provider |
| 4 | `MAP_COMMON` of the last provider | `MAP_COMMON` of the last provider |
| ... | Earlier providers, in the same pattern | Earlier providers, in the same pattern |
| Lowest | `\CitOmni\Http\Boot\Registry::MAP_HTTP` | `\CitOmni\Cli\Boot\Registry::MAP_CLI` |

The kernel applies each source as `$map = $source + $map;`. The source applied later sits on the left of the union and wins:

* A later provider in `providers.php` overrides an earlier one. Within one provider, the mode map overrides `MAP_COMMON`.
* A definition replaces the earlier definition for the same id as a whole. `options` do not merge across sources.
* Service maps have no environment overlay. Behavior that differs per environment belongs in cfg.
* A provider constant or app file that is not an array throws `\RuntimeException`.

A definition is an FQCN string or `['class' => FQCN, 'options' => [...]]`. The `App` creates a service on first access, as `new $class($app)` or `new $class($app, $options)`, and keeps it for its own lifetime.

### 5.5 Providers

Packages contribute to a mode through providers. `config/providers.php` returns an ordered list of provider class names, normally `Boot\Registry` classes, and every listed class must exist. The kernel reads only constants from a provider class, and every constant is optional:

| Constant | Read in | Merged into |
| --- | --- | --- |
| `CFG_COMMON` | Both modes | Configuration, before the mode constant of the same provider |
| `CFG_HTTP`, `CFG_CLI` | Its mode | Configuration |
| `MAP_COMMON` | Both modes | Service map, below the mode constant of the same provider |
| `MAP_HTTP`, `MAP_CLI` | Its mode | Service map |
| `ROUTES_HTTP` | HTTP | Route table |
| `COMMANDS_CLI` | CLI | Command table |

The mode packages own the baselines; there is no vendor `CFG_COMMON` or `MAP_COMMON`. A package that reads a cfg path in both modes ships its default in `CFG_COMMON`, and a service used in both modes goes in `MAP_COMMON` instead of being copied into both mode maps.

[`src/Boot/Registry.php`](https://github.com/citomni/demo-provider/blob/main/src/Boot/Registry.php) of `citomni/demo-provider` is a provider that contributes to both modes, and its [Registry guide](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md) explains each constant.

---

## 6. Compiled caches

### 6.1 Files

| Mode | Configuration | Dispatch map | Service map |
| --- | --- | --- | --- |
| HTTP | `var/cache/cfg.http.php` | `var/cache/routes.http.php` | `var/cache/services.http.php` |
| CLI | `var/cache/cfg.cli.php` | `var/cache/commands.cli.php` | `var/cache/services.cli.php` |

The paths are relative to `CITOMNI_APP_PATH`. Each file is a PHP script that returns the merged array, written with `var_export()`.

### 6.2 Loading

* The constructor loads the three files independently. A missing file, or one that does not return an array, is a cache miss, and only that artifact is built from its sources.
* With all three files present, construction reads those three files and nothing else, apart from enum classes their values reference. It does not read `providers.php`, load any `Registry` class, or include any app config file.
* Cache files are not checked against their sources. A cache built from older sources is used as is until it is warmed again or cleared, also after changes to `/config`, to `providers.php`, or to `Registry` constants in a `composer update`.
* Cache file names carry the mode, not the environment. A cache warmed for `prod` is used as is when the same app root runs as `dev`.
* The three files of a mode can come from different warm runs.
* A cache file that fails while it is included is not a cache miss. A syntax error throws `\ParseError`, and a reference to an enum class or case that no longer exists throws `\Error`.

### 6.3 Warming and clearing

`App::warmCache(bool $overwrite = true, bool $opcacheInvalidate = true, ?string $env = null): array` writes the three files of its own mode. `App::clearCache(bool $opcacheInvalidate = true): array` removes them. Both return `['cfg' => ?string, 'dispatch' => ?string, 'services' => ?string]` with the paths written or removed, and `null` for a file skipped or not present. Neither touches the files of the other mode.

* All three arrays are built before the first write, so a build error leaves the existing files untouched.
* Each file is replaced atomically through a temporary file and `rename()`. The set of three is not: When a write fails, the files written before it stay.
* With `$overwrite = false`, an existing file is skipped.
* `$env` builds cfg and the dispatch map for another environment than `CITOMNI_ENVIRONMENT`. The service map has no environment overlay, so `$env` does not affect it. `$env` selects overlay files only: It does not change `CITOMNI_ENVIRONMENT`, `CITOMNI_PUBLIC_ROOT_URL`, or any other constant, so a config file that reads one of them gets the value of the running script.
* Neither method changes what an existing `App` has loaded. A long-running process keeps its cfg, dispatch map, and services until it constructs a new `App`.
* With `$opcacheInvalidate`, each file is invalidated in the OPcache of the calling SAPI only. A CLI process cannot reach the OPcache of the web server (PHP-FPM, mod_php).

### 6.4 Operating the caches of both modes

`citomni/cli` ships `cache:warm` and `cache:clear`. They handle the CLI caches through the running CLI `App`, and the HTTP caches through a second `App` that they construct in `Mode::HTTP` from the same `/config`.

```bash
php bin/citomni cache:warm --env=prod
php bin/citomni cache:warm --mode=http --json
php bin/citomni cache:clear --mode=cli
```

`--mode` is `all` (the default), `cli`, or `http`. With `all`, the CLI caches come first and the HTTP caches follow when `citomni/http` is installed. `--env` exists for `cache:warm` only and defaults to `CITOMNI_ENVIRONMENT`, or `prod` when it is not defined.

* **Environment mismatch:** Without `--env`, `cache:warm` builds the HTTP caches for the environment of the CLI process. Entry points materialized by `citomni/installer` agree on that environment. When `bin/citomni` was edited by hand and says another environment than `public/index.php`, the HTTP caches get that environment's overlays, and the web server uses them as is. Pass `--env` in that case.
* **HTTP config in a CLI process:** Building the HTTP caches evaluates the HTTP config files of the app in the CLI process: First for the process's own environment when no HTTP cache exists, because the command constructs the HTTP `App` before it warms, and then for the target environment. A config file that fails in the process's environment therefore stops the warm-up, also when `--env` names another environment. A config file that needs `CITOMNI_PUBLIC_ROOT_URL` fails there in `dev`, because the scaffolded `bin/citomni` defines it only outside `dev` (Section 7).
* **Literal paths:** Config values derived from `CITOMNI_APP_PATH` are written into the cache as literal paths. Warm the caches on the target host, at the deployed path.
* **Web server OPcache:** With `opcache.validate_timestamps=0`, reload PHP-FPM or the web server after warming from the CLI. Alternatively, `POST /_system/reset-cache`, which removes the HTTP caches and resets OPcache inside the web SAPI, and warm again. `POST /_system/warmup-cache` warms the HTTP caches inside the web SAPI. Both routes are part of the `citomni/http` baseline and are protected by `webhooksAuth`.
* **OPcache in the CLI:** The CLI SAPI uses OPcache only with `opcache.enable_cli=1`. Without it, the CLI caches still skip the merge, but PHP compiles them in every process.

A deploy step that warms both modes:

```bash
composer install --no-dev --optimize-autoloader
php bin/citomni cache:warm --mode=all --env=prod
```

The [`citomni/cli` README](https://github.com/citomni/cli#cache-operations) and the [`citomni/kernel` README](https://github.com/citomni/kernel#caches) cover permissions, recovery from broken caches, and JSON output.

---

## 7. Writing code for both modes

* **Shared logic sits below the adapters.** Controllers and Commands are the adapters of one mode. Shared domain logic belongs below them, in classes that depend on neither transport. `app:info` in CLI and `/_system/appinfo.json` in HTTP are both thin adapters over `CitOmni\Kernel\Support\AppInfo`. See [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in the `citomni/demo-app` guide tree.
* **Services exist per mode.** A service registered only in `MAP_HTTP` does not exist in CLI mode: `$app->request` throws `\RuntimeException` with the message `Unknown app component: app->request`. Register shared services in `MAP_COMMON` or `services.php`, and check optional ones with `$app->hasService()`.
* **Cfg trees differ per mode.** The HTTP baseline ships `http`, `error_handler`, `session`, `cookie`, `security`, `view`, `maintenance`, `webhooks`, `nonce`, and `system`. The CLI baseline ships only `error_handler`. In CLI mode, `$app->cfg->session` throws `\OutOfBoundsException` unless a provider or the app adds `session`. Shared code reads such paths with `?? <default>` (cfg-access R3).
* **Capability helpers see the current `App` only.** `hasService()` and `hasAnyService()` look up service ids, and `hasPackage()` and `hasNamespace()` look at the classes registered in its service map and dispatch map. None of them asks Composer which packages are installed, and a package that contributes only CLI commands is invisible to `hasPackage()` in HTTP mode. See [`App`](https://github.com/citomni/kernel#app) in the `citomni/kernel` README.
* **`CITOMNI_PUBLIC_ROOT_URL` may be missing while the config is assembled.** The HTTP kernel defines it in step 2.6 when the entry point did not. Config files are evaluated earlier, in step 2.2 when no cfg cache exists, so they can rely on the constant only where the entry point defines it, and the `dev` scaffolds of `public/index.php` and `bin/citomni` do not. In CLI mode it exists only when `bin/citomni` defines it, so shared code that builds absolute URLs depends on the entry point.
* **Long-running CLI processes catch per iteration.** The CLI error handler treats every exception that reaches it as fatal and ends the process with exit code 1. A worker that must survive a failed item catches the exception inside its loop; see [Failures](./failures.md#long-running-processes-and-jobs).
* **Long work leaves HTTP.** An HTTP request runs to completion inside one script execution. `citomni/jobrunner` enqueues a job from HTTP and executes it in a CLI process through `bin/citomni`. See [JobRunner execution ownership](https://github.com/citomni/jobrunner/blob/main/docs/execution-ownership.md).

---

## 8. Why two modes

### 8.1 Two execution shapes

CitOmni runs in two execution shapes, and each mode matches one of them:

| | HTTP mode | CLI mode |
| --- | --- | --- |
| Unit of work | One request per script execution | One command per process |
| Input | Superglobals: Server variables, query, body, cookies, files | `argv` |
| Output | Status line, headers, body | STDOUT, STDERR, exit code |
| Failure | Error page or JSON response while headers are unsent, logged; the request ends | Message on STDERR, logged; exit code 1, or 255 after a fatal error |
| Typical host | PHP-FPM behind a web server, Apache mod_php | Shell, cron, deploy scripts, worker processes |

The shapes differ in input, output, failure semantics, and lifecycle, which is why each has its own kernel, dispatcher, and error handler. Everything else is built inside one of them. JSON APIs, webhooks, and HTML pages are HTTP routes. Scheduled tasks, imports, deploy steps, and workers are CLI commands. Capabilities that both need are services, operations, or providers.

### 8.2 Why not a third mode

A new mode needs a new execution shape: Its own input model, output model, failure semantics, and entry point. A provider cannot supply those, which is why providers extend the two modes and never define new ones. No third mode is planned.

### 8.3 Limits of the HTTP kernel

The HTTP kernel is written for the shared-nothing model of PHP. It defines `CITOMNI_PUBLIC_ROOT_URL` as a process constant, the `request` service reads superglobals, services live as long as the `App`, and the error handler's terminal paths end the script. Persistent application servers that serve many requests per process, such as Swoole, RoadRunner, or FrankenPHP in worker mode, do not fit that model. Supporting one would take a different HTTP adapter, and it would still be HTTP mode, not a new one.

---

## 9. Design principles

* **Determinism:** The merge adds no variation of its own: The same mode, environment, provider order, and evaluated sources produce the same configuration, dispatch map, and service map. App files are PHP, so what they return can depend on anything they read.
* **Data-only composition:** Composition is driven by declared data, not by provider instances, discovery, or reflection. Registry classes contribute constants, and the app files, which PHP executes when it includes them, return configuration and maps. Without caches the kernel includes `providers.php` and the app files and loads the `Registry` classes through the autoloader.
* **Explicit mode selection:** The entry point names the mode. Nothing detects it.
* **Mode isolation:** Each mode reads only its own mode package, its own app files, and its own cache files. Sharing is explicit, through `citomni_cfg.php`, `services.php`, `CFG_COMMON`, and `MAP_COMMON`.
* **Caches are a performance tool:** With warm caches, construction reads three files. They are not a correctness mechanism; keeping them current is the job of the deploy step.

---

## 10. Summary

CitOmni has two runtime modes because it runs in two execution shapes. The entry point declares the mode, an `App` keeps it for its lifetime, and the mode selects the baseline, the app files, the dispatch map, the services, the error handler, and the cache files. Everything else is shared.

> *Two modes, one philosophy: Explicit, deterministic, fast.*
> CitOmni does not guess. It knows.

---

## Related documents

* [From Dispatch to Output](./dispatch-to-output.md): What happens after the router or the runner takes over.
* [Failures](./failures.md): How each mode ends a failed request or process.
* [Packages in an App](./packages-in-an-app.md): How a package takes part in an app, and why the app has the last word.
* [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in the `citomni/demo-app` guide tree: Layers and adapters.
* [Demo provider guide tree](https://github.com/citomni/demo-provider#readme): Provider design, with the Registry rules in [`src/Boot/README.md`](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md).
* [Routing](https://github.com/citomni/http#routing) in the `citomni/http` README: HTTP dispatch.
* [Maintenance mode](https://github.com/citomni/http#maintenance-mode) in the `citomni/http` README: The maintenance guard in the HTTP boot.
* [JobRunner execution ownership](https://github.com/citomni/jobrunner/blob/main/docs/execution-ownership.md): Work started in HTTP and run in CLI.
* Package READMEs: [`citomni/kernel`](https://github.com/citomni/kernel#readme), [`citomni/http`](https://github.com/citomni/http#readme), [`citomni/cli`](https://github.com/citomni/cli#readme).
