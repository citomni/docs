# ADR 0004: An Operation only when it earns its existence

## Context

One application serves HTTP and CLI, and long jobs run outside the request. A workflow that more than one of them starts needs a home that belongs to none of them.

## Decision

Persistence and decisions are kept apart: A Repository owns persistence, and an Operation owns the decisions of one domain action, apart from any transport.

An Operation is not a mandatory layer. It is written only where it earns its existence, and otherwise the adapter calls the Repository directly. The Operation guide names the cases.

## Rejected alternatives

- **One Model layer for both.** One kind of class for persistence, rules and workflow tends to grow into a class that does everything, and in review it is hard to tell who decides and who stores.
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
