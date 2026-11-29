# ADR 0004: An Operation only when it earns its existence

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-11-29

---

## Context

The decision is older than this record. CitOmni code used to have a Model layer, and "Model" had come to mean anything from query code to workflow logic. In March 2026 the first version of `concepts/architecture.md` split it into Repository and a layer then called Core, introduced only where it earns its existence, and the kernel [replaced `BaseModel`](https://github.com/citomni/kernel/commit/07e22e2264271fe72e0c6800fa7fd6e1493284de) with `BaseRepository` and `BaseCore`. The next day [`BaseCore` became `BaseOperation`](https://github.com/citomni/kernel/commit/b7c913e216d1f44ced421c6268837cba8b658d42), because "Core" was too vague and risked becoming a bucket for anything. A [study](../research/transport-agnostic-action-layering-2026-03-09.md) of the same day evaluated the layer under the name Action.

One application serves HTTP and CLI, and long jobs run outside the request. A workflow that more than one of them starts needs a home that belongs to none of them.

## Decision

The Model layer is split by responsibility: A Repository owns persistence, and an Operation owns the decisions of one domain action, apart from any transport.

An Operation is not a mandatory layer. It is written only where it earns its existence, and otherwise the adapter calls the Repository directly. The Operation guide names the cases.

## Rejected alternatives

- **Keeping the Model layer.** One kind of class for persistence, rules and workflow tends to grow into a class that does everything, and in review it is hard to tell who decides and who stores.
- **An Operation for every action**, as use cases in Clean Architecture or a mandatory application service layer would have it. For plain CRUD it only wraps one Repository call: One more class and one more hop with nothing to decide.
- **Workflows in the adapters**, as in thin MVC without an orchestration layer. The same decisions would be written once per transport.

## Consequences

- There are two legitimate paths through the code, adapter to Repository and adapter to Operation, and the choice is made per feature against the cases in the guide. An Operation that merely forwards a Repository call without adding domain behavior is a finding in review.
- A workflow is written once. Controllers, Commands and job handlers call the same Operation and turn its result into their own output.
- The boundaries rest on the guides, naming and review, not on the type system. Nothing in PHP stops an Operation from reading the session or running SQL.

## Where the rule lives

- [When an Operation earns its existence](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md#when-an-operation-earns-its-existence) in the Operation guide of citomni/demo-app, and the [Repository guide](https://github.com/citomni/demo-app/blob/main/src/Repository/README.md).
- [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes): The three invariants, and the shortest architecture that keeps them.
- [Recommended usage pattern](https://github.com/citomni/kernel#recommended-usage-pattern) in the citomni/kernel README.
