# Packages in an App

A CitOmni app is assembled from Composer packages: The mode packages, `citomni/infrastructure`, and feature packages such as `citomni/jobrunner`. This document explains how a package takes part in an app and why the app keeps the last word over it. The site notices of [citomni/demo-provider](https://github.com/citomni/demo-provider), as [citomni/demo-app](https://github.com/citomni/demo-app) installs them, run through it as the example. The order in which the kernel merges the parts is in [How `App` assembles a mode](./runtime-modes.md#5-how-app-assembles-a-mode) in Runtime Modes.

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/demo-provider`: `README.md`, `composer.json`, `src/Boot/Registry.php`, `src/Boot/README.md`, `src/Controller/NoticeManagementController.php`; `citomni/demo-app`: `README.md`, `composer.json`, `config/providers.php`, `config/citomni_cfg.php`, `config/citomni_http_cfg.dev.php`, `config/citomni_http_routes.php`, `templates/public/layout.html`, `templates/public/notices.html`, `sql/README.md`; `citomni/http`: `src/Service/TemplateEngine.php`, `README.md`; `citomni/kernel`: `src/App.php`, `README.md`; `citomni/installer`: `README.md`; `citomni/docs`: `concepts/runtime-modes.md`, `decisions/0002-explicit-maps.md`
* **Verified:** `citomni/demo-provider`: Not verified since 2027-01-02; `citomni/demo-app`: Not verified since 2027-01-02; `citomni/http@76c1e11` (2026-12-02); `citomni/kernel@6a4dcff` (2026-12-02); `citomni/installer@bb875d9` (2026-12-02); `citomni/docs@27e4ad4` (2026-12-02)

---

## The package offers, the app decides

Installing a package with Composer makes its code available through autoloading. A provider contributes to the app once the app lists its `Boot\Registry` in `config/providers.php`; the mode package of the running mode, `citomni/http` or `citomni/cli`, supplies the baseline without being listed. Composer resolves the dependencies between packages but activates no Registry: An app that installs `citomni/demo-provider` gets `citomni/infrastructure` from Composer, and lists both Registries itself, as `citomni/demo-app` does. The list declares which providers contribute, and in which order; [ADR 0002](../decisions/0002-explicit-maps.md) records why nothing is discovered.

The Registry offers the package's contributions as data: Services, a cfg baseline for every key of its own that the package reads, routes, commands, and, through cfg, its template layer and template variables. The [Registry guide](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md) of `citomni/demo-provider` has the rules. The kernel merges these contributions with those of the other providers and then with the app's own config files, which come last. The app therefore owns the final composition: It has the last word on every value, route, command and service, and a later provider wins over an earlier one. An override must still meet the contract of the code that consumes it, such as the type of a cfg value or the methods that the callers of a service use.

The split lets a package and the apps that use it change independently. Shared behavior stays in the package and each app's choices stay in the app, so an app adapts a package without copying or editing its code, and a package update does not mean reapplying local changes to its source.

## Site notices in citomni/demo-app

`citomni/demo-provider` ships the site notices whole: A `notices` service for both modes, a cfg baseline with limits such as `max_visible`, a JSON route and a management page, three commands, its templates under the layer `citomni/demo-provider`, and a `$site_notices` variable on every rendered page. `citomni/demo-app` adds the feature without code of its own. It lists the Registry and imports the schema, includes the package's notices partial in its layout, sets `max_visible` to 2, turns the management page on in its dev cfg, and shows that page in its own layout by overriding the route's template. [Site notices from a provider package](https://github.com/citomni/demo-app#site-notices-from-a-provider-package) in the `citomni/demo-app` README lists the files.

Three things in the example hold for any package:

- **Override only what needs to differ.** Cfg and route entries merge key by key, so the app's entry for `/notices/manage.html` sets the template and keeps the package's controller, and the app's cfg sets one limit and keeps the other. A service is different: An app definition with the same id replaces the package's whole definition, options included. [Configuration](./runtime-modes.md#52-configuration), [Dispatch maps](./runtime-modes.md#53-dispatch-maps) and [Service maps](./runtime-modes.md#54-service-maps) in Runtime Modes have the rules, also for lists and for removing an entry with `null`.
- **Access and environments are the app's decision.** The management page schedules notices without a login, so the package ships it switched off, and its controller answers 404 until the app turns it on. An app turns it on only where every visitor may manage notices, such as a local dev machine; running in `dev` is not enough by itself. `citomni/demo-app` turns it on in its dev cfg. A package baseline holds no value that differs between environments; see [Precedence](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md#precedence) in the Registry guide.
- **Presentation is explicit, and costs only where it applies.** The app shows a package template by naming it with its layer, as `partials/notices.html@citomni/demo-provider`, and uses the package's texts as they are; a route override puts a package page into the app's layout. A dynamic template variable such as `$site_notices` calls its source on every render of a page that its `include` list covers, whether the template shows the variable or not, so an app that shows notices on some pages only narrows that list. See [Path-scoped view variables](https://github.com/citomni/http#path-scoped-view-variables) in the `citomni/http` README.

## What the Registry cannot carry

Some things do not follow from the Registry at boot, and the app handles them itself:

- **The schema**, for a package that owns tables. A Composer update does not change the database: The app imports the package's schema from `vendor/` into its own database, and applies the migrations of later releases in name order. See [`sql/`](https://github.com/citomni/demo-app/blob/main/sql/README.md) in the `citomni/demo-app` guide tree.
- **Files that must exist in the app tree**, such as `public/index.php` or `bin/citomni`. `citomni/installer` materializes them from the package's scaffold manifest when the app runs it. During `sync`, an unchanged managed file can be updated from the package's scaffold, while an existing create-only file belongs to the app and is left as it is by default. See [Scaffold ownership model](https://github.com/citomni/installer#scaffold-ownership-model) in the `citomni/installer` README.
- **The compiled caches.** Warmed caches are not checked against their sources, so after a package update or a change to the composition, the app clears them or warms them again. [Operating the caches of both modes](./runtime-modes.md#64-operating-the-caches-of-both-modes) in Runtime Modes shows how, with or without `citomni/cli`.

## When code belongs in a package

App-specific behavior belongs in the app, in its own layers. A provider package owns functionality that is meant to be reused across apps. When its shared functionality works without one of the modes, it need not require that mode's package: `citomni/demo-provider` lists `citomni/http` and `citomni/cli` under `suggest`, with the versions below its minimum under `conflict`, so that a CLI-only app can install it without the HTTP package. New packages start from [citomni/provider-skeleton](https://github.com/citomni/provider-skeleton) and follow the [citomni/demo-provider](https://github.com/citomni/demo-provider#readme) guide tree. Code that supports an optional capability can ask the `App` whether the corresponding service is registered, with `hasService()`; see [`App`](https://github.com/citomni/kernel#app) in the `citomni/kernel` README.

---

## Related documents

- [Runtime Modes](./runtime-modes.md): How the kernel merges the contributions of the providers and the app.
- [ADR 0002: Explicit maps instead of autowiring and discovery](../decisions/0002-explicit-maps.md)
- [Registry guide](https://github.com/citomni/demo-provider/blob/main/src/Boot/README.md) of `citomni/demo-provider`: What a package may contribute, and the rules for it.
- [Site notices from a provider package](https://github.com/citomni/demo-app#site-notices-from-a-provider-package) in `citomni/demo-app`: The app's side of the example.
