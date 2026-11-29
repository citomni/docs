# Green by Design

Resource efficiency is a first-class architectural objective in CitOmni. It shapes how the framework boots, resolves services, handles dispatch, creates caches, and divides responsibilities. The practical goal is simple. Use CPU time, memory, disk operations, and network activity for useful application work rather than avoidable framework machinery.

This is both a performance concern and a sustainability concern. At sufficient scale, avoiding repeated work can reduce server time and the infrastructure capacity required for a workload. But lower latency, lower memory usage, lower electricity consumption, and lower emissions are **different measurements**. None should be used as an automatic substitute for another.

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/kernel`: `README.md`; `citomni/cli`: `README.md`; `citomni/docs`: `reports/2025-10-02-capacity-and-green-by-design.md`
* **Verified:** `citomni/kernel@6a62a7a` (2026-11-29); `citomni/cli@b6b7017` (2026-11-29); `citomni/docs@4c157c9` (2026-11-29)

---

## The technical foundations

| Engineering choice | Why it matters |
|---|---|
| **Explicit boot and registration** | Avoids directory scans, reflection-based service discovery, and incidental initialization on ordinary request paths. |
| **Small mode-specific runtimes** | CLI work does not need to initialize HTTP delivery; HTTP requests do not need a command dispatcher. |
| **Lazy service construction** | A service unused by a request need not construct objects or trigger its first-use dependencies. |
| **Memoized service instances** | Repeated access to the same App service ID avoids unnecessary reconstruction within the request/process. |
| **Compiled configuration and dispatch maps** | Moves merge and normalization work away from hot paths where prepared arrays can be reused. |
| **OPcache-friendly PHP** | Lets PHP reuse compiled source and map bytecode, reducing repeated parse/compile work. |
| **Explicit persistence boundaries** | Makes repeated queries, unnecessary round trips, and avoidable datastore I/O easier to identify. |
| **Transport-independent Operations** | Lets the same workflow serve HTTP and CLI without duplicating substantial business logic. |
| **Bounded, fit-for-purpose APIs** | Avoids carrying unused abstractions and adapters into every execution path. |
| **Predictable failure semantics** | Reduces hidden fallback work and makes expensive recovery paths visible and testable. |

These are architectural mechanisms, not a claim that every possible application workload becomes fast merely by using CitOmni. Database queries, external APIs, template complexity, large files, image processing, and application decisions often dominate total response cost.

## Practical green-coding discipline

The framework encourages the same performance questions in application code that it applies to itself.

**Do only the necessary work.** Keep request and command hot paths short. Avoid constructing objects, fetching records, rendering content, or loading resources that will not be used. Minimize repeated normalization and string conversion, especially inside high-frequency loops.

**Keep I/O intentional.** Filesystem access, database round trips, and remote HTTP requests usually cost far more than a small local conditional. Query only the required records and columns, avoid N+1 access patterns, batch work where it preserves clarity, and prevent unexpected network calls during application boot.

**Cache deliberately.** Compiled application maps and OPcache are useful because their input sources are explicit and stable. Application-data caches need equally clear ownership, invalidation rules, memory limits, and correctness guarantees. A cache that is expensive to populate or frequently invalid is not necessarily an improvement.

**Treat memory and copies as costs.** Prefer bounded reads and streaming where the capability supports them, especially for large payloads. Avoid duplicating entire data structures without a reason. Preserve deterministic outputs and correctness instead of adopting an optimization that changes behavior unexpectedly.

**Keep boundaries light.** Prefer a direct Controller-to-Repository call for straightforward CRUD and an Operation when orchestration merits it, as the [Operation guide](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md) describes. Extra layers and interfaces are not free, either to execute or maintain. Abstractions need a concrete purpose.

**Measure before and after.** Use representative workloads, realistic production settings, and appropriate percentiles. Keep cold-start and warm-cache measurements separate. Test the impact of throughput, concurrency, I/O, and payload sizes, not just one tiny request on a developer machine.

**Optimize resource use, not just elapsed time.** A faster request that burns much more CPU, or a cache that retains excessive memory, might be the wrong tradeoff. Look at latency, CPU time, peak/retained memory, disk activity, remote calls, and system utilization together.

**Avoid false economy.** A few fewer nanoseconds do not justify fragile code, silent error handling, security regressions, or an unmaintainable architecture. CitOmni prioritizes low overhead **within** clear correctness and safety contracts.

## The 2025 capacity and resource-efficiency study

CitOmni published a [Capacity & Green-by-Design report dated 2 October 2025](../reports/2025-10-02-capacity-and-green-by-design.md). It examined one deliberately minimal HTTP page on low-cost shared hosting, using a framework boot, simple template rendering, and translations without application database work.

Representative measurements reported for that environment were:

| Measurement | Reported value | Context |
|---|---|---|
| Server-side request duration | Approximately **0.004 s** | One minimal page, warm conditions. |
| PHP peak memory accounting | Approximately **0.5 MB** | PHP-reported peak allocation, **not** total OS process RSS. |
| Included PHP files | **24** | The historical tested stack, not a current package-wide invariant. |
| Estimated sustainable throughput | Approximately **175 requests/s per worker** | A model based on 4 ms/request and a hypothetical 70% worker utilization, **not** measured concurrent throughput. |

The report includes environment details, methodology, calculations, and the assumptions behind its worker-capacity estimates. The 175 RPS figure follows the illustrative calculation `0.70 / 0.004 = 175`; it should not be quoted as a measured throughput result or a service-level commitment.

The report reflects the **October 2025 implementation and PHP environment**, including historical rendering components. CitOmni has changed substantially since then, and the current PHP 8.5-based package ecosystem is not identical to the stack measured in that report. The results are useful as a documented example of the engineering direction, not proof of the present runtime's performance on every application.

There was no direct electricity metering, carbon-intensity analysis, or lifecycle assessment in that benchmark. Accordingly, the report does not establish a quantified reduction in energy consumption or CO2 emissions.

## How to evaluate current performance

For meaningful comparisons, record at least:

1. **Workload.** Route or command, data volume, template complexity, query count, remote calls, and relevant request parameters.
2. **Environment.** PHP version, extensions, OPcache settings, server/CPU, PHP-FPM or CLI mode, database, and relevant deployed package versions.
3. **Warm and cold behavior.** Separate first-run boot, cache compilation, and warmed request/command iterations.
4. **Latency.** Median and tail measurements such as p50 and p95 over a sufficient representative sample.
5. **Resource use.** CPU time, PHP memory usage and peak memory, OS memory where available, I/O counts, bytes transferred, and number of included files where informative.
6. **Capacity and contention.** Concurrency, worker occupancy, CPU saturation, queueing behavior, and failure rates under load.
7. **Correctness.** Confirm that an optimization produces the same intended behavior, including errors, permissions, and race-condition handling.

Benchmark two comparable implementations with the same inputs and hardware. Do not compare a warm minimal route with a cold database-heavy route and attribute the difference to the framework. Document assumptions and any extrapolation from latency to throughput.

## Sustainability beyond PHP execution

Less CPU work and fewer unnecessary allocations are generally useful, but environmental impact also depends on hardware utilization, energy mix, request volume, data transfer, storage, and equipment lifetimes. Efficiency improvements can enable higher request volume, so reduced energy **per request** need not mean reduced total energy use.

Green coding therefore calls for both good local engineering and responsible system-level measurement. Less waste can support higher server density, reduce cooling demand, or postpone hardware purchases, but only when it changes the actual deployment footprint. Avoiding or extending hardware replacement can also matter for embodied emissions from manufacturing. The primary promise is transparent, efficient software design; specific environmental gains need evidence from a defined workload and hosting environment.

Further context on data-center efficiency and the importance of careful measurement:

- [IEA - Data Centres and Data Transmission Networks](https://www.iea.org/energy-system/buildings/data-centres-and-data-transmission-networks)
- [Masanet et al. (Science, 2020) - Recalibrating global data center energy-use estimates](https://doi.org/10.1126/science.aba3758)
- [IEA 4E (2025) - Data Centre Energy Use: Critical Review of Models and Results](https://www.iea-4e.org/wp-content/uploads/2025/05/Data-Centre-Energy-Use-Critical-Review-of-Models-and-Results.pdf)
- [Lawrence Berkeley National Laboratory - Data Center Efficiency Research](https://datacenters.lbl.gov/)

These are background references on energy use and efficiency; they are not independent measurements of CitOmni.

---

## Related documents

- [Design goals of citomni/kernel](https://github.com/citomni/kernel#design-goals)
- [Runtime Modes](./runtime-modes.md)
- [Capacity & "Green by Design" Test Report](../reports/2025-10-02-capacity-and-green-by-design.md)
