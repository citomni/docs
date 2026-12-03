# CitOmni Testing Guide

CitOmni packages use **standalone PHP test suites** instead of a shared test framework or a PHPUnit-based umbrella runner. Each package owns its tests, and a single command runs every suite in that package. This keeps test execution explicit, reproducible, and independent of an application skeleton.

This guide defines the testing contract for CitOmni packages and apps using **PHP 8.5 or later**. It covers isolated checks, loading other packages, MySQL/MariaDB integration tests, the aggregate runner, reporting, environment variables, and regression-test expectations. How to write a suite, with reference suites, is in `tests/README.md` of the guide trees, [citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/tests/README.md) for packages and [citomni/demo-app](https://github.com/citomni/demo-app/blob/main/tests/README.md) for apps.

## Document metadata

* **Authority:** Binding
* **Sources:** `citomni/cli`: `tests/run.php`, `tests/cache-commands/`, `tests/error-handler/`, `tests/registry/`; `citomni/demo-provider`: `tests/README.md`, `tests/run.php`, `tests/bootstrap.php`, `tests/Support/TestDatabase.php`, `tests/notices/database.php`, `sql/README.md`; `citomni/demo-app`: `tests/README.md`, `tests/bootstrap.php`, `sql/README.md`; `citomni/kernel`: `README.md`, `install/scaffold/tests/run.php.stub`, `install/scaffold/tests/run.php.prod.stub`; `citomni/mcp`: `tests/bootstrap.php`, `tests/autoload.php`; `citomni/docs`: `contribute/CONVENTIONS.md`
* **Verified:** `citomni/cli@704fde7` (2026-12-03); `citomni/demo-provider@427e961` (2026-12-03); `citomni/demo-app@6f4cefa` (2026-12-03); `citomni/kernel@6a4dcff` (2026-12-03); `citomni/mcp@3bd92a7` (2026-12-03); `citomni/docs@e3156cf` (2026-12-03)
* **Audience:** Everyone who writes, runs or reviews tests in a CitOmni package or app

---

## Quick start

Run the commands from the root of the package being tested.

```sh
php tests/run.php
```

To run one suite on its own, invoke its script directly.

```sh
php tests/error-handler/run.php
```

This is a real individual suite from `citomni/cli`. For a database suite, the entry point follows the pattern `php tests/<suite>/database.php`. The command syntax works in Windows Command Prompt, PowerShell, and other shells.

A package's suite that loads another CitOmni package needs `CITOMNI_TEST_VENDOR`, as [Other packages](#other-packages) describes. Without it, that suite reports one `SKIP` line instead of running.

There is no PHPUnit installation, no `phpunit.xml` and no per-session opt-in. Database suites still require the local test database described below. An app can also run the suites of the packages it installs, as [In an app](#in-an-app) describes.

## Suite layout

Each package and app keeps its suites under `tests/`. Each suite is an independent executable PHP script, with its own checks, fixtures, and documentation.

```text
tests/
    run.php
    <suite-name>/
        run.php
        README.md
    <database-suite-name>/
        database.php
        README.md
```

The directory names above are illustrative. A suite entry point is one of the following.

| Entry point | Purpose |
| --- | --- |
| `tests/<suite>/run.php` | Isolated checks, including tests that use doubles in place of framework classes. |
| `tests/<suite>/database.php` | Integration checks using a real MySQL or MariaDB server. |
| `tests/run.php` | The runner that discovers and executes all suites; an app's runner also runs the suites of its packages. |

Both entry-point names may exist in a suite directory; the aggregate runner treats them as separate executions. There is no suite registration file and no manual suite list to maintain.

### Isolation and bootstrapping

Every suite runs in its **own PHP process**. This matters when tests define constants, register error handlers, or use `class_alias()` to replace framework classes with doubles. These changes must not leak into another suite.

Suites do not load Composer's autoloader. A suite that replaces framework classes with `class_alias()` doubles must register them before Composer could load a real class, and a package has no `vendor/` to load it from. A suite registers its own autoloader for the namespaces in `src/` and `tests/` and for the other packages it needs; [Other packages](#other-packages) says where it finds them and describes the one exception. Tests must not bootstrap an application configuration just to obtain test database credentials.

A suite owns the resources it creates and nothing else. It gives files, directories and databases run-specific names, removes only those, and ends the processes it starts; [Disposable databases and cleanup](#disposable-databases-and-cleanup) applies this to databases.

All suite entry points are CLI-only. Use this guard at the start of each script.

```php
if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}
```

There is no additional `*_ALLOW_CREATE`, `*_ALLOW_DELETE`, or similar opt-in for the creation and removal of disposable test databases. These operations are part of the database-suite contract, not special execution modes.

## Other packages

An app's suites load the packages they need from the app's own `vendor/`, which `composer install` fills. A package missing there is a fault of the installation, so the suite fails. The rest of this section is about the suites of a package.

Only apps have a `vendor/`. `composer install` never runs in a package root, and `tests/` is `export-ignore` in `.gitattributes`, so a package installed from a dist archive has no `tests/`. A package's suite therefore loads other packages, such as `citomni/infrastructure`, only from the directory in `CITOMNI_TEST_VENDOR`, which holds them as `<vendor>/<name>` like an app's `vendor/`.

- In an app, the app's runner sets the variable to the app's `vendor/`, as [In an app](#in-an-app) describes.
- To run a package's suites in its own checkout, set the variable yourself: to an app's `vendor/`, or to a directory that holds a checkout of each package under its vendor name, such as `citomni/infrastructure`.
- The variable is the only lookup. A suite never derives a location from its own path, and neither a `vendor/` in the package root nor a sibling directory of the checkout is a fallback.

A suite that loads another package calls `skipWithout()` with the packages' Composer names right after it sets up its autoloader, before its first case and before it connects to anything. A package is present when `<directory>/<vendor>/<name>/composer.json` is a file. When one is missing, the suite prints one `SKIP` line and its totals on STDOUT, and exits with code `0`:

```text
SKIP <suite>/<script>: Needs <packages>; <reason>
0 passed, 0 failed, 1 skipped
```

The reason says what to set when the variable is unset, and names the directory when it is set. The reference implementation is `skipWithout()` in [`tests/bootstrap.php` of citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/tests/bootstrap.php).

A missing package is a limit of where the suite runs, so the suite is skipped. A database server that is down is a fault, so the suite fails. Because `skipWithout()` runs before the suite connects, a suite whose packages are missing is skipped even when the server is down.

The one exception to not loading Composer's autoloader is a suite that uses no doubles and needs libraries outside CitOmni that load only through Composer. It loads `autoload.php` from the directory in `CITOMNI_TEST_VENDOR`, which must then be an app's `vendor/`, and its `skipWithout()` reports a missing `autoload.php` like a missing package. It registers its own autoloader for `src/` and `tests/` in front of Composer's, so that it tests the checkout and not the app's copy of the package. The suites of citomni/mcp work this way; see [`tests/autoload.php`](https://github.com/citomni/mcp/blob/main/tests/autoload.php) there.

## Reporting and failure handling

Tests report individual checks using a small, stable text format.

| Result | Output | Destination |
| --- | --- | --- |
| Pass | `PASS <check name>` | STDOUT |
| Fail | `FAIL <check name> - <message>` | STDERR |
| Skip | `SKIP <name>: <reason>` | STDOUT |

Only two things report `SKIP`: an optional check that did not run ([Optional concurrency checks](#optional-concurrency-checks)), and a package's suite whose packages are missing ([Other packages](#other-packages)).

Each suite must finish with a summary as its **last non-empty line on STDOUT**.

```text
N passed, M failed
N passed, M failed, K skipped
```

Replace `N`, `M`, and `K` with integer counts. Omit the skipped field if no checks were skipped. Exit with code `0` when no check failed, and with a non-zero code when a check failed or the suite could not finish. Do not print debug messages after the summary; the aggregate runner parses the last line of STDOUT and passes STDERR through.

Tests fail fast on unexpected PHP and database diagnostics. Configure MySQLi to throw exceptions and convert PHP errors to `ErrorException`.

```php
\mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT);

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});
```

An unexpected failure should be visible, not hidden behind a generic success result. A suite must report failures accurately even when a check throws or a child process exits unexpectedly.

## The aggregate runner

Every package containing suites provides `tests/run.php`. Running it must execute **all** suite entry points, including those requiring a database connection.

The aggregate runner follows these rules.

1. Discover `tests/*/run.php` and `tests/*/database.php` automatically; newly added suites require no registration.
2. Run all `run.php` suites first, in alphabetical order. Then run all `database.php` suites, also in alphabetical order.
3. Start every suite in a separate process using `PHP_BINARY` and `proc_open()`. Never `require` a suite into the aggregate runner.
4. Use the parent's loaded `php.ini` with `-c` when available; if no configuration is loaded, use the appropriate default lookup or `-n`. Explicit parent `-d` overrides are not forwarded. Child processes inherit the environment, including the shared test variables.
5. Print a `== <suite>/<script>` heading before each suite, with a blank line between suites. Forward suite output unchanged.
6. Print a final `== total (N suites)` heading and the accumulated `passed`, `failed`, and optional `skipped` counts.
7. Exit with code `1` if a check or suite fails, or if no suites are found; otherwise exit with `0`.

A suite that ends without a valid summary counts as one failure, including after a fatal error. A suite that returns a non-zero exit code but claims zero failed checks also counts as one failure. A failed database connection does **not** cause a database suite to be skipped; a package's suite is skipped only when a package it loads is missing ([Other packages](#other-packages)).

For stderr, pass `['file', 'php://stderr', 'w']` to `proc_open()` rather than handing it the parent's `STDERR` stream. This preserves combined output redirection such as `php tests/run.php > out.txt 2>&1` without risking an unintended file-position reset.

### Example output

Output of `php tests/run.php` in `citomni/cli@704fde7`, run on PHP 8.3 without `CITOMNI_TEST_PARALLEL` and with most `PASS` lines left out (`...`). It shows the format; it is no test result for the supported PHP version:

```text
== cache-commands/run.php
PASS Registry maps cache:warm and cache:clear to the commands
...
17 passed, 0 failed

== error-handler/run.php
PASS uncaught exception exits 1 and reports class, throw site, error_id, and dev trace on stderr
...
SKIP concurrent writers lose no records across rotations: set CITOMNI_TEST_PARALLEL=1 to run multi-process checks
27 passed, 0 failed, 1 skipped

== registry/run.php
PASS The cfg scan finds known reads in src/
...
5 passed, 0 failed

== total (3 suites)
49 passed, 0 failed, 1 skipped
```

The headings show the relative paths needed to run a suite directly. The aggregate runner is not itself a suite and does not have a separate suite README or a fixed expected total.

### Reference implementation

[`tests/run.php`](https://github.com/citomni/demo-provider/blob/427e961b20aeb94b69b0341372e234a6466d55ee/tests/run.php) in `citomni/demo-provider@427e961` implements these rules. A new package copies it and adapts its namespace, its license header and the suite named in its usage comment; the discovery, process isolation, summary parsing and exit behavior stay as they are.

### In an app

A package's runner runs the suites of that package in its own checkout. An app runs its own suites and then, with the same runner, the suites of its installed packages. Without arguments, the runner takes the packages of the vendors that the app's `tests/vendors.php` lists, or of `citomni` when the app has no such file; a package named as an argument runs whatever its vendor. The runner sets `CITOMNI_TEST_VENDOR` to the app's `vendor/` for every suite, replacing an inherited value, and runs each package's `tests/run.php` as one entry under a `== <vendor>/<package>` heading.

A package found through the vendor list without `tests/run.php`, such as one installed from a dist archive, appears under `== packages without suites`. It is neither run nor counted as skipped, so a passing app run does not mean that every installed package was tested. A named package without `tests/run.php` fails the run.

[citomni/kernel](https://github.com/citomni/kernel#app-test-runner) ships the runner as the app's `tests/run.php`, which citomni/installer writes, so an app neither copies nor commits it. In prod, that file runs no suite and exits with code `1`; it does not stop a suite script that is run directly. [Package suites](https://github.com/citomni/demo-app/blob/main/tests/README.md#package-suites) in citomni/demo-app describes the runner, its arguments and the app's list of vendors.

## Shared environment variables

The testing convention defines **exactly three** environment variables shared by CitOmni packages.

| Variable | Meaning | Default when unset |
| --- | --- | --- |
| `CITOMNI_TEST_PASSWORD` | Password for the local MySQL/MariaDB test connection. | No password. |
| `CITOMNI_TEST_PARALLEL` | Set to `1` to enable optional multi-process concurrency checks. | Such checks are skipped. |
| `CITOMNI_TEST_VENDOR` | Directory that holds the other packages a package's suite loads, as `<vendor>/<name>` like an app's `vendor/`. | A package's suite that loads another package is skipped with one `SKIP` line. |

Do not introduce package-specific variables such as `AUTH_TEST_PASSWORD`, app-specific prefixes, overrides for host/user/port, or environment-variable fallback chains. A new shared `CITOMNI_TEST_*` variable is justified only by a concrete need that the existing variables cannot meet; do not add one preemptively for symmetry. `CITOMNI_TEST_VENDOR` meets such a need: A package has no `vendor/`, and PHP resolves an app's link to a package from a path repository to the package's checkout, so a suite cannot find the app's `vendor/` from its own path.

Downstream packages adopting this testing convention use the same variables. Framework code must not depend on names that belong to a consuming application or a separate vendor.

Environment variables are inherited by suite processes, and by any child workers started without an explicit replacement environment. **Never pass database passwords as command-line arguments**, embed them in source code, or print them in output or logs.

## Database integration tests

A database suite runs against a real local MySQL or MariaDB server. It must not rely on application configuration or alternate connection settings.

### Connection contract

Use these exact parameters for the test connection.

| Setting | Value |
| --- | --- |
| Host | `127.0.0.1` (TCP) |
| Port | `3306` |
| Username | `root` |
| Password | `CITOMNI_TEST_PASSWORD`, or empty if unset |
| Character set | `utf8mb4` |

A package keeps the test connection in one helper of its tests. From [`TestDatabase::connect()`](https://github.com/citomni/demo-provider/blob/427e961b20aeb94b69b0341372e234a6466d55ee/tests/Support/TestDatabase.php#L52-L67) in `citomni/demo-provider@427e961`, used by [`tests/notices/database.php`](https://github.com/citomni/demo-provider/blob/427e961b20aeb94b69b0341372e234a6466d55ee/tests/notices/database.php):

```php
	/**
	 * Connect to the test server, optionally with a default database.
	 *
	 * Behavior:
	 * - Connects as root to 127.0.0.1:3306 over TCP.
	 *
	 * @param  string  $database  Database to select, or '' for none.
	 * @return \mysqli  Connection with the utf8mb4 charset.
	 */
	public static function connect(string $database = ''): \mysqli {
		// getenv() returns false when the variable is unset; the cast makes that no password.
		$connection = new \mysqli('127.0.0.1', 'root', (string)\getenv('CITOMNI_TEST_PASSWORD'), $database, 3306);
		$connection->set_charset('utf8mb4');

		return $connection;
	}
```

Because database tests create and drop schemas using the `root` account, use an **isolated local development database server**. Never point these tests at a production database or a server holding data that cannot be replaced.

### Disposable databases and cleanup

Each invocation creates **one uniquely named database**, using a random suffix to avoid collisions between runs. [`TestDatabase::create()`](https://github.com/citomni/demo-provider/blob/427e961b20aeb94b69b0341372e234a6466d55ee/tests/Support/TestDatabase.php#L70-L90) in `citomni/demo-provider` names it `citomni_demo_provider_<suite>_test_` followed by 12 random hex digits, and its `drop()` refuses every name of another form. That check does not make a database the run's own: The suite drops only the name that its own `create()` returned.

Use `utf8mb4` and `utf8mb4_unicode_ci` when creating the database. Import and exercise the schema there, then drop **only that exact database** in a `finally` block. Do not modify or clean up other databases, including other test runs that may be executing at the same time.

Database setup, failure reporting, and cleanup must remain explicit. There is no create/drop authorization environment variable, and missing server access is a failure rather than a skip. For a package's suite, a missing package is a skip, and the check for it comes before the connection ([Other packages](#other-packages)).

### Current schema and migration tests

For a package or an app with SQL files, the complete schema file is the **current complete schema**. It already contains changes from prior migrations. Never import that current schema and blindly replay historical migrations on top of it. `sql/README.md` of the guide trees, in [citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/sql/README.md) and [citomni/demo-app](https://github.com/citomni/demo-app/blob/main/sql/README.md), names the file and describes migrations.

To test a particular migration, construct its **pre-migration schema** deliberately.

1. Start with the current schema file and reverse precisely what the migration under test changes: Remove what it adds, and restore what it renames, alters or drops.
2. Verify that each reversal matched **exactly as often as intended**, usually once. A silent mismatch makes the test invalid.
3. Import the resulting pre-migration schema into the temporary test database, and insert rows when the migration must carry data over.
4. Execute the corresponding migration from `sql/migrations/` and assert the intended result.

Tests must refer only to files that actually exist. When a migration or documentation file moves, update the associated paths in tests and documentation in the same change.

## Optional concurrency checks

Checks of **concurrency between simultaneous processes**, such as races and lock contention, are opt-in. They run only when `CITOMNI_TEST_PARALLEL=1`; otherwise they report `SKIP <name>: <reason>`, including a clear instruction for enabling them. They and a package's suites whose packages are missing ([Other packages](#other-packages)) are the only two cases that report `SKIP`. A suite that merely uses another process, such as PHP's built-in web server, is not optional, and database suites are not optional just because MySQL/MariaDB is unavailable.

For a single Command Prompt session, enable concurrency checks with the following commands.

```bat
set "CITOMNI_TEST_PARALLEL=1"
php tests/run.php
```

For a single PowerShell session, use the following.

```powershell
$env:CITOMNI_TEST_PARALLEL = '1'
php tests/run.php
```

Without the explicit value `1`, multi-process concurrency checks remain skipped. The aggregate runner still includes their skipped counts in its totals.

## Setting the variables on Windows

If local `root` authentication requires a password, set `CITOMNI_TEST_PASSWORD` **once** as a persistent user environment variable. This avoids configuring every terminal session and avoids typing the password directly into PowerShell history.

```powershell
$securePassword = Read-Host 'Database password' -AsSecureString
[Environment]::SetEnvironmentVariable('CITOMNI_TEST_PASSWORD', [Net.NetworkCredential]::new('', $securePassword).Password, 'User')
```

The variable is stored in plain text in the user's environment, not in an encrypted secret store, so use a password that serves only the local test server. New terminals see the variable after it is saved. Restart existing terminal windows, IDEs, and terminal-host applications that inherited the previous environment; their already-running processes do not acquire the updated value automatically.

The MariaDB for Windows error `The server requested authentication method unknown to the client [auth_gssapi_client]` may indicate that the password is absent or incorrect in the current process. Verify that the new process receives `CITOMNI_TEST_PASSWORD` before investigating other database authentication issues. Do not print the password to verify it.

`CITOMNI_TEST_VENDOR` is no secret, so `setx` is enough. For example, for a directory that holds a checkout of each package under `citomni\`:

```bat
setx CITOMNI_TEST_VENDOR C:\dev\www
```

`setx` reaches only terminals started afterwards. In a terminal that is already open, set the variable for that session with `set "CITOMNI_TEST_VENDOR=C:\dev\www"`.

## Adding and maintaining suites

A new suite is ready to contribute when it has a standalone entry point, clear checks, and a suite-level `README.md`.

- **Choose the right entry point.** Use `run.php` for isolated checks and `database.php` when the suite genuinely needs MySQL/MariaDB.
- **Make each result observable.** Emit `PASS` or `FAIL` for each check, `SKIP` only for an optional check that did not run or for a package's suite whose packages are missing, and the required summary as the final line. Fail with a non-zero exit code when appropriate.
- **Demonstrate regressions.** A regression test must be shown to fail against the code *without* the fix it protects; merely passing after a fix is not enough to establish that the test catches the bug.
- **Document how to run the suite.** The suite `README.md` must state the direct command and expected totals, including differences when optional checks are enabled. A suite that loads other packages also names them and states its total without them, `0 passed, 0 failed, 1 skipped`. Update those totals whenever checks change.
- **Follow CitOmni code conventions.** Use PHP 8.5+, `declare(strict_types=1);`, the license header that matches the package, PSR-1/PSR-4 naming, tabs for indentation, K&R braces, and English PHPDoc and comments, as [File layout](https://github.com/citomni/demo-provider/blob/main/src/README.md#file-layout) and [Code style](https://github.com/citomni/demo-provider/blob/main/src/README.md#code-style) in the guide trees describe.

See [CitOmni Coding & Documentation Conventions](./CONVENTIONS.md) for the wider style and documentation rules.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| A `database.php` suite fails to connect | Confirm that MySQL/MariaDB is listening on `127.0.0.1:3306`, that the local `root` account can create/drop temporary databases, and that `CITOMNI_TEST_PASSWORD` is present when required. |
| A suite fails with `no summary line` | The process terminated before emitting a valid final total, or printed additional non-empty output afterward. Run that suite directly to inspect its diagnostics. |
| An aggregate run reports a failure but the suite claims `0 failed` | The child exited non-zero. Check its own error output rather than trusting its summary alone. |
| A `class_alias()` double collides with a real class | Remove premature Composer bootstrapping from that isolated suite and keep it in its own PHP process. |
| A concurrency check is skipped | Set `CITOMNI_TEST_PARALLEL=1` when the concurrency checks are required. |
| A package's suite reports one `SKIP` line and `1 skipped` | `CITOMNI_TEST_VENDOR` is not set in this process, for example because the terminal is older than `setx`, or it points to a directory without `<vendor>/<name>/composer.json` for a package the suite needs. A suite that loads Composer's autoloader also needs `autoload.php` there. |
| A migration test fails after a schema change | Check that it starts from a deliberately constructed pre-migration schema, that each reversal matched as intended, and that its file paths still exist. |

A clean test run ends with a valid total and exit code `0`. A failing test run gives a non-zero exit code, including when a suite crashes before reporting its own results. A clean run is evidence only for what it ran: Skipped checks, and packages listed under `== packages without suites`, were not tested.
