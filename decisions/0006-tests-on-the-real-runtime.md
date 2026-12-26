# ADR 0006: Tests on the real runtime instead of copies of the framework

## Context

A suite needs more than its checks: Something that runs it, an `App` for the code under test, and often a test database, a web server or a browser. When every repository has its own copy of these, a fix reaches one repository at a time, and the copies come to mean different things.

A copy of the framework itself is worse, because the suite then runs on behavior that no app has. The [`Cfg` double](https://github.com/citomni/http/blob/6d4288f3ab979f76734b271858acc9f19de7b3cb/tests/bootstrap.php#L21-L32) in `citomni/http@6d4288f` supports neither array syntax, `foreach` nor `count()`, and the [`Arr` double](https://github.com/citomni/cli/blob/704fde762fd9bd9632530076ea2712cc4801bb9c/tests/error-handler/doubles.php#L64-L82) in `citomni/cli@704fde7` merges lists by index, where the kernel replaces them.

`App` is the one class of the kernel that a suite cannot simply create. It reads a config directory in an application root, needs the Registry of a mode package, and takes services only as definitions. The root also places the packages: Their templates, language files and icons are found in its `vendor/`.

## Decision

A test is a controlled execution of CitOmni, not a second implementation of it.

- **The real classes.** Suites run on the production code of the framework. No suite copies or replaces a class of citomni/kernel, or reimplements its merge or cfg semantics. A collaborator is replaced only where the real one cannot serve the purpose of the test: A service through its id in the service map, and a class that the code under test creates with `new` through `class_alias()`, as a last resort.
- **The real `App`.** A test app is the real `App`, constructed in an application root that is made for the suite, with the real Registries of the mode package and the providers. The `vendor/` of that root holds copies of the templates, language files and icons of the packages, taken from where the autoloader loads their Registries, so they are of the same version as the code.
- **Tools in one development package.** What the suites of several repositories need belongs in [citomni/testing](https://github.com/citomni/testing): The runner, the test app, the test database, the check of cfg reads, the test server and the browser driver. Apps have the package in `require-dev`, so no production install holds it. It is a box of tools and not a test framework: A suite calls the tools it needs, and a tool is made when a suite needs it, not before. What suites have in common is what their results mean, not how they test.
- **One runner.** It depends on no `App`, no cfg, no Composer autoloader and no other package, so it also runs the suites of a broken kernel. The `tests/run.php` of a repository only hands over to it; in an app, citomni/kernel ships that file in its scaffold. A check may be written in another language, such as Python for WebKit, and still runs through the runner.
- **A database user of its own.** Test databases have the prefix `citomni_test_`, and suites reach them as the user `citomni_test` instead of `root`.

The README of citomni/testing lists the tools that exist. For a tool that is not there yet, the testing guide holds the rule that applies until it is.

## Rejected alternatives

- **Copies in every repository, seeded by the skeletons.** They drift, and a skeleton is read once, when a repository is created from it.
- **Doubles of the kernel, with a test that compares them with it.** Such a test covers only what someone wrote a case for, and `Cfg`, `Arr`, `Mode` and the base classes need no double: They depend on nothing outside the kernel.
- **A way into `App` for tests**, such as a second constructor, `setService()`, a test flag or a test mode. Production code would change for the sake of tests, and a suite would still need the application root, from which the caches, the logs and the packages are found.
- **The tools in the runtime packages**, each in a `testing/` folder of the package that owns its subject. Every production install would carry them or rely on the deployment to remove them, a browser driver has no natural home there, and a change to a tool would be a release of a runtime package. All of them in citomni/kernel would also teach the kernel the services and cfg of other packages.
- **Links to the checkouts in the `vendor/` of a test app.** PHP does not report a junction of Windows as a link, so a removal of the root that recurses into one empties a checkout. A symbolic link needs a right there that a developer may not have. What an app looks for in `vendor/` is a few small files: Copying those of seven packages took 4 ms on Linux.
- **A test app that finds its packages outside `vendor/`, or gets them from Composer.** Finding them elsewhere would change the production code, and the test adapts to the production layout, not the other way round. An install is slow, and Composer would choose the versions, so the run would not test the checkout and the packages in `CITOMNI_TEST_VENDOR`.
- **Attributes such as `#[Test]`.** PHP reads them only through reflection, the mechanism that [ADR 0002](./0002-explicit-maps.md) rejects for wiring. A suite is plain PHP that sets up what it needs.
- **Suites organized by layer.** A contract, such as the lifecycle of a feature, crosses Registry, Service, Repository and Operation. Split by layer, it becomes several suites with the same setup.
- **`root` for the database suites, or a user with rights on every database with `_test_` in its name.** A suite that selects the wrong database can change every database that its user reaches. A reserved prefix gives the user a boundary that holds only databases of suites.

## Consequences

- Every suite of a package needs the directory in `CITOMNI_TEST_VENDOR`, also one that needs no database, and a defect in the kernel fails suites across packages.
- An app needs citomni/testing to run any suites with its `tests/run.php`. Without the package, the file fails, and so does a suite that uses a tool, instead of being skipped, because the tools are part of the suite.
- A fix to a tool reaches every suite with `composer update`, and so does a mistake. The package is versioned apart from the runtime packages and has to follow them: A change to how `App` is constructed changes the test app in the same round.
- A test app also exercises the Registry baselines, the merge order and the cfg semantics, so a missing baseline key ([Cfg Access](../reference/cfg-access.md) R7) fails the test instead of passing with cfg that the case declared.
- A service double is a class that `App` can construct from a service map. Its options are written to disk in the root of the test app, so they never hold a secret.
- Controllers, Commands, templates and the Registry can be tested in their own package, against a test app or as a full request or command in a process of its own.
- A package that looks for a new kind of file in `vendor/`, besides templates, language files and icons, does not find it in a test app until citomni/testing copies it too.
- Every machine that runs database suites needs the user `citomni_test`, confined to the prefix. In MariaDB, a wildcard grant does that. MySQL has deprecated wildcards in such grants since [8.0.35](https://dev.mysql.com/doc/relnotes/mysql/8.0/en/news-8-0-35.html), so there it takes a server or instance for the tests alone.

## Where the rule lives

- [Testing Guide](../contribute/testing-guide.md): What a suite runs on, how it finds other packages and the shared tools, how it reports and when it fails, the runner and the database contract.
- The [README](https://github.com/citomni/testing#readme) of citomni/testing: The tools and how each is used.
- [tests/README.md](https://github.com/citomni/demo-provider/blob/main/tests/README.md) in citomni/demo-provider and [tests/README.md](https://github.com/citomni/demo-app/blob/main/tests/README.md) in citomni/demo-app: How to write a suite.
