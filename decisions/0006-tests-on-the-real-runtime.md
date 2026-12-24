# ADR 0006: Tests on the real runtime instead of copies of the framework

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-12-05

---

The place that this record gives the shared test tools no longer applies: They go in a development package, citomni/testing, instead of `testing/` folders in the runtime packages. The record is rewritten when that package is made.

## Context

At the date of this record, the test infrastructure of the repositories in the citomni organization is copied into each of them instead of installed. 20 repositories commit their own aggregate runner, `tests/run.php`, and citomni/kernel ships a second implementation of the same mechanics as the runner of an app. 58 files in 22 repositories define their own case runner, such as `test()`, `check()` and `done()`, and not always with the same meaning: `check()` runs a case in one repository and asserts a condition in another. 9 repositories copy the scan that checks the cfg reads in `src/` against the Registry baseline. A copy changes one repository at a time, and a copy in a skeleton is read once, when a repository is created from it.

The copies include the framework itself. 15 repositories replace kernel classes with doubles, among them 13 classes in 11 repositories that stand in for `CitOmni\Kernel\Cfg`. The doubles have drifted from the kernel and from each other:

- The `Cfg` doubles of citomni/demo-provider, citomni/infrastructure and citomni/http return a new node for every read and support neither array syntax, `foreach` nor `count()` ([Cfg Access](../reference/cfg-access.md) section 3, B7, B16). The one in [`tests/bootstrap.php`](https://github.com/citomni/http/blob/6d4288f3ab979f76734b271858acc9f19de7b3cb/tests/bootstrap.php#L21-L32) of citomni/http also returns `[]` as an array and answers `false` to `isset()` for a key that holds `null` (B5, B11); the one in `tests/support/doubles.php` of the same package does neither.
- The `Cfg` double of citomni/authenticate is writable, so a cfg write in `src/` (R8) passes its suites.
- citomni/cli replaces [`Arr::mergeAssocLastWins()`](https://github.com/citomni/cli/blob/704fde762fd9bd9632530076ea2712cc4801bb9c/tests/error-handler/doubles.php#L64-L82) with `array_replace_recursive()`, which merges lists by index where the kernel replaces them, and `BaseCommand` with a double that [parses arguments](https://github.com/citomni/cli/blob/704fde762fd9bd9632530076ea2712cc4801bb9c/tests/cache-commands/doubles.php#L305-L350) its own way. citomni/admin, citomni/authenticate, citomni/cms and citomni/findability also build the cfg of a mode with `array_replace_recursive()`.

`App` is the one kernel class that a test cannot simply create: It reads a config directory, needs `CITOMNI_APP_PATH` and the Registry of a mode package, and takes services only as definitions. citomni/upload [gives this as its reason](https://github.com/citomni/upload/blob/bd91f0eb461c043fb308091bfa2acb7886c027c7/tests/bootstrap.php#L25-L27) to replace `BaseService`, while it loads the real `Cfg` and `Arr` from `CITOMNI_TEST_VENDOR`. The suites of citomni/kernel already [construct the real `App`](https://github.com/citomni/kernel/blob/6a4dcffc2b415daa7795236aeeb81129e92c4e0b/tests/app-cache/run.php#L49-L55) in a temporary application root, with a fixture in place of the Registries of the mode packages.

`CITOMNI_APP_PATH` places more than caches and logs. A package `vendor/name` is found as `CITOMNI_APP_PATH . '/vendor/vendor/name'` by the template layer in the Registries of six packages, by the `Txt` service of citomni/infrastructure and by the `Icon` service of citomni/http.

## Decision

A test is a controlled execution of CitOmni, not a second implementation of it.

- Tests run on the production code of the framework. No test copies framework code, replaces a kernel class or reimplements the kernel's merge or cfg semantics. A collaborator is replaced only where the real one cannot serve the purpose of the test: A service through its id in the service map of the test app, and a class that the code under test creates with `new` through `class_alias()`, as a last resort.
- Each package ships the test support for what it owns, in a `testing/` folder that is part of the installed package, is never autoloaded, and is a public contract for other packages and apps. `tests/` stays the package's own suites.
    - citomni/kernel: The runner, the case runner, the test environment, the test app, and the check of cfg reads against a Registry. It names no service of another package.
    - citomni/infrastructure: The test database, and the service overrides that keep a suite away from the database, mail and outbound HTTP until the suite chooses the real services.
    - citomni/http and citomni/cli: Support for a full request or command, when a suite needs it.
- The runner depends on no `App`, no cfg, no Composer autoloader and no other package, so it also runs the suites of a broken kernel. Each suite runs in its own process. A suite fails when it ends without its summary, exits non-zero without a failed check, runs no case or exceeds its time limit.
- The test environment creates a fresh application root for a suite: `config/` from the providers, cfg and service overrides that the suite names, a writable `var/`, and `vendor/` with links to the package under test and to the packages that the suite names. The links and the autoloader come from the same map of package sources, so code, templates, SQL and language files come from the same version. The environment removes its links before its root, and its removal never follows a link. After creation, what happens to `var/` is the suite's choice.
- The test app is the real `App`, constructed in that root with the real Registries of the mode package and the providers. A mode kernel, which installs the mode's error handler, boots only in a subprocess, for a full request or command. The test environment also serves suites that need a root without an `App`, such as those of citomni/installer.
- Every repository keeps `tests/run.php` as a thin entry point that hands over to the runner, citomni/provider-skeleton included. In an app, it is the file that the scaffold manifest of citomni/kernel writes.
- Test databases are named with the prefix `citomni_test_` and reached as the user `citomni_test` instead of `root`. How a server confines that user to the prefix belongs to the developer's setup, not to the framework contract.

## Rejected alternatives

- **Copies in every repository, seeded by the skeletons.** They drift, as above, and a skeleton is read once.
- **One set of kernel doubles with a test that compares them with the kernel.** Such a test covers only what someone wrote a case for, and the real classes need no double: `Cfg`, `Arr`, `Mode` and the base classes depend on nothing outside the kernel.
- **A way into `App` for tests**: A second constructor, `setService()`, a test flag or `Mode::TEST`. It would change a final production class for tests, and it would not spare the application root, from which the caches, the logs, the template cache and the package lookups derive.
- **A separate citomni/testing package.** Every app would need it as a dev dependency, and the directory in `CITOMNI_TEST_VENDOR` a checkout of it. citomni/kernel is already in every app and in the dependency tree of every package, and the test app follows the construction contract of `App`, which citomni/kernel releases.
- **All test support in citomni/kernel.** Kernel would learn the service ids and cfg of other packages, against the ownership that the rest of CitOmni follows.
- **Finding packages outside `CITOMNI_APP_PATH/vendor/`, so that tests need no links.** The test environment adapts to the production layout, not the other way round.
- **A Composer install for each test environment.** It is slow, and Composer would choose the versions, so the run would not test the checkout and the packages in `CITOMNI_TEST_VENDOR`.
- **Attributes such as `#[Test]` or `#[RequiresDatabase]`.** They add a convention that is read by reflection, the mechanism that [ADR 0002](./0002-explicit-maps.md) rejects for wiring. A suite is plain PHP that sets up its environment itself.
- **Suites organized by layer.** A contract, such as the lifecycle of a feature, crosses Registry, Service, Repository and Operation. Split by layer, one contract becomes several processes with the same setup.
- **`root` for the database suites.** A suite that selects the wrong database can change any database on the server; the name check in `drop()` covers only the drop.
- **A grant on every database whose name contains `_test_`.** It also reaches databases that no suite created. A reserved prefix gives the user a boundary that names CitOmni.

## Consequences

- Every suite of a package runs on the real kernel and needs `CITOMNI_TEST_VENDOR`, also an isolated one, and a defect in the kernel fails suites across packages. The runner states what it tests, where it was loaded from and the directory in `CITOMNI_TEST_VENDOR`.
- A test that boots an app also exercises the Registry baselines, the merge order and the cfg semantics, so a missing baseline key ([Cfg Access](../reference/cfg-access.md) R7) fails the test instead of passing with cfg that the case declared.
- A service double is a class that `App` can construct from a service map. Its options are written to disk in the test root, so they never hold a secret. [ADR 0005](./0005-contracts-for-extension-seams.md) keeps its reason: A test replaces a service by its id, now in the service map of the test app instead of on an `App` double.
- Commands, Controllers, templates and the Registry can be tested in their own package, against a test app or as a full command or request in a subprocess.
- A fix to the runner reaches an app with `composer update`; the managed `tests/run.php` changes once.
- Production installs carry the `testing/` folders of citomni/kernel and citomni/infrastructure. Nothing loads them at runtime, and the prod stub of an app's `tests/run.php` stays.
- Every machine that runs database suites needs the user `citomni_test` with rights on the databases with the prefix `citomni_test_`. MariaDB can confine the user with a wildcard grant. MySQL has deprecated wildcards in database-level grants since [8.0.35](https://dev.mysql.com/doc/relnotes/mysql/8.0/en/news-8-0-35.html), so there a dedicated server or instance does it.
- The overrides of citomni/infrastructure keep registered services away from the database, mail and outbound HTTP. They do not stop code that opens a connection itself.
- citomni/demo-provider and citomni/demo-app are converted first, as the reference. The other repositories switch when they are next changed.

## Left open

- Links on Windows: Junctions or symbolic links. PHP has historically not reported junctions as links, so the removal relies on the links that the environment created and on where a path resolves, and a regression test proves that a file in the target of a link survives the removal.
- The time limit: Its default, how a suite raises it, and how the runner stops the processes that a suite started.
- The names and API of the test environment, the test app and the case runner.
- Which overrides citomni/infrastructure ships, and how a database suite replaces them with the real services.
- Commands in citomni/cli that use the runner.

## Where the rule lives

- [Testing Guide](../contribute/testing-guide.md): The runner, the entry points, the environment variables and the database contract.
- `testing/README.md` in citomni/kernel and in citomni/infrastructure: The test support of each package.
- [tests/README.md](https://github.com/citomni/demo-provider/blob/main/tests/README.md) in citomni/demo-provider and [tests/README.md](https://github.com/citomni/demo-app/blob/main/tests/README.md) in citomni/demo-app: How to write a suite.
