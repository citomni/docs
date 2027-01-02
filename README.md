# CitOmni Documentation

citomni/docs is the entry point for understanding, using and developing CitOmni as one framework. It holds the concepts, contracts and technical standards that span packages, and it leads to the documentation that each package and the guide trees own.

The documentation is being rewritten to follow the [CitOmni Documentation Contract](./contribute/documentation-contract.md). The documentation from before the rewrite is kept at the tag [`pre-rewrite`](https://github.com/citomni/docs/tree/pre-rewrite).

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/kernel`: `README.md`; `citomni/cli`: `README.md`; `citomni/demo-app`: `README.md`
* **Verified:** `citomni/kernel@6a62a7a` (2026-11-29); `citomni/cli@b6b7017` (2026-11-29); `citomni/demo-app@a5e01e0` (2026-11-29)

---

## What CitOmni is

**Low overhead. High performance. Ready for anything.**

CitOmni is a modular PHP framework for HTTP and CLI applications. Its core packages target **PHP 8.5+** and are installed as Composer dependencies rather than copied into the application.

CitOmni is built around a straightforward premise. Framework code should do as little unnecessary work as possible while making the important decisions explicit. That means deterministic application boot, lean execution paths, lazy services, clearly owned side effects, and reusable capabilities that an application installs only when it needs them.

CitOmni provides a shared application model, separate HTTP and CLI runtimes, and focused packages for reusable technical capabilities. An application keeps its own source code and configuration, while the framework stays under `vendor/`. One application can run in both modes and share its Operations, Repositories, configuration and services, while its HTTP and CLI adapters stay separate.

CitOmni does not impose an ORM, a reflection-based dependency-injection container, a particular database schema or a mandatory business-domain hierarchy, and an application installs only the packages it needs. The framework's job is to make the application easier to structure and cheaper to run, not to conceal what the application is doing.

### Highlights

- **Deterministic boot.** Configuration, services, HTTP routes, and CLI commands come from explicit sources with defined precedence rules.
- **No runtime discovery theater.** No classpath scanning, reflection-driven autowiring, or implicit controller registration as part of normal dispatch.
- **Small, independently useful packages.** The shared kernel does not force an HTTP stack into a CLI application or a database layer into an image-processing job.
- **Lazy, memoized services.** Registered services are constructed when first accessed and reused within the same `App` instance.
- **Compiled, OPcache-friendly maps.** Configuration, services, routes, and commands can be prepared ahead of request handling.
- **Explicit architectural ownership.** Adapters handle transport, Operations orchestrate when needed, Repositories own SQL and datastore I/O, and Services provide registered, reusable capabilities.
- **Fail-fast contracts.** Missing service registrations and invalid definitions surface as errors instead of silently changing behavior.
- **Performance and sustainability as design constraints.** Avoid unnecessary CPU cycles, allocations, network calls, and filesystem operations; measure the result rather than assuming it.
- **Works with ordinary PHP tooling.** Composer, PSR-4, PHP CLI, supported PHP extensions, and conventional web servers remain the foundation.

The objective is not the smallest amount of source code at any cost. It is the smallest sensible amount of *work* and abstraction for the job.

### Architecture at a glance

```text
Application (PSR-4 source, config, templates, state)
|
+-- HTTP delivery                         citomni/http
|   +-- Routes, controllers, requests, responses
|   +-- Templates, HTTP sessions, CSRF, cookies
|
+-- CLI delivery                          citomni/cli
|   +-- Commands, arguments, output, exit codes
|
+-- Shared application behavior
|   +-- Operations                       orchestration when justified
|   +-- Repositories                     SQL and persistence
|   +-- Registered Services              reusable application-aware tools
|   +-- Policies, State, Support, Utils  focused responsibilities
|
+-- Reusable provider packages           installed only as needed
|   +-- Infrastructure, image, upload, jobs, AI, data integrations
|
+-- Shared application core              citomni/kernel
    +-- App, Cfg, service resolution, provider composition, cache mechanics
```

This is a responsibility map, not a mandatory call chain. A simple CRUD controller can call a Repository directly, and a transport-independent workflow with several steps can use an Operation. A layer is worth introducing only when it establishes a meaningful boundary or removes duplication. Each kind of class has one home and one set of rules: [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in the guide tree.

Three mechanisms hold the pieces together:

- **Explicit registration, lazy resolution.** A package contributes services, cfg, routes and commands through the constants of its `Boot\Registry`, and the application lists the Registries it uses in `config/providers.php`. The `App` constructs a registered service on first access and reuses it; an unknown service id fails instead of triggering discovery. Details: [Service resolution](https://github.com/citomni/kernel#service-resolution) and [Providers and boot metadata](https://github.com/citomni/kernel#providers-and-boot-metadata) in the kernel README.
- **Deterministic configuration and dispatch.** Each mode composes its vendor baseline, the providers and the application's own config files in a fixed order, so the same sources always give the same cfg, services, routes and commands. Routes and commands are dispatch maps of their own, not part of cfg. The order is described in [Merge model](https://github.com/citomni/kernel#merge-model), how code reads cfg in [Cfg Access](./reference/cfg-access.md), and how each mode boots in [Runtime Modes](./concepts/runtime-modes.md).
- **Compiled runtime maps.** Each mode can load its cfg, services and dispatch map from prepared PHP files that OPcache keeps compiled. A cache file is used as it is until it is warmed again or cleared, so a deployment rebuilds it when providers, configuration, routes, commands or packages change: [Cache operations](https://github.com/citomni/cli#cache-operations) in the citomni/cli README.

### Green by Design

Resource efficiency is an architectural objective in CitOmni, not a separate feature: CPU time, memory, disk operations and network activity should go to application work rather than framework machinery. Lower latency, lower memory use, lower electricity consumption and lower emissions are different measurements, and none of them is a substitute for another. [Green by Design](./concepts/green-by-design.md) describes the mechanisms, the coding discipline, how to measure, and what the [2025 capacity report](./reports/2025-10-02-capacity-and-green-by-design.md) does and does not show.

---

## Reading paths

### By role

| You are | Start with | Then |
|---|---|---|
| New to CitOmni | [What CitOmni is](#what-citomni-is) | [Get started](./get-started.md), then [Runtime Modes](./concepts/runtime-modes.md) |
| Writing an application | [Get started](./get-started.md) | The guide tree [citomni/demo-app](https://github.com/citomni/demo-app) and the README of each package you install |
| Writing a provider package | [citomni/provider-skeleton](https://github.com/citomni/provider-skeleton) | The guide tree [citomni/demo-provider](https://github.com/citomni/demo-provider) and [contribute/](./contribute/README.md) |
| Contributing to CitOmni | [Contributing](https://github.com/citomni/.github/blob/main/CONTRIBUTING.md) | [contribute/](./contribute/README.md) |
| An AI assistant | [For AI assistants](https://github.com/citomni/demo-app#for-ai-assistants) in the guide tree | [Documentation Contract](./contribute/documentation-contract.md) before writing documentation |

### By task

| Task | Read |
|---|---|
| Create an application | [Get started](./get-started.md) |
| Follow one feature through all layers | [The article example](https://github.com/citomni/demo-app#the-article-example) in citomni/demo-app |
| Write a file of a given kind | The guides for its path: [Looking up a guide](https://github.com/citomni/demo-app#looking-up-a-guide) |
| Read cfg in code | [Cfg Access](./reference/cfg-access.md) |
| Understand boot, modes and caches | [Runtime Modes](./concepts/runtime-modes.md) |
| Follow a request or a command from dispatch to output | [From Dispatch to Output](./concepts/dispatch-to-output.md) |
| Understand what happens when something fails | [Failures](./concepts/failures.md) |
| Add a package to an app | [Packages in an App](./concepts/packages-in-an-app.md) |
| Understand why CitOmni has no DI container, ORM or autowiring | [decisions/](./decisions/README.md) |
| Run long work outside the HTTP request | [citomni/jobrunner](https://github.com/citomni/jobrunner) |
| Measure performance | [Green by Design](./concepts/green-by-design.md) |
| Write tests | [CitOmni Testing Guide](./contribute/testing-guide.md) |
| Write PHPDoc | [CitOmni Code Documentation Guide](./contribute/code-documentation-guide.md) |
| Write, move or remove documentation | [CitOmni Documentation Contract](./contribute/documentation-contract.md) |
| Find a package | The [package catalog](https://github.com/citomni/.github#citomni-ecosystem) |
| Report a vulnerability | The [security policy](https://github.com/citomni/.github/blob/main/SECURITY.md), not a public issue |

---

## Where things live

Every fact has one home, and the [CitOmni Documentation Contract](./contribute/documentation-contract.md) says which:

- **The contract of a class or method:** its PHPDoc.
- **How each kind of file is written:** the guide trees, [citomni/demo-app](https://github.com/citomni/demo-app) for applications and [citomni/demo-provider](https://github.com/citomni/demo-provider) for packages, with tested reference code.
- **What a package provides and how it is used:** the package README, with long-form material in the package's `docs/`.
- **Cross-package concepts, contracts and standards, and the way in:** this repository.
- **Governance and the package catalog:** [citomni/.github](https://github.com/citomni/.github).
- **What happens at runtime:** the source. A document that disagrees with it is wrong, or the source has a bug.

<!-- AUTO-INDEX:BEGIN -->

## Index

- [Get Started with CitOmni](./get-started.md)

### [concepts](./concepts/README.md)

- [From Dispatch to Output](./concepts/dispatch-to-output.md)
- [Failures](./concepts/failures.md)
- [Green by Design](./concepts/green-by-design.md)
- [Packages in an App](./concepts/packages-in-an-app.md)
- [Runtime Modes - CitOmni Application Kernel](./concepts/runtime-modes.md)

### [contribute](./contribute/README.md)

- [CitOmni Code Documentation Guide](./contribute/code-documentation-guide.md)
- [CitOmni Coding & Documentation Conventions](./contribute/CONVENTIONS.md)
- [CitOmni Documentation Contract](./contribute/documentation-contract.md)
- [CitOmni Testing Guide](./contribute/testing-guide.md)

### [decisions](./decisions/README.md)

- [ADR 0001: The App as service locator instead of a DI container](./decisions/0001-app-as-service-locator.md)
- [ADR 0002: Explicit maps instead of autowiring and discovery](./decisions/0002-explicit-maps.md)
- [ADR 0003: Arrays instead of an ORM](./decisions/0003-arrays-not-orm.md)
- [ADR 0004: An Operation only when it earns its existence](./decisions/0004-operation-when-it-earns-it.md)
- [ADR 0005: Contracts only at deliberate extension seams](./decisions/0005-contracts-for-extension-seams.md)
- [ADR 0006: Tests on the real runtime instead of copies of the framework](./decisions/0006-tests-on-the-real-runtime.md)
- [ADR 0007: Moments in UTC instead of the app's local time](./decisions/0007-moments-in-utc.md)

### [reference](./reference/README.md)

- [Cfg Access - CitOmni Kernel](./reference/cfg-access.md)

### [reports](./reports/README.md)

- [Capacity & "Green by Design" Test Report (CitOmni HTTP front page)](./reports/2025-10-02-capacity-and-green-by-design.md)

### [research](./research/README.md)

- [Against the Entity-Attribute-Value default: A case for relational core design with controlled semi-structured extension](./research/against-the-eav-default-a-case-for-relational-core-design-with-controlled-semi-structured-extension.md)
- [Transport-Agnostic Action Layering in Performance-Constrained Web Frameworks](./research/transport-agnostic-action-layering-2026-03-09.md)

<!-- AUTO-INDEX:END -->
