# ADR 0003: Arrays instead of an ORM

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-11-29

---

## Context

The decision is older than this record: The first version of `concepts/architecture.md`, in March 2026, already named a full ORM abstraction layer among CitOmni's [non-goals](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md#non-goals) and asked for arrays with known keys and types. Its section [Data Shapes And Contracts](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md#data-shapes-and-contracts) gave the reasons.

Data travels from the database through Repositories and Operations to the adapters that turn it into output. The usual answer in PHP is an ORM: Objects mapped to tables, either entities that a mapper loads and saves or rows that save themselves, with lazy loading, change tracking and a query builder.

## Decision

Persistence is explicit SQL in Repositories, run through the deliberately small query API of the db service in citomni/infrastructure. Repositories return scalars or arrays with documented shapes, and Operations return domain-shaped arrays, so a documented array shape is the contract between layers. Arrays with a predictable shape are cheap in PHP, and the aim is not to hide SQL but to keep it in one place. CitOmni neither ships an ORM nor pays for one by default; a project that needs one can still be built on CitOmni.

## Rejected alternatives

- **An ORM**, as data mapper or active record. Lazy loading can run a query behind a property read, and a reviewer has to reconstruct object state to know what a value is. CitOmni wants every query visible where it runs and every shape readable in PHPDoc, and does not pay an ORM's runtime cost by default.
- **A query builder or generic CRUD methods in BaseRepository.** BaseRepository is a thin anchor that standardizes the constructor, not an abstraction that hides SQL behind a generic API.

## Consequences

- Developers write and maintain the SQL and the casting of results by hand. CitOmni accepts that work in exchange for control over every query, data shape and round trip.
- Every query sits in one layer, is written for its callers and runs only when a Repository method is called. It can fetch just the columns they need, and repeated queries and needless round trips show up in review.
- There is no unit of work. Every write is an explicit call, and a transaction is opened explicitly, by the Operation when it spans a workflow.
- PHP does not enforce an array shape; the documented shape and review keep it stable.

## Where the rule lives

- The [Repository guide](https://github.com/citomni/demo-app/blob/main/src/Repository/README.md), and [Results](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md#results) in the Operation guide of citomni/demo-app.
- [Database service](https://github.com/citomni/infrastructure#database-service) in the citomni/infrastructure README.
- [BaseRepository](https://github.com/citomni/kernel#baserepository) in the citomni/kernel README.
