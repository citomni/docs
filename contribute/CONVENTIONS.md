# CitOmni Coding & Documentation Conventions

CitOmni uses explicit, deterministic PHP architecture to keep applications maintainable, fast, and economical with CPU, memory, and I/O. This document holds the standards that apply across every CitOmni repository: the guiding principles, how developer input and untrusted input are treated, security, performance, public contracts, documentation style, and what a change must bring with it.

Rules with a narrower owner live with that owner, and this document links to them instead of repeating them:

- How each kind of file is written, including layers, file layout, and code style: the guide trees [citomni/demo-app](https://github.com/citomni/demo-app) for applications and [citomni/demo-provider](https://github.com/citomni/demo-provider) for packages.
- How a runtime mode is assembled, with its precedence rules and compiled caches: [Runtime Modes](../concepts/runtime-modes.md).
- How code reads cfg: [Cfg Access](../reference/cfg-access.md).
- PHPDoc and inline comments: the [CitOmni Code Documentation Guide](./code-documentation-guide.md).
- Tests: the [CitOmni Testing Guide](./testing-guide.md).
- Where documentation lives, what authority it has, and how it stays true: the [CitOmni Documentation Contract](./documentation-contract.md).
- The contribution process, licensing, and security reporting: [citomni/.github](https://github.com/citomni/.github).

A repository may add requirements of its own. Where a document and the source disagree, [Precedence](./documentation-contract.md#2-precedence) in the Documentation Contract applies.

## Document metadata

* **Authority:** Binding
* **Sources:** `citomni/demo-app`: `src/README.md`, `src/Operation/README.md`, `src/Contract/README.md`; `citomni/demo-provider`: `src/README.md`, `src/Boot/README.md`; `citomni/kernel`: `src/App.php`; `citomni/http`: `README.md`; `citomni/.github`: `CONTRIBUTING.md`, `LICENSING.md`, `SECURITY.md`; `citomni/docs`: `LICENSE`, `contribute/documentation-contract.md`, `contribute/code-documentation-guide.md`, `contribute/testing-guide.md`, `reference/cfg-access.md`, `concepts/runtime-modes.md`, `concepts/packages-in-an-app.md`, `concepts/failures.md`, `concepts/green-by-design.md`, `decisions/`, `reports/2025-10-02-capacity-and-green-by-design.md`
* **Verified:** `citomni/demo-app@6f4cefa` (2026-12-03); `citomni/demo-provider@427e961` (2026-12-03); `citomni/kernel@6a4dcff` (2026-12-03); `citomni/http@6d4288f` (2026-12-03); `citomni/.github@e555e1d` (2026-12-03); `citomni/docs@201ceca` (2026-12-03)
* **Audience:** Everyone who writes or reviews code in a CitOmni repository

---

## Guiding principles

- **Explicit over implicit.** Register services, providers, routes, and commands directly. Avoid reflective discovery, autowiring, and hidden execution paths. [ADR 0002](../decisions/0002-explicit-maps.md) records why.
- **Deterministic over surprising.** Make precedence, data shapes, failure behavior, and side effects predictable.
- **Performance first, with evidence.** Avoid wasteful work, and measure significant changes under representative conditions.
- **Clear responsibility.** Keep transport, workflow decisions, persistence, and reusable tooling in their own layers.
- **Small public contracts.** Prefer the simplest stable interface that satisfies a real requirement.
- **Fail fast.** Do not silently substitute an undocumented behavior when a required dependency or invariant is missing.
- **No paternalism.** Untrusted input is validated; what a developer deliberately writes is not restricted without a concrete reason. See [Developer input and untrusted input](#developer-input-and-untrusted-input).
- **Green by Design.** Lower CPU demand, unnecessary allocations, I/O, and infrastructure consumption where it is technically and economically meaningful.

Adding a layer, interface, cache, abstraction, or fallback is not automatically an improvement. Explain the problem it solves and the cost it introduces.

---

## Language and PHP requirements

- **PHP 8.5 or later** for the maintained CitOmni packages. Each package's `composer.json` states its exact constraints and required extensions. A PHP version that older documentation mentions is no reason to add compatibility code.
- **English** for README files, technical documentation, PHPDoc, inline comments, diagnostic text intended for maintainers, and Git commit messages.
- Application-facing translations, localized UI text, and external data may use the languages and character sets they require. Do not alter real multilingual content to enforce an English-only documentation convention.
- CitOmni packages are Composer dependencies, autoloaded with PSR-4. They are installed through Composer, never copied into an application's source tree.

---

## Code style

The guide trees own the code style: [File layout](https://github.com/citomni/demo-app/blob/main/src/README.md#file-layout) and [Code style](https://github.com/citomni/demo-app/blob/main/src/README.md#code-style) in `src/README.md` of citomni/demo-app, and the same sections in [citomni/demo-provider](https://github.com/citomni/demo-provider/blob/main/src/README.md#code-style) for packages. In short: PSR-1 and PSR-4 naming, tabs and K&R braces, `declare(strict_types=1);` and the license header in a fixed order at the top of every file, global functions and constants called fully qualified, such as `\trim()` and `\PHP_EOL`, and no discovery, reflection-driven wiring, or work that the task does not need.

### Extension and `final`

Classes are extensible by default, admin and member Controllers included, so an application or another package can extend them instead of copying them. `final`, on a class or a method, is an exception that needs a concrete reason: an invariant of the class, or another explicit design requirement, that a subclass could otherwise break. It closes no more than that reason asks for, so when a final method is enough, the class stays open.

The area a class belongs to, such as the admin section, is no reason by itself, and neither is what a developer could deliberately do in a subclass. `final` binds only whoever writes code, never a request, so it is no protection against untrusted input. [Developer input and untrusted input](#developer-input-and-untrusted-input) says how the two are handled.

[Code style](https://github.com/citomni/demo-app/blob/main/src/README.md#code-style) in the guide trees has this rule, and says where the reason for a `final` is documented. The one accepted exception is citomni/kernel: Every class there is `final` except its abstract `Base*` classes, which are the extension points of the kernel.

An existing `final` without a concrete reason is removed when a task changes its file anyway, or when it gets in the way of a task.

Do not add `protected` hooks or interfaces speculatively either: A public extension point needs a reason and a documented contract. [Contract](https://github.com/citomni/demo-app/blob/main/src/Contract/README.md) in the guide trees says when an interface earns its existence, and [ADR 0005](../decisions/0005-contracts-for-extension-seams.md) records why interfaces are rare.

### Source-file notices

The license header of a `CitOmni\*` source file, and the rule for other namespaces, are under [File layout](https://github.com/citomni/demo-app/blob/main/src/README.md#file-layout) in the guide trees. Keep headers consistent with the actual repository, license, rights holder, and file history, and check a repository's `LICENSE` and notices before you add a header to it. citomni/docs is licensed under [CC BY-SA 4.0](../LICENSE); that license does not extend to source files in MIT packages. The [Licensing Overview](https://github.com/citomni/.github/blob/main/LICENSING.md) separates source code, documentation, third-party assets, and trademarks.

---

## Architecture

[Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in the guide trees lists the layers and the folder of each, and the README of each folder holds the rules of its layer. Three invariants hold everywhere:

1. SQL lives in Repositories. CLI test commands are the one exception.
2. Transport shaping lives in adapters: Controllers, Commands, and job handlers.
3. Operations own the decision graph of a workflow, and their results are domain-shaped arrays.

Trivial CRUD goes from the adapter straight to a Repository. An Operation is written where it earns its existence by the criteria of the [Operation guide](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md), also when only one adapter calls it; [ADR 0004](../decisions/0004-operation-when-it-earns-it.md) records why. Operations and Repositories are created with `new` by their callers, which pass the App on, and are never registered as services ([ADR 0001](../decisions/0001-app-as-service-locator.md)). A class under `src/Service/` is a registered service, not a place for arbitrary reusable code.

---

## Packages and services

Reusable CitOmni functionality belongs in focused Composer packages with explicit dependencies. A package does not acquire HTTP, CLI, database, or other capabilities merely because a possible consumer might someday need them. At boot, it contributes to an app only through its Registry, which is pure data. [Packages in an App](../concepts/packages-in-an-app.md) explains what a package offers, what the app decides, and what the Registry cannot carry; [Providers](../concepts/runtime-modes.md#55-providers) in Runtime Modes lists the Registry constants, and the [Registry guide](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md) has the rules.

A registered service is created on first access and kept for the lifetime of its `App`. Keep its constructor cheap, and defer expensive I/O to the method that needs it unless the service contract requires otherwise. An unknown service id or a definition of the wrong shape is rejected with `\RuntimeException`; a failure while the service is constructed reaches the caller unchanged. Do not add parallel discovery, autowiring, or hidden fallback instantiation.

Configuration, services, and dispatch maps are merged in a fixed order in which the application has the last word. [How App assembles a mode](../concepts/runtime-modes.md#5-how-app-assembles-a-mode) in Runtime Modes has the order and the merge rules, and [Compiled caches](../concepts/runtime-modes.md#6-compiled-caches) the cache files. Routes and commands are dispatch maps, never cfg or service entries.

Code reads cfg as [Cfg Access](../reference/cfg-access.md) requires: The read form follows from whether the path is own or foreign for the reading code (R1-R5), a list that may be empty is converted before use (R6), a package ships a baseline for every path of its own that it reads (R7), and cfg is never written (R8).

---

## Error handling

- Throw meaningful exceptions when input, configuration, capabilities, or required dependencies violate the contract.
- Let unrecoverable failures reach the global error handler of the runtime.
- Catch exceptions only when the failure is genuinely recoverable and the fallback is explicit, or when a boundary translates an exception into another failure that its contract documents.
- Avoid broad `catch (\Throwable)` in ordinary code. It hides failures and makes debugging harder.
- Do not turn a broken dependency into a successful but incomplete result unless that behavior is part of the public contract.
- Adapters may translate domain exceptions into the failures of their transport, such as an HTTP status or an exit code. Operations and Repositories do not return transport objects.

Failure paths are part of correctness and performance; test invalid input, unavailable dependencies, write failures, and partial effects where relevant. [Failures](../concepts/failures.md) explains how these rules fit together, and [Failures](https://github.com/citomni/demo-app/blob/main/src/README.md#failures) in the guide trees holds the rules for code.

---

## Developer input and untrusted input

CitOmni is not paternalistic toward developers. Input that a developer controls is not untrusted input, and the two are handled differently:

- Untrusted input, such as request data, uploaded files, webhook payloads, and content that users or external systems stored earlier, is validated, normalized, escaped, or rejected at the boundary where it is used.
- Developer-controlled input, such as code, Registries, config files, and the arguments that calling code chooses, may stay flexible when that improves developer experience, reuse, or low-overhead design.
- Do not add restrictions, allowlists, guard rails, or artificial limits only to protect developers from their own deliberate code, and do not forbid a low-level capability because application code could misuse it.
- Add a hard restriction only against real runtime ambiguity, corrupted state, a security issue from untrusted input, or objectively invalid configuration.
- Prefer explicit APIs and documented behavior to hidden safety theater. An API with which a developer can shoot themselves in the foot is acceptable when its behavior is explicit and intentional.

Trust follows where a value comes from and how it is used, not where the code reads it: A column name taken from a request is untrusted, an SQL expression that the developer wrote is not, and user content read back from the database is still untrusted when it is rendered.

---

## Security

- Validate input shape and types at the transport boundary, and enforce domain constraints where they are owned.
- Use bound SQL parameters for data values. Untrusted input never becomes an SQL identifier or part of a query's structure without validation or a mapping to a value that the code defines.
- Apply authorization checks independently of input validation. A valid ID is not proof of permission.
- Use the [CSRF protection](https://github.com/citomni/http#csrf-protection) and [sessions](https://github.com/citomni/http#sessions) of citomni/http rather than parallel mechanisms.
- Never log raw credentials, authentication tokens, passwords, private keys, or unredacted sensitive URLs, and log personal data only when it is needed.
- Keep application secrets out of normal configuration files and source control. Use the supported secret facilities where they exist.
- Treat uploaded files, temporary files with untrusted content, and paths derived from untrusted input as hostile until they are validated and constrained.
- Do not run destructive test suites against production or irreplaceable data.
- Report suspected vulnerabilities privately through the [Security Policy](https://github.com/citomni/.github/blob/main/SECURITY.md).

Prefer explicit error reporting to unsafe silent recovery when a security-critical prerequisite is missing.

---

## Green coding and performance

CitOmni treats resource efficiency as a design requirement. Reducing unnecessary CPU work, memory allocations, filesystem activity, database round-trips, and external requests can improve latency, hosting capacity, and energy efficiency. **Claims about actual energy use or throughput still require appropriate measurement and context.** [Green by Design](../concepts/green-by-design.md) explains the mechanisms behind this and what has been measured.

### Practical choices

- **Do only the work that is needed.** Construct objects, run queries, render content, and load resources only when the current request, command, or job uses them.
- **Keep hot paths short.** Avoid gratuitous object graphs, string copies, helper chains, repeated parsing, and generic abstraction layers without measurable value.
- **Prefer explicit registration.** Static Registry maps avoid runtime class discovery and autowiring overhead.
- **Use caching where useful.** Cache expensive deterministic setup when the invalidation rules are understood; a cache with unclear freshness behavior is not free performance.
- **Use OPcache effectively.** Favor simple PHP code and compiled configuration, service, and dispatch maps in deployments where they help.
- **Minimize I/O.** Avoid repeated reads, needless queries, N+1 patterns, repeated remote calls, and unnecessary write amplification.
- **Be deliberate with memory.** Avoid materializing large payloads repeatedly; release expensive buffers and native resources when no longer needed.
- **Respect batch behavior.** Where safe, reuse parsed or decoded inputs for related outputs instead of repeating the most expensive step.
- **Avoid speculative complexity.** A more generalized mechanism is not automatically faster or easier to maintain than a small, focused implementation.
- **Optimize whole workflows.** A micro-optimization that adds network traffic, lock contention, or repeated database work can make the application slower overall.

### Cache freshness

The compiled cfg, service, and dispatch maps are used as they are until they are warmed again or cleared; [Compiled caches](../concepts/runtime-modes.md#6-compiled-caches) in Runtime Modes lists the files and the tooling. After a change to the definitions behind them, rebuild them with that tooling, and account for the OPcache invalidation policy of the deployment. Do not promise that a cache change is live without checking both the generated files and runtime behavior.

Compiled templates and other package-owned caches have lifecycle contracts of their own. Do not treat every cache as one generic file to delete.

### Measuring changes

For changes to boot, routing, service resolution, dispatch, serialization, database access, or other frequently executed paths, provide a small performance note when practical:

1. Describe the operation and workload, including relevant input size.
2. Record PHP version, OS, runtime mode, extensions, configuration, and OPcache state when they affect the result.
3. Separate cold startup from warm-cache measurements.
4. Compare before and after using the same workload and environment.
5. Report suitable measurements such as p50/p95 wall time, CPU time, peak memory, request counts, database round-trips, bytes, or relevant filesystem I/O.
6. Explain tradeoffs, variance, and whether the difference is large enough to matter.

If a reliable measurement cannot be made, say so and provide a concrete reasoning-based performance assessment. Do not invent timings or infer universal capacity figures from an isolated benchmark.

There is **no single universal limit** for CPU milliseconds, RAM, file reads, or SQL queries that applies equally to a cached page, image conversion, database migration, and long-running worker. Budgets must be workload-specific and measurable. Measurements of one workload, such as those in the [2025 capacity report](../reports/2025-10-02-capacity-and-green-by-design.md), are not guarantees for later releases or other applications.

Green coding aims to reduce waste. It does not excuse weakened correctness, security, test coverage, or maintainability.

---

## PHPDoc and inline comments

The [CitOmni Code Documentation Guide](./code-documentation-guide.md) defines PHPDoc and inline comments: what to document, the templates, tags, examples, and section dividers. An element's PHPDoc states the contract that its own code makes true, and the rationale for a line goes in an inline comment at that line.

---

## Documentation

Documentation is part of the interface. It describes **implemented, verified behavior**, especially public methods, configuration, dependencies, failure modes, and operational caveats. The [CitOmni Documentation Contract](./documentation-contract.md) defines where each kind of documentation lives, what authority it has, and how it stays true.

A package README is a manual for what the package provides and how it is used, not a TODO list, changelog, or historical diary. Its quick start reflects the actual API and application scaffold. Keep release announcements and migration history in release notes or migration documents, and link to another package's documentation instead of copying it.

### Code examples

- Use actual API names and verified configuration keys. Do not copy obsolete snippets merely because they appear in an older README.
- Prefer runnable, copyable examples, and mark pseudo-code and hypothetical examples as such. In citomni/docs, [Writing for citomni/docs](./documentation-contract.md#5-writing-for-citomnidocs) in the Documentation Contract sets the rule for examples instead.
- Use `php` code fences for complete PHP snippets; shell commands belong in `bash`, `powershell`, or another appropriate fence.
- Write PHP examples in the code style above, with English comments.
- Explain prerequisites such as required services, database tables, permissions, filesystem paths, or optional extensions.
- Keep examples short enough that readers can identify the important behavior without reconstructing an entire application.

### Markdown and typography

- Use descriptive headings and link text; keep section depth and terminology consistent.
- Normalize **typographic punctuation** in technical source comments and documentation. The project prefers plain ASCII punctuation for stable diffs and portable tooling.
- Use `->` instead of the Unicode right-arrow (U+2192); `-` instead of en/em dashes (U+2013/U+2014); straight quotes instead of curly quotes (U+2018/U+2019/U+201C/U+201D); `...` instead of a single ellipsis character (U+2026); and normal spaces instead of non-breaking spaces (U+00A0).
- Do **not** corrupt legitimate Unicode in localized examples, identifiers, language files, or quoted user-facing content to enforce a punctuation convention. Technical typography normalization is not a requirement to remove non-English characters from real content.
- Avoid stray non-breaking spaces, hidden control characters, misleading whitespace, and inconsistent line endings.
- In prose and comments, capitalize the first word after a colon when starting a new statement. Do not change API identifiers, literal keys, URLs, or code syntax to satisfy a typography rule.
- Keep Markdown links relative when referring to files in the **same repository**, and use stable repository URLs for cross-repository references.
- Validate that links exist and that examples match the source version being documented.

Humor is fine when short and accurate. Do not allow it to obscure a contract, failure case, or security warning.

---

## Testing and regression evidence

The [CitOmni Testing Guide](./testing-guide.md) defines the testing contract: standalone PHP suites, how a suite loads other packages, database suites, reporting, and regression tests. Across all of it:

- Do not claim that a suite passed unless it was actually run. When a test cannot be executed, document the constraint; do not convert a missing prerequisite into a fictitious success.
- A regression test must be shown to fail against the code without the fix it protects, as [Adding and maintaining suites](./testing-guide.md#adding-and-maintaining-suites) in the Testing Guide requires.
- Cover what the change can break, such as invalid input, missing capabilities, compatibility, persistence constraints, security decisions, compiled maps, and concurrency, with predictable fixtures.
- Documentation-only changes need Markdown, link, and example validation rather than artificial application tests.

---

## Public APIs and backward compatibility

Treat documented public behavior as an intentional contract, including:

- Class, method, argument, return, and exception semantics.
- Registered service IDs and accepted constructor options.
- Provider Registry contributions, precedence, and visibility by runtime mode.
- Configuration keys, defaults, and optional/missing-key behavior.
- HTTP routes, CLI commands, and transport shapes.
- Schema and persistence contracts, state transitions, and cache formats.

For a behavior change, identify real supported consumers and the target package's versioning policy before deciding between compatibility, deprecation, migration, or a deliberate breaking release. Never add a compatibility shim solely to preserve an undocumented development artifact. A change to precedence, service IDs, config keys, routes, or command names states its effect on downstream apps and packages, and the migration they need.

Prefer explicit versioned migrations and clear failure behavior to speculative silent fallbacks. Tests and documentation should be updated in the same change as the contract they describe.

---

## Changes and review

- Read every existing contract, such as a framework or package API, a service, a cfg key, a route, a table, or the template syntax, from its source before relying on it; never assume it. New code designs its own contract where the task leaves it open. [New code and existing code](https://github.com/citomni/demo-app/blob/main/src/README.md#new-code-and-existing-code) in the guide trees has the rule, also for a change in an existing file.
- Keep a change focused. Aligning the code it touches with the guides is part of the change; reformatting unrelated code and adding speculative features are not. A focused diff is easier to review and less likely to hide a regression.
- Explain **why** the change exists, not only which files changed.
- Include reproducible verification evidence, and disclose checks that were not run.
- Document compatibility, security, deployment, and performance implications when they are material.
- Ensure new dependencies, embedded third-party assets, and notices are compatible with the target repository's license.

The contribution process, including the pull request template, commit subjects, and the Developer Certificate of Origin sign-off, is described in [Contributing to CitOmni](https://github.com/citomni/.github/blob/main/CONTRIBUTING.md).

---

## Quick review checklist

- [ ] PHP version and extensions match the target repository's requirements.
- [ ] New files and changed code follow the guides for their paths, including file layout and code style, and what still deviates is named.
- [ ] Existing contracts were read from their source, not assumed.
- [ ] Registry, cfg, services, routes, and commands use the supported composition contracts, and cfg reads follow Cfg Access.
- [ ] SQL, transport shaping, and workflow decisions stay in their layers.
- [ ] Error handling fails clearly without hiding unexpected failures.
- [ ] Untrusted input is handled at its boundary; developer-controlled input is not restricted without a concrete reason.
- [ ] Secrets and other security boundaries are handled.
- [ ] Hot-path work and Green by Design implications are understood; measurements are supplied when useful.
- [ ] Tests, documentation, and examples match the actual change and were verified as reported.
- [ ] PHPDoc and inline comments follow the Code Documentation Guide.
- [ ] License, copyright, third-party notices, and trademark requirements are respected.
- [ ] Public contract and migration effects are documented where relevant.

---

## Related documents

- [Contributing to CitOmni](https://github.com/citomni/.github/blob/main/CONTRIBUTING.md)
- [CitOmni Documentation Contract](./documentation-contract.md)
- [CitOmni Code Documentation Guide](./code-documentation-guide.md)
- [CitOmni Testing Guide](./testing-guide.md)
- [Cfg Access](../reference/cfg-access.md)
- [Runtime Modes](../concepts/runtime-modes.md)
- [Packages in an App](../concepts/packages-in-an-app.md)
- [Failures](../concepts/failures.md)
- [Green by Design](../concepts/green-by-design.md)
- [Architecture decision records](../decisions/README.md)
- [Demo App guide tree](https://github.com/citomni/demo-app)
- [Demo Provider guide tree](https://github.com/citomni/demo-provider)
- [Provider Skeleton](https://github.com/citomni/provider-skeleton)
- [Licensing Overview](https://github.com/citomni/.github/blob/main/LICENSING.md)
- [Security Policy](https://github.com/citomni/.github/blob/main/SECURITY.md)

---

CitOmni - low overhead, high performance, ready for anything.
