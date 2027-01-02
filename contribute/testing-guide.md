# CitOmni Testing Guide

CitOmni packages use **standalone PHP test suites** instead of a shared test framework or a PHPUnit-based umbrella runner. Each package owns its tests, and a single command runs every suite in that package. This keeps test execution explicit, reproducible, and independent of an application skeleton.

This guide defines the testing contract for CitOmni packages and apps using **PHP 8.5 or later**. It covers isolated checks, the framework classes that a suite runs on, loading other packages, the shared test tools, MySQL/MariaDB integration tests, programs outside PHP, the runner, reporting, environment variables, and regression-test expectations. How to write a suite, with reference suites, is in `tests/README.md` of the guide trees, [citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/tests/README.md) for packages and [citomni/demo-app](https://github.com/citomni/demo-app/blob/main/tests/README.md) for apps.

## Document metadata

* **Authority:** Binding
* **Sources:** `citomni/cli`: `tests/error-handler/`, `src/Service/ErrorHandler.php`; `citomni/http`: `src/Service/ErrorHandler.php`; `citomni/demo-provider`: `tests/README.md`, `tests/run.php`, `tests/Support/cases.php`, `tests/notice-management/run.php`, `tests/notices/run.php`, `tests/notices/database.php`, `sql/README.md`; `citomni/demo-app`: `tests/README.md`, `tests/article-controller/database.php`, `sql/README.md`; `citomni/kernel`: `README.md`, `src/App.php`, `src/Arr.php`, `src/Cfg.php`, `install/scaffold/tests/run.php.stub`, `install/scaffold/tests/run.php.prod.stub`; `citomni/testing`: `README.md`, `src/Checkout.php`, `src/Chromium.php`, `src/HttpServer.php`, `src/Runner.php`, `src/TempDir.php`, `src/TestApp.php`, `src/TestDatabase.php`, `tests/run.php`; `citomni/mcp`: `tests/bootstrap.php`, `tests/autoload.php`, `tests/browser/README.md`; `citomni/docs`: `contribute/CONVENTIONS.md`
* **Verified:** `citomni/cli@a297f44` (2027-01-02); `citomni/http@d47110b` (2027-01-02); `citomni/demo-provider`: Not verified since 2027-01-02; `citomni/demo-app`: Not verified since 2027-01-02; `citomni/kernel@a5d209e` (2027-01-02); `citomni/testing@07f8c67` (2027-01-01); `citomni/mcp@5042283` (2026-12-24); `citomni/docs@0d35651` (2026-12-30)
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

A package's suite that loads another CitOmni package needs `CITOMNI_TEST_VENDOR`, as [Other packages](#other-packages) describes. Most suites do, because code under test builds on the classes of citomni/kernel. Without the variable, such a suite reports one `SKIP` line instead of running, and `tests/run.php` fails, because it finds the [runner](#the-runner) in the same directory.

There is no PHPUnit installation, no `phpunit.xml` and no per-session opt-in. Database suites still require the local test database server described below. An app can also run the suites of the packages it installs, as [In an app](#in-an-app) describes.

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
| `tests/<suite>/run.php` | Isolated checks, without a database. |
| `tests/<suite>/database.php` | Integration checks using a real MySQL or MariaDB server. |
| `tests/run.php` | Hands over to the runner of citomni/testing, which finds and executes all suites; in an app, also those of its packages. |

Both entry-point names may exist in a suite directory; the runner treats them as separate executions. There is no suite registration file and no manual suite list to maintain.

### Isolation and bootstrapping

Every suite runs in its **own PHP process**. This matters when tests define constants, register error handlers, or put a double in place with `class_alias()`. These changes must not leak into another suite.

Suites do not load Composer's autoloader. A package has no `vendor/` to load it from, and that of an app would load the app's copy of the package instead of the checkout under test. In a suite that still has a double of `App`, it could also load the real one first ([Framework classes](#framework-classes)). A suite registers its own autoloader for the namespaces in `src/` and `tests/` and for the other packages it needs; [Other packages](#other-packages) says where it finds them and describes the one exception. Tests must not bootstrap an application configuration just to obtain test database credentials.

A suite owns the resources it creates and nothing else. It gives files, directories and databases run-specific names, removes only those, and ends the processes it starts; [Disposable databases and cleanup](#disposable-databases-and-cleanup) applies this to databases.

All suite entry points are CLI-only. Use this guard at the start of each script.

```php
if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}
```

There is no additional `*_ALLOW_CREATE`, `*_ALLOW_DELETE`, or similar opt-in for the creation and removal of disposable test databases. These operations are part of the database-suite contract, not special execution modes.

## Framework classes

A suite runs the code under test on the real classes of citomni/kernel: `Cfg`, `Arr`, `Mode` and the base classes. It never copies or replaces one. A double drifts from the class it stands in for, and the suite then passes for code that fails in an app. [ADR 0006](../decisions/0006-tests-on-the-real-runtime.md) has the examples behind this rule.

`App` is the real one too. It needs an application root, the Registry of a mode package, and services as definitions, and `TestApp` of [citomni/testing](https://github.com/citomni/testing#testapp) gives it all three: The suite names the Registries of its providers, its cfg and its services, and gets the `App` in its own process or the whole app in a web server. The guide trees show both: [`tests/notices/run.php`](https://github.com/citomni/demo-provider/blob/main/tests/notices/run.php) of citomni/demo-provider uses the `App` in its own process, and [`tests/article-controller/database.php`](https://github.com/citomni/demo-app/blob/main/tests/article-controller/database.php) of citomni/demo-app sends requests to the web server.

- The cfg has the Registry baselines, so a case declares only what it changes, and a missing baseline key fails it as it fails an app.
- A case replaces a service through the service map. The double is a class that `App` can construct, usually a `BaseService`, which takes what the case decides from its options. The options are written to disk, so they never hold a secret.
- The suite gives `TestApp` what every case needs. A case that is about a cfg value, or that needs a double of its own, gives them to `app()` and gets an `App` of its own.
- `class_alias()` is a last resort: It is for a class that the code under test creates with `new`, when the real one cannot serve the purpose of the test.

A helper that merges cfg, such as a Registry baseline and the values of a case, uses `Arr::mergeAssocLastWins()`. `array_replace_recursive()` merges lists by index, where the kernel replaces them.

Suites from before `TestApp` have a double of `App`, most of them in `tests/Support/Kernel/`. It holds the cfg and the services that a case gives it, and the suite puts it in place with `class_alias()` before anything loads the real class. Such a suite is converted when it is next changed, and so is one that replaces other kernel classes.

## Other packages

An app's suites load the packages they need, citomni/kernel included, from the app's own `vendor/`, which `composer install` fills. A package missing there is a fault of the installation, so the suite fails. The rest of this section is about the suites of a package.

Only apps have a `vendor/`. `composer install` never runs in a package root, and `tests/` is `export-ignore` in `.gitattributes`, so a package installed from a dist archive has no `tests/`. A package's suite therefore loads other packages, such as `citomni/kernel` and `citomni/infrastructure`, only from the directory in `CITOMNI_TEST_VENDOR`, which holds them as `<vendor>/<name>` like an app's `vendor/`.

- In an app, the app's runner sets the variable to the app's `vendor/`, as [In an app](#in-an-app) describes.
- To run a package's suites in its own checkout, set the variable yourself: to an app's `vendor/`, or to a directory that holds a checkout of each package under its vendor name, such as `citomni/infrastructure`.
- The variable is the only lookup. A suite never derives a location from its own path, and neither a `vendor/` in the package root nor a sibling directory of the checkout is a fallback.

A suite that loads another package calls `skipWithout()` with the packages' Composer names right after it sets up its autoloader, before its first case and before it connects to anything. A package is present when `<directory>/<vendor>/<name>/composer.json` is a file. When one is missing, the suite prints one `SKIP` line and its totals on STDOUT, and exits with code `0`:

```text
SKIP <suite>/<script>: Needs <packages>; <reason>
0 passed, 0 failed, 1 skipped
```

The reason says what to set when the variable is unset, and names the directory when it is set. The reference implementation is `skipWithout()` in [`tests/Support/cases.php` of citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/tests/Support/cases.php).

A missing package is a limit of where the suite runs, so the suite is skipped. A database server that is down is a fault, so the suite fails. Because `skipWithout()` runs before the suite connects, a suite whose packages are missing is skipped even when the server is down. citomni/testing is the exception: A suite that lacks that package alone fails, as [Shared test tools](#shared-test-tools) describes.

The one exception to not loading Composer's autoloader is a suite that puts no double in place with `class_alias()` and needs libraries outside CitOmni that load only through Composer. It loads `autoload.php` from the directory in `CITOMNI_TEST_VENDOR`, which must then be an app's `vendor/`, and its `skipWithout()` reports a missing `autoload.php` like a missing package. It registers its own autoloader for `src/` and `tests/` in front of Composer's, so that it tests the checkout and not the app's copy of the package. The suites of citomni/mcp work this way; see [`tests/autoload.php`](https://github.com/citomni/mcp/blob/main/tests/autoload.php) there.

## Shared test tools

[citomni/testing](https://github.com/citomni/testing) holds the tools that the suites of several repositories need: the runner, an app and a database for a suite, a web server, a headless browser and the use of a page in it, and temporary directories. Its README lists them and says how each is used. A suite calls a tool there and never copies it. [ADR 0006](../decisions/0006-tests-on-the-real-runtime.md) says why the tools are in a package of their own.

- **An app** installs the package with `composer require --dev citomni/testing`, because its `tests/run.php` needs the runner. `composer install --no-dev` leaves it out of production.
- **A package** with suites lists citomni/testing in `require-dev`. That installs nothing, because `composer install` never runs in a package root, but it says what the suites need. They find it like every other package, in the directory in `CITOMNI_TEST_VENDOR`.

A suite that uses a tool fails without citomni/testing. The tools are part of the suite and not of the code under test, so a missing one is a fault and no limit of where the suite runs. A package's suite checks for it right after `skipWithout()`, so it is still skipped when another package is missing. The reference implementation is `failWithout()` in [`tests/Support/cases.php` of citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/tests/Support/cases.php).

## Reporting and failure handling

Tests report individual checks using a small, stable text format.

| Result | Output | Destination |
| --- | --- | --- |
| Pass | `PASS <check name>` | STDOUT |
| Fail | `FAIL <check name> - <message>` | STDERR |
| Skip | `SKIP <name>: <reason>` | STDOUT |

[When a check is skipped](#when-a-check-is-skipped) says what may report `SKIP`.

Each suite must finish with a summary as its **last non-empty line on STDOUT**, and print no other.

```text
N passed, M failed
N passed, M failed, K skipped
```

Replace `N`, `M`, and `K` with integer counts. Omit the skipped field if no checks were skipped. Exit with code `0` when no check failed, and with a non-zero code when a check failed or the suite could not finish. Do not print debug messages after the summary; the runner parses the last line of STDOUT and passes STDERR through.

Tests fail fast on unexpected PHP and database diagnostics. Configure MySQLi to throw exceptions and convert PHP errors to `ErrorException`.

```php
\mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT);

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});
```

PHP calls the handler for a warning that `@` silences too. The check of `error_reporting()` leaves such a warning alone, as the error handlers of citomni/http and citomni/cli do, so code that uses `@` runs in the suite as it does in an app. A suite can leave the check out when nothing that it runs uses `@`.

An unexpected failure should be visible, not hidden behind a generic success result. A suite must report failures accurately even when a check throws or a child process exits unexpectedly.

### When a check is skipped

Three things report `SKIP`, and the reason on the line says which:

- A concurrency check that is not switched on ([Optional concurrency checks](#optional-concurrency-checks)).
- A package's suite whose packages are missing ([Other packages](#other-packages)).
- A check that the platform cannot run. The platform is the operating system, the file system, the rights of the user who runs the suite, and PHP with its extensions and settings. Examples are POSIX file modes on Windows, an unreadable file when root runs the suite, an extension that the package only suggests, and a program that does not exist for the operating system, such as WebKitGTK outside Linux.

Anything else that is missing is a fault, and the suite fails: a package that an app's own suite loads, citomni/testing for a suite that uses its tools, an extension that the package requires, the database server, and a program that exists for the operating system, such as a browser. A skip there would leave checks unrun in a run that passes.

## The runner

Every package and app has a `tests/run.php`, and running it must execute **all** suite entry points, including those requiring a database connection. The file holds no runner of its own. It hands over to [`\CitOmni\Testing\Runner`](https://github.com/citomni/testing#runner), whose README has the few lines that a package puts in it, and fails when citomni/testing is missing. In an app, citomni/kernel ships the file ([In an app](#in-an-app)). A repository that still has a copy of the runner replaces it when its suites are next changed.

The runner follows these rules.

1. It finds `tests/*/run.php` and `tests/*/database.php` itself; newly added suites require no registration.
2. It runs all `run.php` suites first, in alphabetical order, and then all `database.php` suites, also in alphabetical order.
3. It starts every suite in a process of its own, with the PHP binary and the `php.ini` of the run. Explicit `-d` overrides are not forwarded. The processes inherit the environment, including the shared test variables.
4. Before the first suite, it says under a `== this run` heading when the run started, on which PHP and system, what was asked for, and on which code, as [What a run covers](#what-a-run-covers) describes. It says so once more above the totals. Nothing of this changes how the run ends.
5. It prints a `== <suite>/<script>` heading before each suite and forwards the suite's output unchanged.
6. After the last suite, it lists under a `== time of each suite` heading how long each one took, in seconds and in the order in which they ran. A suite that fails or ends without a summary has its time too.
7. It ends with a `== total (N suites) in <time>` heading, where the time is that of the whole run, and one line with the accumulated counts, which always has all three: `N passed, M failed, K skipped`.
8. It exits with code `1` if anything failed, and with `0` otherwise.

These count as one failure each, besides a failed check:

- A suite that ends without a valid summary, including after a fatal error, that prints more than one, or that returns a non-zero exit code but claims zero failed checks.
- A suite that ran no check and reports none as skipped.
- A suite whose count of skipped checks is not the number of its `SKIP` lines, or with such a line that lacks the name or the reason. Every skipped check has a line of its own, also when several share a reason.
- A suite or a package that cannot be read, such as a link to a checkout that has moved.
- A run in which no check ran. A skip is no failure, but a run in which every suite was skipped has tested nothing, so it must not pass.

A failed database connection does **not** cause a database suite to be skipped ([When a check is skipped](#when-a-check-is-skipped)). A suite that hangs is not stopped: It is the one below the last heading, and Ctrl+C ends the run. The tools of citomni/testing wait for nothing without a deadline, and a suite should not either.

### What a run covers

A result is evidence for the code it ran on, and for nothing else. Whoever passes one on, such as in an issue or with a patch, copies the list under `== this run` with the totals, and does not write it from memory.

The list has the app or the package under test, and the packages that its suites can load: in an app, those whose suites were asked for and every other one in its `vendor/` that is a checkout of its own, and for a package, those of `citomni` and of its own vendor in `CITOMNI_TEST_VENDOR`. They are there also when none of their own suites runs, because a checkout changes apart from the code under test. [Which code a run is about](https://github.com/citomni/testing#which-code-a-run-is-about) in the README of citomni/testing explains every line.

- Only a line that says `clean` ties the run to a commit: Git found no changed and no untracked file there. It also has the tree of that commit. Commits with the same tree have the same files, so a run on a commit that was never pushed can be matched with the one that was made from its patch.
- The runner asks git before the first suite and again after the last. Where the answers differ, the list above the totals has both. Where they do not, the code can still have changed in between.
- A package that is no checkout of its own, such as a copy made by Composer, says so and has no commit.
- A run that was stopped has the list only at the beginning. It covers the suites that have a summary, and is incomplete.

### Example output

Output of `php tests/run.php` in `citomni/demo-provider@67ba543`, run on PHP 8.5.14 under Linux, with most `PASS` lines left out (`...`):

```text
== this run
started: 2027-01-01T21:52:45Z
PHP: 8.5.14
system: Linux 6.18.44-fc-v5796 #1 SMP PREEMPT_DYNAMIC @0 x86_64
asked for: every suite of the package
code as git saw it before the first suite:
  citomni/demo-provider@67ba543b2fe3: clean, tree 8e4944da3a56
  citomni/http@935c24e90a77: clean, tree ad929feeba00
  citomni/infrastructure@f00494bd906a: clean, tree abfba535025d
  citomni/kernel@1c8b52db583c: clean, tree 3dc213682651
  citomni/testing@07f8c6777b43: clean, tree d8eb1d0661bf

== notice-management/run.php
PASS A post to end a notice answers 404 when its id is no positive int, before it checks the CSRF token
1 passed, 0 failed

== notices/run.php
...
PASS SchedulingPolicy allows a notice with or without an end
...
15 passed, 0 failed

== notices/database.php
...
PASS listActive() returns only current notices, newest start first, within the limit
...
14 passed, 0 failed

== time of each suite
   0.10 s  notice-management/run.php
   0.03 s  notices/run.php
   0.07 s  notices/database.php

== this run
started: 2027-01-01T21:52:45Z
PHP: 8.5.14
system: Linux 6.18.44-fc-v5796 #1 SMP PREEMPT_DYNAMIC @0 x86_64
asked for: every suite of the package
code as git saw it before the first suite, and after the last where that differs:
  citomni/demo-provider@67ba543b2fe3: clean, tree 8e4944da3a56
  citomni/http@935c24e90a77: clean, tree ad929feeba00
  citomni/infrastructure@f00494bd906a: clean, tree abfba535025d
  citomni/kernel@1c8b52db583c: clean, tree 3dc213682651
  citomni/testing@07f8c6777b43: clean, tree d8eb1d0661bf

== total (3 suites) in 0.25 s
30 passed, 0 failed, 0 skipped
```

The headings show the relative paths needed to run a suite directly. `tests/run.php` is not itself a suite and does not have a suite README or a fixed expected total.

### In an app

A package's `tests/run.php` runs the suites of that package in its own checkout. An app's runs its own suites and then the suites of its installed packages, each under a `== <vendor>/<package> <suite>/<script>` heading. Without arguments, it takes the packages of the vendors that the app's `tests/vendors.php` lists, or of `citomni` when the app has no such file. A list that cannot be read or used fails the run, and so does a listed vendor without an installed package. A package named as an argument runs whatever its vendor. The runner sets `CITOMNI_TEST_VENDOR` to the app's `vendor/` for every suite, replacing an inherited value. It finds and starts the suites of a package itself, so a package whose suites are all skipped does not fail the run of the app.

A package found through the vendor list without suites, such as one installed from a dist archive, appears under `== packages without suites`. It is neither run nor counted as skipped, so a passing app run does not mean that every installed package was tested. A named package without suites fails the run.

[citomni/kernel](https://github.com/citomni/kernel#app-test-runner) ships the app's `tests/run.php`, which citomni/installer writes, so an app neither copies nor commits it. In prod, that file runs no suite and exits with code `1`; it does not stop a suite script that is run directly. [Package suites](https://github.com/citomni/demo-app/blob/main/tests/README.md#package-suites) in citomni/demo-app describes the arguments and the app's list of vendors.

## Shared environment variables

The testing convention defines **exactly three** environment variables shared by CitOmni packages.

| Variable | Meaning | Default when unset |
| --- | --- | --- |
| `CITOMNI_TEST_PASSWORD` | Password for the local MySQL/MariaDB test connection. | No password. |
| `CITOMNI_TEST_PARALLEL` | Set to `1` to enable optional multi-process concurrency checks. | Such checks are skipped. |
| `CITOMNI_TEST_VENDOR` | Directory that holds the other packages a package's suite loads, citomni/kernel and citomni/testing included, as `<vendor>/<name>` like an app's `vendor/`. | A package's suite that loads another package is skipped with one `SKIP` line, and a package's `tests/run.php` fails. |

Do not introduce package-specific variables such as `AUTH_TEST_PASSWORD`, app-specific prefixes, overrides for host/user/port, or environment-variable fallback chains. A new shared `CITOMNI_TEST_*` variable is justified only by a concrete need that the existing variables cannot meet; do not add one preemptively for symmetry. `CITOMNI_TEST_VENDOR` meets such a need: A package has no `vendor/`, and PHP resolves an app's link to a package from a path repository to the package's checkout, so a suite cannot find the app's `vendor/` from its own path.

Downstream packages adopting this testing convention use the same variables. Framework code must not depend on names that belong to a consuming application or a separate vendor.

Environment variables are inherited by suite processes, and by any child workers started without an explicit replacement environment. **Never pass database passwords as command-line arguments**, embed them in source code, or print them in output or logs.

## Database integration tests

A database suite runs against a real local MySQL or MariaDB server. It must not rely on application configuration or alternate connection settings.

### Connection contract

A suite connects through `TestDatabase` of [citomni/testing](https://github.com/citomni/testing#testdatabase), which uses these exact parameters.

| Setting | Value |
| --- | --- |
| Host | `127.0.0.1` (TCP) |
| Port | `3306` |
| Username | `citomni_test` |
| Password | `CITOMNI_TEST_PASSWORD`, or empty if unset |
| Character set | `utf8mb4` |

The rights of that user end at the databases whose names start with `citomni_test_`, so a suite that selects a wrong database cannot change one that holds anything else. The [README](https://github.com/citomni/testing#the-user-of-the-test-databases) of citomni/testing has the statements that create the user. Even so, use an **isolated local development database server**. Never point these tests at a production database or a server holding data that cannot be replaced.

Suites from before `TestDatabase` have a helper of their own and connect as `root`, with the same password variable. They change to `TestDatabase` when they are next changed. Until then, both users need the same password.

### Disposable databases and cleanup

Each invocation creates **one uniquely named database**, using a random suffix to avoid collisions between runs. `TestDatabase::create()` names it `citomni_test_<package>_<suite>_` followed by 12 random hex digits, with `utf8mb4` and `utf8mb4_unicode_ci`.

Import and exercise the schema there. The database is dropped with `drop()` or when the suite ends, also through an uncaught exception, and never by its name: The object that created it drops **only that exact database**. Do not modify or clean up other databases, including other test runs that may be executing at the same time.

Database setup, failure reporting, and cleanup must remain explicit. There is no create/drop authorization environment variable, and missing server access is a failure rather than a skip. For a package's suite, a missing package is a skip, and the check for it comes before the connection ([Other packages](#other-packages)).

### Current schema and migration tests

For a package or an app with SQL files, the complete schema file is the **current complete schema**. It already contains changes from prior migrations. Never import that current schema and blindly replay historical migrations on top of it. `sql/README.md` of the guide trees, in [citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/sql/README.md) and [citomni/demo-app](https://github.com/citomni/demo-app/blob/main/sql/README.md), names the file and describes migrations.

To test a particular migration, construct its **pre-migration schema** deliberately.

1. Start with the current schema file and reverse precisely what the migration under test changes: Remove what it adds, and restore what it renames, alters or drops.
2. Verify that each reversal matched **exactly as often as intended**, usually once. A silent mismatch makes the test invalid.
3. Import the resulting pre-migration schema into the temporary test database, and insert rows when the migration must carry data over.
4. Execute the corresponding migration from `sql/migrations/` and assert the intended result.

Tests must refer only to files that actually exist. When a migration or documentation file moves, update the associated paths in tests and documentation in the same change.

## Programs outside PHP

A check may need a program outside PHP, such as a browser. The suite looks for the program in its usual places on the operating system and on `PATH`; no environment variable selects it. When the program is missing, the suite fails with the places where it looked, unless the program does not exist for the operating system ([When a check is skipped](#when-a-check-is-skipped)).

For a browser, the suite uses `\CitOmni\Testing\Chromium` of citomni/testing, which finds Chrome, Chromium or Edge and throws with the places where it looked when there is none. The [browser suite](https://github.com/citomni/mcp/blob/main/tests/browser/README.md) of citomni/mcp works this way.

A check may also be written in another language when PHP cannot do the job, such as driving WebKit from Python. It still runs through `tests/run.php`: A suite in PHP starts it, reports its results in the format above, and fails when it ends without them.

## Optional concurrency checks

Checks of **concurrency between simultaneous processes**, such as races and lock contention, are opt-in. They run only when `CITOMNI_TEST_PARALLEL=1`; otherwise they report `SKIP <name>: <reason>`, including a clear instruction for enabling them. A suite that merely uses another process, such as PHP's built-in web server or a browser, is not optional, and database suites are not optional just because MySQL/MariaDB is unavailable.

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

Without the explicit value `1`, multi-process concurrency checks remain skipped. The runner still includes their skipped counts in its totals.

## Setting the variables on Windows

Set `CITOMNI_TEST_PASSWORD` to the password of the test user **once**, as a persistent user environment variable. This avoids configuring every terminal session and avoids typing the password directly into PowerShell history.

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
- **Run on the real framework.** Replace no class of citomni/kernel, as [Framework classes](#framework-classes) describes.
- **Make each result observable.** Emit `PASS` or `FAIL` for each check, `SKIP` only where [When a check is skipped](#when-a-check-is-skipped) allows it, and the required summary as the final line. Fail with a non-zero exit code when appropriate.
- **Demonstrate regressions.** A regression test must be shown to fail against the code *without* the fix it protects; merely passing after a fix is not enough to establish that the test catches the bug.
- **Document how to run the suite.** The suite `README.md` must state the direct command and expected totals, including differences when optional checks are enabled. A suite that loads other packages also names them and states its total without them, `0 passed, 0 failed, 1 skipped`. Update those totals whenever checks change. A suite that needs a program outside PHP names it and says where it looks for it, or links to the README of the tool that does.
- **Follow CitOmni code conventions.** Use PHP 8.5+, `declare(strict_types=1);`, the license header that matches the package, PSR-1/PSR-4 naming, tabs for indentation, K&R braces, and English PHPDoc and comments, as [File layout](https://github.com/citomni/demo-provider/blob/main/src/README.md#file-layout) and [Code style](https://github.com/citomni/demo-provider/blob/main/src/README.md#code-style) in the guide trees describe.

See [CitOmni Coding & Documentation Conventions](./CONVENTIONS.md) for the wider style and documentation rules.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| A `database.php` suite fails to connect | Confirm that MySQL/MariaDB is listening on `127.0.0.1:3306`, that the user in the message exists, `citomni_test` or, for a suite from before `TestDatabase`, `root`, and that `CITOMNI_TEST_PASSWORD` is present when required. |
| A suite fails with `ended without totals` | The process terminated before emitting a valid final total, or printed additional non-empty output afterward. Run that suite directly to inspect its diagnostics. |
| A run reports a failure but the suite claims `0 failed` | The line that starts with `FAIL` and the suite's heading says why. After a non-zero exit code, check the suite's own error output rather than trusting its summary alone. |
| `tests/run.php` fails because no check ran | Every suite was skipped. Each `SKIP` line says why. |
| PHP cannot redeclare `CitOmni\Kernel\App` | Something loaded the kernel's `App` before the double was in place. Set the alias right after the suite's own autoloader, and do not load Composer's. |
| A concurrency check is skipped | Set `CITOMNI_TEST_PARALLEL=1` when the concurrency checks are required. |
| A package's suite reports one `SKIP` line and `1 skipped` | `CITOMNI_TEST_VENDOR` is not set in this process, for example because the terminal is older than `setx`, or it points to a directory without `<vendor>/<name>/composer.json` for a package the suite needs. A suite that loads Composer's autoloader also needs `autoload.php` there. |
| A package's suite fails because citomni/testing is missing | The directory in `CITOMNI_TEST_VENDOR` holds the other packages but not this one. In an app, run `composer require --dev citomni/testing`. |
| A migration test fails after a schema change | Check that it starts from a deliberately constructed pre-migration schema, that each reversal matched as intended, and that its file paths still exist. |

[Troubleshooting](https://github.com/citomni/testing#troubleshooting) in the README of citomni/testing is about its tools, such as a served app that answers 404.

A clean test run ends with a valid total and exit code `0`. A failing test run gives a non-zero exit code, including when a suite crashes before reporting its own results. A clean run is evidence only for what it ran, on the code that it [covers](#what-a-run-covers): Skipped checks, and packages listed under `== packages without suites`, were not tested.
