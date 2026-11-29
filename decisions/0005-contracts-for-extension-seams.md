# ADR 0005: Contracts only at deliberate extension seams

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-11-29

---

## Context

The decision is older than this record: Contract became a category of its own in `concepts/architecture.md` in [June 2026](https://github.com/citomni/docs/commit/512a4906e24aca46aae0c8e9fcbbfffbe6573c5e), two days after citomni/jobrunner [introduced](https://github.com/citomni/jobrunner/commit/796148186a6e9c402e1413801536ed0a28918617) `JobHandlerInterface`, which apps and packages implement for each job type. The reasons were recorded under [Contract](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md#contract) in that document.

In many PHP code bases a service comes with an interface, so that a container can inject any implementation and a test can replace it with a mock. CitOmni has no DI container ([ADR 0001](./0001-app-as-service-locator.md)). A package still needs a stable seam where it calls code that others write.

## Decision

Interfaces are not written by default. A deliberate, documented extension seam, where other code implements an interface or types against it, gets a Contract: An interface in a folder of its own, treated as public API. An interface that belongs to one layer's own pattern stays in that layer's folder.

## Rejected alternatives

- **An interface for every service, or at every layer boundary**, as dependency inversion in Clean Architecture would have it. An interface that merely mirrors one concrete class adds a declaration and a contract to maintain, but no seam. CitOmni writes concrete classes until an abstraction serves an identified purpose.
- **Interfaces made only for tests.** A test replaces a service through its id on an `App` double, so it needs no interface of its own.

## Consequences

- Interfaces are rare. An app usually has none: It implements the Contracts of its packages, such as a job handler.
- A Contract is expensive to change. Implementations are written from its PHPDoc by people who never read the package, and a changed signature breaks every one of them.
- An implementation is plugged in explicitly, usually by its class name in cfg, and the owner of the Contract creates it, in line with [ADR 0002](./0002-explicit-maps.md).
- Outside Contracts, an application adapts a package through the maps, by overriding a service id, a route or a command, and by extending its classes, which the guides require to be open for that purpose.

## Where the rule lives

- [src/Contract/README.md](https://github.com/citomni/demo-provider/blob/main/src/Contract/README.md) in citomni/demo-provider for packages, and [src/Contract/README.md](https://github.com/citomni/demo-app/blob/main/src/Contract/README.md) in citomni/demo-app for applications.
- [`JobHandlerInterface`](https://github.com/citomni/jobrunner/blob/main/src/Contract/JobHandlerInterface.php) in citomni/jobrunner is a Contract in use.
