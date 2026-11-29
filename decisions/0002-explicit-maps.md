# ADR 0002: Explicit maps instead of autowiring and discovery

## Document metadata

* **Authority:** Snapshot
* **Date:** 2026-11-29

---

## Context

The decision is older than this record: The [first commit](https://github.com/citomni/kernel/commit/f3267e555da1efb20f508d50b744ede2b0323ec6) of citomni/kernel, in September 2025, already merged cfg and services from explicit maps in a fixed order, and the first version of `concepts/architecture.md`, in March 2026, named implicit autowiring among CitOmni's [non-goals](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md#non-goals).

A framework has to learn which services, routes, commands and packages an application has. Many PHP frameworks find out by themselves: They autowire classes by type, scan namespaces or directories, read attributes or annotations, or let a package register itself when it is installed.

## Decision

The wiring is declared in plain PHP arrays. A package declares its contribution in the constants of its Registry, and the application lists the Registries it uses and adds its own services, cfg, routes and commands in its config files. The kernel merges these maps in a fixed order. Nothing is registered because of a class name, a directory, an attribute or an installed package.

## Rejected alternatives

- **Autowiring by type or class name.** The wiring would follow from names and type hints instead of a reviewed map, and resolving it is reflection-driven discovery, whether a container does it at build time or at runtime, which the [design goals](https://github.com/citomni/docs/blob/pre-rewrite/concepts/architecture.md#design-goals) rule out.
- **Scanning namespaces or directories.** The location of a file would become wiring: Moving a file would change what is registered.
- **Attributes or annotations.** The wiring would be spread over the classes instead of kept in maps that are read in one place, and PHP reads attributes only through reflection.
- **Packages that register themselves when installed.** Installing a package would change the application without a line in its own files. Instead, a package contributes nothing until the application lists its Registry.

## Consequences

- Every change to the wiring is a diff to a Registry or a config file, and the same sources always give the same result.
- Boot reads constants and returned arrays, with no scanning, and the merged maps can be compiled into plain PHP files that OPcache keeps.
- Every service, route, command and package is registered by hand. A missing registration fails fast: An unknown service id throws instead of being searched for.
- The merge order is part of the contract, with different precedence for cfg and for services, and a compiled map is used as it is until the caches are warmed again or cleared.

## Where the rule lives

- [Merge model](https://github.com/citomni/kernel#merge-model), [Providers and boot metadata](https://github.com/citomni/kernel#providers-and-boot-metadata) and [Caches](https://github.com/citomni/kernel#caches) in the citomni/kernel README.
- The Registry: [src/Boot/README.md](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md) in citomni/demo-provider.
- The application's config files: [config/CONFIGURATION.md](https://github.com/citomni/demo-app/blob/main/config/CONFIGURATION.md) in citomni/demo-app.
