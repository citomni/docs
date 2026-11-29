# ADR 0001: The App as service locator instead of a DI container

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-11-29

---

## Context

The decision is older than this record: citomni/kernel has handed out services by id through the `App` since its [first commit](https://github.com/citomni/kernel/commit/f3267e555da1efb20f508d50b744ede2b0323ec6) in September 2025, and the reasons were written down in `concepts/architecture.md`, which is kept at the tag [`pre-rewrite`](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md).

Most code needs collaborators, such as cfg, the database and the log, and PHP builds them anew for every request and CLI process. The usual answer in PHP frameworks is a dependency injection container, which builds each class with the collaborators that its constructor declares.

## Decision

The `App` is the one object that App-aware code is given. It holds the merged cfg and the service map. Code asks it for a service by id, and the service is created on first use and reused for as long as that `App` lives, which is normally one request or one CLI process. Classes that are not services, such as Operations and Repositories, are created with `new` by their caller, which passes the `App` on. This is the service locator pattern: Code fetches its collaborators instead of having them injected.

## Rejected alternatives

- **A DI container with constructor injection.** Every class declares its collaborators and the container wires them, so the wiring lives in the container instead of in the code that a reviewer reads. Lazy and compiled containers keep the runtime cost down, but bring machinery of their own. CitOmni reaches collaborators through one shared `App` instead, with explicit service access on demand and no per-class wiring.
- **Narrow constructors per layer**, such as a Repository that gets only a database connection. A layer's boundary is its responsibility, not what its constructor withholds, and through the `App` every Repository shares one db service and reads its cfg without further wiring.

## Consequences

- An unused service is never constructed, and a used one is constructed once per `App`.
- The call graph shows at the call site: `new` for an Operation or a Repository, an id for a service.
- A class's collaborators are not in its signature, and the type system does not stop an Operation from using an HTTP-only service. The guides name the services a layer must not use, and review enforces it.
- App-aware classes depend on CitOmni's `App`, which ties them to the framework. A [study from March 2026](../research/transport-agnostic-action-layering-2026-03-09.md) names that coupling as the price of the lower overhead.
- A service is replaced through its id: An application maps the id to its own class, and a test registers a double under the id on an `App` double.

## Where the rule lives

- [Service resolution](https://github.com/citomni/kernel#service-resolution) and [Base classes shipped by the kernel](https://github.com/citomni/kernel#base-classes-shipped-by-the-kernel) in the citomni/kernel README.
- [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in citomni/demo-app: Who creates each kind of class.
- The [Service guide](https://github.com/citomni/demo-app/blob/main/src/Service/README.md), and [Boundaries](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md#boundaries) in the Operation guide.
